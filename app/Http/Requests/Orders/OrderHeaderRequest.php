<?php

namespace App\Http\Requests\Orders;

use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;

/** Fields that can still change after an order is confirmed. */
class OrderHeaderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $orderDate = $this->route('order')->order_date->toDateString();

        return [
            'doctor_id' => ['nullable', 'integer', WorkspaceRules::exists('doctors')],
            'expected_dispatch_date' => ['nullable', 'date', 'after_or_equal:'.$orderDate],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'lock_version' => ['required', 'integer'],
        ];
    }

    public function messages(): array
    {
        return ['expected_dispatch_date.after_or_equal' => 'Expected dispatch cannot be before the order date.'];
    }
}
