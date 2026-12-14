<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'gstin' => strtoupper(trim((string) $this->input('gstin'))) ?: null,
            'order_prefix' => strtoupper(trim((string) $this->input('order_prefix'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'digits:6'],
            'gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'drug_licence_no' => ['nullable', 'string', 'max:100'],
            'default_credit_days' => ['required', 'integer', 'min:0', 'max:365'],
            'order_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'expense_km_rate' => ['nullable', 'numeric', 'min:0', 'max:1000', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'gstin.regex' => __('Enter a valid 15-character GSTIN.'),
            'phone.regex' => __('Enter a valid phone number.'),
            'order_prefix.regex' => __('Use letters and digits only, e.g. SO.'),
        ];
    }
}
