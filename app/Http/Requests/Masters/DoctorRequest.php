<?php

namespace App\Http\Requests\Masters;

use App\Enums\CustomerType;
use App\Enums\DoctorCategory;
use App\Models\Doctor;
use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(self::normalize($this->all()));
    }

    public function rules(): array
    {
        return self::rulesFor($this->route('doctor')?->id) + [
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'distinct', WorkspaceRules::exists('products')],
        ];
    }

    public function messages(): array
    {
        return self::messagesFor();
    }

    /** Shared with the Excel import. */
    public static function messagesFor(): array
    {
        return WorkspaceRules::messages() + [
            'visit_time_to.after' => 'Visiting time "to" must be after "from".',
            'preferred_stockist_id.exists' => 'Choose a stockist from your customer list.',
        ];
    }

    /** Shared with the Excel import (which maps names and codes to these ids first). */
    public static function rulesFor(?int $ignoreId): array
    {
        return [
            'code' => ['nullable', 'string', 'max:30', WorkspaceRules::CODE_REGEX, WorkspaceRules::unique('doctors', 'code', $ignoreId)],
            'name' => ['required', 'string', 'max:120'],
            'speciality' => ['nullable', 'string', 'max:100'],
            'qualification' => ['nullable', 'string', 'max:100'],
            'clinic_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20', WorkspaceRules::PHONE_REGEX],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'digits:6'],
            'territory_id' => ['nullable', 'integer', WorkspaceRules::exists('territories')],
            'category' => ['nullable', Rule::enum(DoctorCategory::class)],
            'visit_frequency' => ['nullable', 'integer', 'min:1', 'max:31'],
            'visiting_days' => ['nullable', 'array'],
            'visiting_days.*' => [Rule::in(array_keys(Doctor::WEEKDAYS))],
            'visit_time_from' => ['nullable', 'date_format:H:i'],
            'visit_time_to' => ['nullable', 'date_format:H:i', 'after:visit_time_from'],
            'preferred_stockist_id' => ['nullable', 'integer', WorkspaceRules::exists('customers')->where('type', CustomerType::Stockist->value)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @param array<string, mixed> $data */
    public static function normalize(array $data): array
    {
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code'])) ?: null;
        }
        if (isset($data['category'])) {
            $data['category'] = strtoupper(trim((string) $data['category'])) ?: null;
        }
        if (isset($data['email'])) {
            $data['email'] = strtolower(trim((string) $data['email'])) ?: null;
        }
        foreach (['visit_time_from', 'visit_time_to'] as $key) {
            // Browsers send "10:00"; values loaded from the database are "10:00:00".
            if (! empty($data[$key]) && preg_match('/^\d{2}:\d{2}:\d{2}$/', (string) $data[$key])) {
                $data[$key] = substr($data[$key], 0, 5);
            }
        }

        return $data;
    }
}
