<?php

namespace App\Http\Requests\Users;

use App\Enums\UserRole;
use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization is done in the controller through UserPolicy.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        $user = $this->route('user');
        $creating = $user === null;

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{7,20}$/'],
            'territory_id' => ['nullable', 'integer', WorkspaceRules::exists('territories')],
            'role' => ['nullable', Rule::requiredIf($creating || ! $this->user()->is($user)), Rule::enum(UserRole::class)],
            'password' => [$creating ? 'required' : 'nullable', 'confirmed', Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => __('Enter a valid phone number.')];
    }
}
