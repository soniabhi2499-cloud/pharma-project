<?php

namespace App\Imports\Masters;

final class ImportResult
{
    /** @param list<string> $errors */
    public function __construct(
        public readonly int $created = 0,
        public readonly int $updated = 0,
        public readonly array $errors = [],
    ) {}

    public function failed(): bool
    {
        return $this->errors !== [];
    }
}
