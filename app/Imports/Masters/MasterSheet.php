<?php

namespace App\Imports\Masters;

use App\Models\Territory;
use Illuminate\Database\Eloquent\Model;

/**
 * Describes one master's spreadsheet layout. The same columns are used for the import
 * template and for list exports, so an exported file can be edited and imported again.
 */
abstract class MasterSheet
{
    /** URL key, e.g. "doctors". */
    abstract public function key(): string;

    abstract public function label(): string;

    /** @return class-string<Model> */
    abstract public function modelClass(): string;

    /** @return array<string, string> column => help text, in sheet order */
    abstract public function columns(): array;

    /** @return array<string, mixed> one example row for the template */
    abstract public function sample(): array;

    /** @return list<mixed> values in columns() order */
    abstract public function exportRow(Model $model): array;

    /** @return array<string, mixed> data for one row, null for blank cells */
    abstract public function prepare(array $row): array;

    /** @return array<string, mixed> an existing record in prepare() format, so blank cells keep current values */
    abstract public function existingData(Model $model): array;

    /** @return array<string, mixed> values a new record starts with */
    public function defaults(): array
    {
        return ['is_active' => true];
    }

    abstract public function rules(?Model $existing): array;

    /** @return array<string, string> */
    public function messages(): array
    {
        return [];
    }

    abstract public function persist(array $data, ?Model $existing): Model;

    /** Columns a file must have to be accepted. */
    abstract public function requiredColumns(): array;

    public function find(?string $code): ?Model
    {
        return $code === null ? null : $this->modelClass()::query()->where('code', $code)->first();
    }

    /** Finds a territory by name, creating it when it is new. */
    protected function territoryId(?string $name): ?int
    {
        if ($name === null) {
            return null;
        }

        return Territory::firstOrCreate(['name' => $name])->id;
    }

    protected static function yesNo(bool $value): string
    {
        return $value ? 'Yes' : 'No';
    }
}
