<?php

namespace App\Imports\Masters;

use App\Http\Requests\Masters\CustomerRequest;
use App\Models\Customer;
use App\Support\WorkspaceContext;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CustomerSheet extends MasterSheet
{
    public function key(): string
    {
        return 'customers';
    }

    public function label(): string
    {
        return 'Customers';
    }

    public function modelClass(): string
    {
        return Customer::class;
    }

    public function columns(): array
    {
        return [
            'code' => 'Optional. Existing code updates that customer; blank creates a new one (CU-0001…).',
            'type' => 'Required: Stockist or Chemist.',
            'firm_name' => 'Required.',
            'contact_person' => '',
            'phone' => '',
            'alt_phone' => '',
            'email' => '',
            'address' => '',
            'city' => '',
            'pincode' => '6 digits.',
            'territory' => 'Territory name. A new name creates the territory.',
            'gstin' => '15-character GSTIN.',
            'drug_licence_no' => '',
            'credit_days' => 'Days. Blank uses the default from Settings.',
            'notes' => '',
            'active' => 'Yes or No. Blank means Yes for new customers.',
        ];
    }

    public function requiredColumns(): array
    {
        return ['type', 'firm_name'];
    }

    public function sample(): array
    {
        return [
            'code' => '', 'type' => 'Stockist', 'firm_name' => 'Shree Medical Agencies', 'contact_person' => 'Ramesh Jain',
            'phone' => '9876543210', 'alt_phone' => '', 'email' => 'shree@example.com', 'address' => '12 MG Road',
            'city' => 'Indore', 'pincode' => '452001', 'territory' => 'Indore Central', 'gstin' => '',
            'drug_licence_no' => 'MP-20B-12345', 'credit_days' => 30, 'notes' => '', 'active' => 'Yes',
        ];
    }

    /** @param Customer $model */
    public function exportRow(Model $model): array
    {
        return [
            $model->code, $model->type->label(), $model->firm_name, $model->contact_person, $model->phone,
            $model->alt_phone, $model->email, $model->address, $model->city, $model->pincode,
            $model->territory?->name, $model->gstin, $model->drug_licence_no, $model->credit_days,
            $model->notes, self::yesNo($model->is_active),
        ];
    }

    public function prepare(array $row): array
    {
        $data = [];
        foreach (['code', 'type', 'firm_name', 'contact_person', 'phone', 'alt_phone', 'email', 'address',
            'city', 'pincode', 'territory', 'gstin', 'drug_licence_no', 'credit_days', 'notes'] as $key) {
            $data[$key] = Cells::str($row, $key);
        }
        $data['is_active'] = Cells::bool($row, 'active');

        return CustomerRequest::normalize($data);
    }

    /** @param Customer $model */
    public function existingData(Model $model): array
    {
        return array_merge(
            $model->only(['code', 'firm_name', 'contact_person', 'phone', 'alt_phone', 'email', 'address',
                'city', 'pincode', 'gstin', 'drug_licence_no', 'credit_days', 'notes', 'is_active']),
            ['type' => $model->type->value, 'territory' => $model->territory?->name],
        );
    }

    public function defaults(): array
    {
        return [
            'is_active' => true,
            'credit_days' => Workspace::find(WorkspaceContext::id())?->default_credit_days ?? 30,
        ];
    }

    public function rules(?Model $existing): array
    {
        return Arr::except(CustomerRequest::rulesFor($existing?->id), ['territory_id']) + [
            'territory' => ['nullable', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return CustomerRequest::messagesFor();
    }

    public function persist(array $data, ?Model $existing): Model
    {
        $customer = $existing ?? new Customer;
        $customer->fill(Arr::except($data, ['territory', 'is_active']));
        $customer->territory_id = $this->territoryId($data['territory'] ?? null);
        $customer->is_active = $data['is_active'];
        $customer->save();

        return $customer;
    }
}
