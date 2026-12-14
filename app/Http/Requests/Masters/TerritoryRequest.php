<?php

namespace App\Http\Requests\Masters;

use App\Support\WorkspaceRules;
use Illuminate\Foundation\Http\FormRequest;

class TerritoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', WorkspaceRules::unique('territories', 'name', $this->route('territory')?->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
