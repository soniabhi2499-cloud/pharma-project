<?php

namespace App\Http\Requests\Masters;

use App\Enums\CustomerType;
use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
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
        return self::rulesFor($this->route('customer')?->id);
    }

    public function messages(): array
    {
        return self::messagesFor();
    }

    /** Shared with the Excel import. */
    public static function messagesFor(): array
    {
        return WorkspaceRules::messages();
    }

    /** Shared with the Excel import. */
    public static function rulesFor(?int $ignoreId): array
    {
        return [
            'code' => ['nullable', 'string', 'max:30', WorkspaceRules::CODE_REGEX, WorkspaceRules::unique('customers', 'code', $ignoreId)],
            'type' => ['required', Rule::enum(CustomerType::class)],
            'firm_name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', WorkspaceRules::PHONE_REGEX],
            'alt_phone' => ['nullable', 'string', 'max:20', WorkspaceRules::PHONE_REGEX],
            'email' => ['nullable', 'email', 'max:190'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'digits:6'],
            'territory_id' => ['nullable', 'integer', WorkspaceRules::exists('territories')],
            'gstin' => ['nullable', WorkspaceRules::GSTIN_REGEX],
            'drug_licence_no' => ['nullable', 'string', 'max:100'],
            'credit_days' => ['required', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @param array<string, mixed> $data */
    public static function normalize(array $data): array
    {
        foreach (['code', 'gstin', 'drug_licence_no'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = strtoupper(trim((string) $data[$key])) ?: null;
            }
        }
        if (isset($data['type'])) {
            $data['type'] = strtolower(trim((string) $data['type']));
        }
        if (isset($data['email'])) {
            $data['email'] = strtolower(trim((string) $data['email'])) ?: null;
        }

        return $data;
    }
}
