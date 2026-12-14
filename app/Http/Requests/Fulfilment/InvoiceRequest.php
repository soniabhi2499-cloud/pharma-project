<?php

namespace App\Http\Requests\Fulfilment;

use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;

class InvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Rows without a product, or left at zero quantity, are not billed.
        $lines = array_values(array_filter(
            (array) $this->input('lines', []),
            fn ($row) => is_array($row) && filled($row['product_id'] ?? null) && ((int) ($row['qty'] ?? 0) > 0 || (int) ($row['free_qty'] ?? 0) > 0 || ! filled($row['order_line_id'] ?? null)),
        ));

        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'invoice_number' => ['required', 'string', 'max:50'],
            'order_id' => ['nullable', 'integer', WorkspaceRules::exists('orders')],
            'dispatch_id' => ['nullable', 'integer', WorkspaceRules::exists('dispatches')],
            'customer_id' => ['required_without:order_id', 'nullable', 'integer', WorkspaceRules::exists('customers')],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'round_off' => ['nullable', 'numeric', 'between:-10,10', 'decimal:0,2'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', WorkspaceRules::exists('products')],
            'lines.*.order_line_id' => ['nullable', 'integer'],
            'lines.*.qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'lines.*.free_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'lines.*.rate' => ['required', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.required' => 'Add at least one billed product.',
            'lines.*.product_id.distinct' => 'A product is listed twice; combine the quantities in one line.',
            'invoice_date.before_or_equal' => 'The invoice date cannot be in the future.',
            'round_off.between' => 'Round-off must be between −₹10 and ₹10.',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach ((array) $this->input('lines', []) as $i => $line) {
                if ((int) ($line['qty'] ?? 0) === 0 && (int) ($line['free_qty'] ?? 0) === 0) {
                    $validator->errors()->add("lines.{$i}.qty", 'Enter a billed or free quantity.');
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function invoiceHeader(): array
    {
        return $this->safe()->only(['invoice_number', 'customer_id', 'order_id', 'dispatch_id', 'invoice_date', 'credit_days', 'round_off', 'remarks']);
    }
}
