<?php

namespace App\Imports\Masters;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class MasterSheets
{
    /** @return array<string, class-string<MasterSheet>> in the order masters should be imported */
    public static function map(): array
    {
        return [
            'products' => ProductSheet::class,
            'customers' => CustomerSheet::class,
            'doctors' => DoctorSheet::class,
        ];
    }

    public static function for(string $key): MasterSheet
    {
        $class = self::map()[$key] ?? throw new NotFoundHttpException;

        return new $class;
    }

    /** @return list<MasterSheet> */
    public static function all(): array
    {
        return array_map(fn (string $class) => new $class, array_values(self::map()));
    }
}
