<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/** Validation rules that only see rows of the signed-in user's workspace. */
final class WorkspaceRules
{
    public static function exists(string $table, string $column = 'id'): Exists
    {
        return Rule::exists($table, $column)->where('workspace_id', WorkspaceContext::id());
    }

    public static function unique(string $table, string $column, ?int $ignoreId = null): Unique
    {
        return Rule::unique($table, $column)->where('workspace_id', WorkspaceContext::id())->ignore($ignoreId);
    }

    public const PHONE_REGEX = 'regex:/^[0-9+\-\s]{7,20}$/';

    public const GSTIN_REGEX = 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    public const CODE_REGEX = 'regex:/^[A-Z0-9][A-Z0-9\-\/_.]*$/';

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid phone number.',
            'alt_phone.regex' => 'Enter a valid phone number.',
            'gstin.regex' => 'Enter a valid 15-character GSTIN.',
            'code.regex' => 'Code may contain only letters, numbers, and - / _ .',
        ];
    }
}
