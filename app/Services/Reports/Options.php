<?php

namespace App\Services\Reports;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Territory;
use App\Models\User;
use App\Support\WorkspaceContext;

/** Select options for report filters, all from the current workspace. */
final class Options
{
    public static function users(): array
    {
        return User::where('workspace_id', WorkspaceContext::id())->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function territories(): array
    {
        return Territory::orderBy('name')->pluck('name', 'id')->all();
    }

    public static function customers(): array
    {
        return Customer::orderBy('firm_name')->get(['id', 'firm_name', 'city'])
            ->mapWithKeys(fn ($c) => [$c->id => $c->firm_name.($c->city ? ' · '.$c->city : '')])->all();
    }

    public static function products(): array
    {
        return Product::orderBy('name')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn ($p) => [$p->id => $p->name.' ('.$p->code.')'])->all();
    }
}
