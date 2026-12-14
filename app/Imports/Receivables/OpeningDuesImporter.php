<?php

namespace App\Imports\Receivables;

use App\Imports\Masters\Cells;
use App\Imports\Masters\HeadingRowReader;
use App\Imports\Masters\ImportResult;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Fulfilment\InvoiceService;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Imports opening dues (bills unpaid before the CRM was used) as opening invoices, one per row.
 * All-or-nothing: every row is checked first and nothing is saved if any row fails.
 */
class OpeningDuesImporter
{
    public const MAX_ROWS = 2000;

    /** column => help text */
    public const COLUMNS = [
        'customer_code' => 'Customer code, e.g. CU-0001 (see the customer list export).',
        'invoice_number' => 'The original bill number. Must not already be recorded.',
        'invoice_date' => 'Bill date, e.g. 15-03-2026.',
        'amount' => 'Amount still unpaid on this bill, in ₹.',
        'due_date' => 'Optional. Blank = bill date + the customer\'s credit period (or credit_days).',
        'credit_days' => 'Optional, used when due_date is blank.',
        'remarks' => 'Optional.',
    ];

    public const REQUIRED = ['customer_code', 'invoice_number', 'invoice_date', 'amount'];

    public function __construct(private InvoiceService $invoices) {}

    public function run(User $user, UploadedFile $file): ImportResult
    {
        $rows = Excel::toArray(new HeadingRowReader, $file)[0] ?? [];
        $rows = array_filter($rows, fn (array $row) => ! Cells::isBlankRow($row));

        if ($rows === []) {
            return new ImportResult(errors: ['The file has no data rows.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            return new ImportResult(errors: ['The file has '.count($rows).' rows; the limit is '.self::MAX_ROWS.' per import.']);
        }
        $missing = array_diff(self::REQUIRED, array_keys(reset($rows)));
        if ($missing !== []) {
            return new ImportResult(errors: ['Missing column(s): '.implode(', ', $missing).'. Download the template to see the expected columns.']);
        }

        $customers = Customer::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $taken = Invoice::active()->pluck('invoice_number')->flip();
        $seen = [];
        $errors = [];
        $valid = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $code = strtoupper((string) Cells::str($row, 'customer_code'));
            $number = Invoice::normaliseNumber(Cells::str($row, 'invoice_number'));
            $data = [
                'customer_id' => $customers->get($code),
                'invoice_number' => $number,
                'invoice_date' => Cells::date($row, 'invoice_date'),
                'due_date' => Cells::date($row, 'due_date'),
                'credit_days' => Cells::str($row, 'credit_days'),
                'amount' => Cells::str($row, 'amount'),
                'remarks' => Cells::str($row, 'remarks'),
            ];

            $rowErrors = [];
            if (! $data['customer_id']) {
                $rowErrors[] = $code === '' ? 'customer_code is required.' : "No customer has code {$code}.";
            }
            if ($number !== '' && isset($seen[$number])) {
                $rowErrors[] = "invoice {$number} also appears on row {$seen[$number]}.";
            } elseif ($number !== '' && $taken->has($number)) {
                $rowErrors[] = "invoice {$number} is already recorded.";
            }
            $seen[$number] = $line;
            foreach (['invoice_date', 'due_date'] as $field) {
                if ($data[$field] === false) {
                    $rowErrors[] = "{$field} is not a date we can read (use DD-MM-YYYY).";
                    $data[$field] = null;
                }
            }

            $validator = Validator::make($data, [
                'invoice_number' => ['required', 'string', 'max:50'],
                'invoice_date' => ['required', 'date', 'before_or_equal:today'],
                'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
                'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
                'amount' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,2'],
                'remarks' => ['nullable', 'string', 'max:2000'],
            ]);
            $rowErrors = array_merge($rowErrors, $validator->errors()->all());

            if ($rowErrors) {
                foreach ($rowErrors as $message) {
                    $errors[] = "Row {$line}: {$message}";
                }

                continue;
            }
            $valid[] = $data;
        }

        if ($errors !== []) {
            $total = count($errors);
            $errors = array_slice($errors, 0, 100);
            if ($total > 100) {
                $errors[] = '… and '.($total - 100).' more.';
            }

            return new ImportResult(errors: $errors);
        }

        return DB::transaction(function () use ($user, $valid, $file) {
            foreach ($valid as $data) {
                $this->invoices->createOpening($user, $data);
            }
            Audit::record('imported', null, null, ['created' => count($valid)], "Opening dues imported from {$file->getClientOriginalName()}");

            return new ImportResult(count($valid), 0);
        });
    }
}
