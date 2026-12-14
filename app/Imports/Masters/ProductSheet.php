<?php

namespace App\Imports\Masters;

use App\Http\Requests\Masters\ProductRequest;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class ProductSheet extends MasterSheet
{
    public function key(): string
    {
        return 'products';
    }

    public function label(): string
    {
        return 'Products';
    }

    public function modelClass(): string
    {
        return Product::class;
    }

    public function columns(): array
    {
        return [
            'code' => 'Optional. Existing code updates that product; blank creates a new one (PR-0001…).',
            'name' => 'Required. Brand name.',
            'composition' => 'Generic composition.',
            'category' => 'e.g. Tablet, Syrup, Injection.',
            'pack_size' => 'e.g. 10x10, 100 ml.',
            'unit' => 'Required. e.g. Strip, Bottle, Box.',
            'hsn_code' => '4 to 8 digits.',
            'mrp' => 'Required. Rupees.',
            'stockist_rate' => 'Required. Price to stockist (PTS); not more than MRP.',
            'retailer_rate' => 'Required. Price to retailer (PTR); not more than MRP.',
            'gst_rate' => 'Required. One of: '.implode(', ', Product::GST_RATES).'.',
            'scheme' => 'e.g. 10+1.',
            'active' => 'Yes or No. Blank means Yes for new products.',
        ];
    }

    public function requiredColumns(): array
    {
        return ['name', 'unit', 'mrp', 'stockist_rate', 'retailer_rate', 'gst_rate'];
    }

    public function sample(): array
    {
        return [
            'code' => 'AMX500', 'name' => 'Amoxil 500', 'composition' => 'Amoxicillin 500 mg', 'category' => 'Capsule',
            'pack_size' => '10x10', 'unit' => 'Strip', 'hsn_code' => '3004', 'mrp' => 120.00, 'stockist_rate' => 82.50,
            'retailer_rate' => 96.00, 'gst_rate' => 5, 'scheme' => '10+1', 'active' => 'Yes',
        ];
    }

    /** @param Product $model */
    public function exportRow(Model $model): array
    {
        return [
            $model->code, $model->name, $model->composition, $model->category, $model->pack_size, $model->unit,
            $model->hsn_code, (float) $model->mrp, (float) $model->stockist_rate, (float) $model->retailer_rate,
            (float) $model->gst_rate, $model->scheme, self::yesNo($model->is_active),
        ];
    }

    public function prepare(array $row): array
    {
        $data = [];
        foreach (['code', 'name', 'composition', 'category', 'pack_size', 'unit', 'hsn_code',
            'mrp', 'stockist_rate', 'retailer_rate', 'gst_rate', 'scheme'] as $key) {
            $data[$key] = Cells::str($row, $key);
        }
        $data['is_active'] = Cells::bool($row, 'active');

        return ProductRequest::normalize($data);
    }

    /** @param Product $model */
    public function existingData(Model $model): array
    {
        return ProductRequest::normalize($model->only([
            'code', 'name', 'composition', 'category', 'pack_size', 'unit', 'hsn_code',
            'mrp', 'stockist_rate', 'retailer_rate', 'gst_rate', 'scheme', 'is_active',
        ]));
    }

    public function rules(?Model $existing): array
    {
        return ProductRequest::rulesFor($existing?->id) + ['is_active' => ['boolean']];
    }

    public function messages(): array
    {
        return ProductRequest::messagesFor();
    }

    public function persist(array $data, ?Model $existing): Model
    {
        $product = $existing ?? new Product;
        $product->fill(Arr::except($data, ['is_active']));
        $product->is_active = $data['is_active'];
        $product->save();

        return $product;
    }
}
