<?php

namespace App\Http\Requests\Orders;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Support\Money;
use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Full order form, used while the order is a draft. */
class OrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Rows without a product are empty lines in the form.
        $lines = array_values(array_filter(
            (array) $this->input('lines', []),
            fn ($row) => is_array($row) && filled($row['product_id'] ?? null),
        ));

        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', WorkspaceRules::exists('customers')],
            'doctor_id' => ['nullable', 'integer', WorkspaceRules::exists('doctors')],
            'visit_id' => ['nullable', 'integer', WorkspaceRules::exists('visits')],
            'order_date' => ['required', 'date', 'before_or_equal:today'],
            'expected_dispatch_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', 'distinct', WorkspaceRules::exists('products')],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.free_qty' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'lines.*.rate' => ['required', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'lock_version' => ['nullable', 'integer'],
            'action' => ['nullable', 'in:draft,confirm'],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.required' => 'Add at least one product.',
            'lines.*.product_id.distinct' => 'A product is listed twice; combine the quantities in one line.',
            'lines.*.product_id.exists' => 'Choose a product from your product list.',
            'lines.*.qty.min' => 'Quantity must be at least 1.',
            'order_date.before_or_equal' => 'The order date cannot be in the future.',
            'expected_dispatch_date.after_or_equal' => 'Expected dispatch cannot be before the order date.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var Order|null $order */
            $order = $this->route('order');

            $customer = Customer::find($this->input('customer_id'));
            if ($customer && ! $customer->is_active && $customer->id !== $order?->customer_id) {
                $validator->errors()->add('customer_id', 'This customer is archived.');
            }

            $existing = $order ? $order->lines()->pluck('product_id')->all() : [];
            $products = Product::whereIn('id', array_column($this->input('lines', []), 'product_id'))->get()->keyBy('id');

            foreach ($this->input('lines', []) as $i => $line) {
                $product = $products->get((int) ($line['product_id'] ?? 0));
                if (! $product) {
                    continue;
                }
                if (! $product->is_active && ! in_array($product->id, $existing, true)) {
                    $validator->errors()->add("lines.{$i}.product_id", "{$product->name} is archived.");
                }
                if (is_numeric($line['rate'] ?? null) && (float) $product->mrp > 0
                    && bccomp(Money::round((string) $line['rate']), (string) $product->mrp, 2) > 0) {
                    $validator->errors()->add("lines.{$i}.rate", "{$product->name}: rate cannot be more than MRP ".Money::inr($product->mrp).'.');
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function orderHeader(): array
    {
        return $this->safe()->only(['customer_id', 'doctor_id', 'visit_id', 'order_date', 'expected_dispatch_date', 'remarks'])
            + ['doctor_id' => null, 'visit_id' => null, 'expected_dispatch_date' => null, 'remarks' => null];
    }

    public function lockVersion(): ?int
    {
        return $this->filled('lock_version') ? (int) $this->input('lock_version') : null;
    }
}
