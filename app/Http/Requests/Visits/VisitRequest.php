<?php

namespace App\Http\Requests\Visits;

use App\Enums\ProductInterest;
use App\Enums\VisitOutcome;
use App\Enums\VisitPurpose;
use App\Models\Customer;
use App\Models\Doctor;
use App\Support\Contacts;
use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class VisitRequest extends FormRequest
{
    private Doctor|Customer|null $resolvedContact = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Product rows left without a product are blank lines in the form, not errors.
        $products = array_values(array_filter(
            (array) $this->input('products', []),
            fn ($row) => is_array($row) && filled($row['product_id'] ?? null),
        ));

        $this->merge(['products' => $products]);
    }

    public function rules(): array
    {
        return [
            'contact' => ['required', 'string'],
            'visited_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(10)->toDateTimeString()],
            'purpose' => ['required', Rule::enum(VisitPurpose::class)],
            'outcome' => ['required', Rule::enum(VisitOutcome::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'next_follow_up_date' => ['nullable', 'date', 'after:visited_at'],
            'products' => ['array', 'max:30'],
            'products.*.product_id' => ['required', 'integer', 'distinct', WorkspaceRules::exists('products')],
            'products.*.samples_qty' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'products.*.interest' => ['nullable', Rule::enum(ProductInterest::class)],
            'products.*.demand_qty' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'location_accuracy' => ['nullable', 'integer', 'min:0'],
            'beat_plan_item_id' => ['nullable', 'integer', WorkspaceRules::exists('beat_plan_items')],
        ];
    }

    public function messages(): array
    {
        return [
            'visited_at.before_or_equal' => 'A visit cannot be in the future.',
            'next_follow_up_date.after' => 'The follow-up date must be after the visit day.',
            'products.*.product_id.distinct' => 'The same product is listed twice.',
            'products.*.product_id.exists' => 'Choose a product from your product list.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('contact')) {
                return;
            }

            $contact = Contacts::find($this->input('contact'));
            $current = $this->route('visit')?->contactKey();

            if (! $contact || (! $contact->is_active && Contacts::key($contact) !== $current)) {
                $validator->errors()->add('contact', 'Choose a doctor, stockist or chemist from your lists.');

                return;
            }

            $this->resolvedContact = $contact;
        }];
    }

    public function contactModel(): Doctor|Customer
    {
        return $this->resolvedContact;
    }

    /** @return array<string, mixed> */
    public function visitData(): array
    {
        return $this->safe()->only([
            'visited_at', 'purpose', 'outcome', 'notes', 'next_follow_up_date',
            'latitude', 'longitude', 'location_accuracy',
        ]) + array_fill_keys(['notes', 'next_follow_up_date', 'latitude', 'longitude', 'location_accuracy'], null);
    }

    /** @return list<array<string, mixed>> */
    public function productLines(): array
    {
        return $this->validated('products') ?? [];
    }
}
