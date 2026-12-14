<?php

namespace App\Http\Requests\Masters;

use App\Models\Product;
use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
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
        return self::rulesFor($this->route('product')?->id);
    }

    public function messages(): array
    {
        return self::messagesFor();
    }

    /** Shared with the Excel import. */
    public static function messagesFor(): array
    {
        return WorkspaceRules::messages() + [
            'stockist_rate.lte' => 'Stockist rate cannot be more than MRP.',
            'retailer_rate.lte' => 'Retailer rate cannot be more than MRP.',
        ];
    }

    /** Shared with the Excel import. */
    public static function rulesFor(?int $ignoreId): array
    {
        return [
            'code' => ['nullable', 'string', 'max:30', WorkspaceRules::CODE_REGEX, WorkspaceRules::unique('products', 'code', $ignoreId)],
            'name' => ['required', 'string', 'max:150'],
            'composition' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'pack_size' => ['nullable', 'string', 'max:50'],
            'unit' => ['required', 'string', 'max:30'],
            'hsn_code' => ['nullable', 'digits_between:4,8'],
            'mrp' => ['required', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'stockist_rate' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'lte:mrp'],
            'retailer_rate' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'lte:mrp'],
            'gst_rate' => ['required', Rule::in(Product::GST_RATES)],
            'scheme' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @param array<string, mixed> $data */
    public static function normalize(array $data): array
    {
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code'])) ?: null;
        }
        // "18", "18.00" and "18%" all mean the 18% slab.
        if (isset($data['gst_rate']) && is_numeric($rate = rtrim(trim((string) $data['gst_rate']), '%'))) {
            $data['gst_rate'] = rtrim(rtrim(number_format((float) $rate, 2, '.', ''), '0'), '.');
        }

        return $data;
    }
}
