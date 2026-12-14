<?php

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\ProductRequest;
use App\Imports\Masters\ProductSheet;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductController extends Controller
{
    use ExportsMasterList;

    public function index(Request $request): View
    {
        [$query, $filters] = $this->filtered($request);

        return view('masters.products.index', [
            'products' => $query->paginate(25)->withQueryString(),
            'filters' => $filters,
            'categories' => $this->categories(),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        [$query] = $this->filtered($request);

        return $this->exportList(new ProductSheet, $query);
    }

    public function create(): View
    {
        return $this->form(new Product(['unit' => 'Strip', 'gst_rate' => '5']));
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = Product::create($request->validated());

        return redirect()->route('products.show', $product)->with('success', "Product {$product->name} added as {$product->code}.");
    }

    public function show(Product $product): View
    {
        $product->load(['doctors' => fn ($q) => $q->active()->orderBy('name')]);

        return view('masters.products.show', compact('product'));
    }

    public function edit(Product $product): View
    {
        return $this->form($product);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $product->update($request->validated());

        return redirect()->route('products.show', $product)->with('success', 'Product updated.');
    }

    public function toggleStatus(Product $product): RedirectResponse
    {
        $product->forceFill(['is_active' => ! $product->is_active])->save();

        return back()->with('success', "{$product->name} ".($product->is_active ? 'activated.' : 'archived.'));
    }

    private function form(Product $product): View
    {
        return view('masters.products.form', [
            'product' => $product,
            'categories' => $this->categories(),
            'gstRates' => Product::gstOptions(),
        ]);
    }

    /** @return list<string> */
    private function categories(): array
    {
        return Product::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all();
    }

    /** @return array{0: Builder, 1: array<string, mixed>} */
    private function filtered(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive,all'],
        ]);

        $query = Product::query()
            ->status($filters['status'] ?? null)
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%")
                ->orWhere('composition', 'like', "%{$term}%")))
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->orderBy('name');

        return [$query, $filters];
    }
}
