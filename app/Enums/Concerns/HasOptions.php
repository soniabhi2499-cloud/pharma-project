<?php

namespace App\Enums\Concerns;

/** For backed enums with a label() method: value => label pairs for select inputs. */
trait HasOptions
{
    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
