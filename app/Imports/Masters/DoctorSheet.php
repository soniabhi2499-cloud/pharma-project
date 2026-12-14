<?php

namespace App\Imports\Masters;

use App\Enums\CustomerType;
use App\Http\Requests\Masters\DoctorRequest;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\Product;
use App\Support\WorkspaceRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class DoctorSheet extends MasterSheet
{
    public function key(): string
    {
        return 'doctors';
    }

    public function label(): string
    {
        return 'Doctors';
    }

    public function modelClass(): string
    {
        return Doctor::class;
    }

    public function columns(): array
    {
        return [
            'code' => 'Optional. Existing code updates that doctor; blank creates a new one (DR-0001…).',
            'name' => 'Required.',
            'speciality' => '',
            'qualification' => '',
            'clinic_name' => 'Clinic or hospital.',
            'phone' => '',
            'email' => '',
            'address' => '',
            'city' => '',
            'pincode' => '6 digits.',
            'territory' => 'Territory name. A new name creates the territory.',
            'category' => 'A, B or C.',
            'visit_frequency' => 'Planned visits per month (1–31).',
            'visiting_days' => 'Comma separated, e.g. Mon, Wed, Fri.',
            'visit_time_from' => 'e.g. 10:00 or 10 AM.',
            'visit_time_to' => 'e.g. 13:00 or 1 PM.',
            'preferred_stockist_code' => 'Code of a stockist already in Customers.',
            'product_codes' => 'Codes of promoted products, comma separated.',
            'notes' => '',
            'active' => 'Yes or No. Blank means Yes for new doctors.',
        ];
    }

    public function requiredColumns(): array
    {
        return ['name'];
    }

    public function sample(): array
    {
        return [
            'code' => '', 'name' => 'Dr. Anita Sharma', 'speciality' => 'Gynaecologist', 'qualification' => 'MBBS, MS',
            'clinic_name' => 'Sharma Nursing Home', 'phone' => '9876543210', 'email' => '', 'address' => '45 Palasia',
            'city' => 'Indore', 'pincode' => '452001', 'territory' => 'Indore Central', 'category' => 'A',
            'visit_frequency' => 2, 'visiting_days' => 'Mon, Thu', 'visit_time_from' => '17:00', 'visit_time_to' => '20:00',
            'preferred_stockist_code' => '', 'product_codes' => '', 'notes' => '', 'active' => 'Yes',
        ];
    }

    /** @param Doctor $model */
    public function exportRow(Model $model): array
    {
        return [
            $model->code, $model->name, $model->speciality, $model->qualification, $model->clinic_name,
            $model->phone, $model->email, $model->address, $model->city, $model->pincode, $model->territory?->name,
            $model->category?->value, $model->visit_frequency,
            implode(', ', array_map(fn ($d) => Doctor::WEEKDAYS[$d] ?? $d, $model->visiting_days ?? [])),
            $model->visit_time_from ? substr($model->visit_time_from, 0, 5) : null,
            $model->visit_time_to ? substr($model->visit_time_to, 0, 5) : null,
            $model->preferredStockist?->code, $model->products->pluck('code')->implode(', '),
            $model->notes, self::yesNo($model->is_active),
        ];
    }

    public function prepare(array $row): array
    {
        $data = [];
        foreach (['code', 'name', 'speciality', 'qualification', 'clinic_name', 'phone', 'email', 'address',
            'city', 'pincode', 'territory', 'category', 'visit_frequency', 'preferred_stockist_code', 'notes'] as $key) {
            $data[$key] = Cells::str($row, $key);
        }
        $data['visit_time_from'] = Cells::time($row, 'visit_time_from');
        $data['visit_time_to'] = Cells::time($row, 'visit_time_to');
        $days = Cells::list($row, 'visiting_days');
        $data['visiting_days'] = $days === null ? null : array_map(fn ($d) => strtolower(substr($d, 0, 3)), $days);
        $codes = Cells::list($row, 'product_codes');
        $data['product_codes'] = $codes === null ? null : array_map('strtoupper', $codes);
        if ($data['preferred_stockist_code'] !== null) {
            $data['preferred_stockist_code'] = strtoupper($data['preferred_stockist_code']);
        }
        $data['is_active'] = Cells::bool($row, 'active');

        return DoctorRequest::normalize($data);
    }

    /** @param Doctor $model */
    public function existingData(Model $model): array
    {
        return DoctorRequest::normalize(array_merge(
            $model->only(['code', 'name', 'speciality', 'qualification', 'clinic_name', 'phone', 'email', 'address',
                'city', 'pincode', 'visit_frequency', 'visiting_days', 'visit_time_from', 'visit_time_to', 'notes', 'is_active']),
            [
                'category' => $model->category?->value,
                'territory' => $model->territory?->name,
                'preferred_stockist_code' => $model->preferredStockist?->code,
                'product_codes' => $model->products->pluck('code')->all(),
            ],
        ));
    }

    public function rules(?Model $existing): array
    {
        return Arr::except(DoctorRequest::rulesFor($existing?->id), ['territory_id', 'preferred_stockist_id']) + [
            'territory' => ['nullable', 'string', 'max:100'],
            'preferred_stockist_code' => ['nullable', WorkspaceRules::exists('customers', 'code')->where('type', CustomerType::Stockist->value)],
            'product_codes' => ['nullable', 'array'],
            'product_codes.*' => ['distinct', WorkspaceRules::exists('products', 'code')],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return DoctorRequest::messagesFor() + [
            'preferred_stockist_code.exists' => 'Preferred stockist code is not a stockist in Customers.',
            'product_codes.*.exists' => 'Product code :input is not in Products.',
            'visiting_days.*.in' => 'Visiting days must be Mon to Sun.',
        ];
    }

    public function persist(array $data, ?Model $existing): Model
    {
        /** @var Doctor $doctor */
        $doctor = $existing ?? new Doctor;
        $doctor->fill(Arr::except($data, ['territory', 'preferred_stockist_code', 'product_codes', 'is_active']));
        $doctor->territory_id = $this->territoryId($data['territory'] ?? null);
        $doctor->preferred_stockist_id = isset($data['preferred_stockist_code'])
            ? Customer::where('code', $data['preferred_stockist_code'])->value('id')
            : null;
        $doctor->is_active = $data['is_active'];
        $doctor->save();

        $doctor->products()->sync(
            Product::whereIn('code', $data['product_codes'] ?? [])->pluck('id')->all()
        );

        return $doctor;
    }
}
