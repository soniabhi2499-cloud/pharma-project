<?php

namespace App\Http\Controllers\Targets;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Target;
use App\Models\User;
use App\Services\Targets\Achievement;
use App\Services\Targets\TargetService;
use App\Support\WorkspaceRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TargetController extends Controller
{
    public function __construct(private TargetService $service) {}

    public function index(Request $request): View
    {
        $month = $this->month($request->query('month'));
        $targets = Target::whereDate('month', $month)->with(['user:id,name,is_active', 'products.product:id,code,name,pack_size'])->get()
            ->sortBy(fn (Target $t) => [$t->user_id ? 1 : 0, $t->user?->name])->values();

        return view('targets.index', [
            'month' => $month,
            'rows' => $targets->map(fn (Target $t) => ['target' => $t, 'done' => Achievement::of($t, null, today())]),
            'previousCount' => Target::whereDate('month', $month->copy()->subMonthNoOverflow())->count(),
        ]);
    }

    public function create(Request $request): View
    {
        $target = new Target(['month' => $this->month($request->query('month')), 'user_id' => $request->integer('user_id') ?: null]);

        return view('targets.form', $this->formData($target));
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $products] = $this->validated($request);
        $target = $this->service->save($request->user(), null, $data, $products);

        return redirect()->route('targets.index', ['month' => $target->month->format('Y-m')])
            ->with('success', 'Target saved for '.$target->ownerName().', '.$target->month->format('F Y').'.');
    }

    public function edit(Target $target): View
    {
        return view('targets.form', $this->formData($target->load('products')));
    }

    public function update(Request $request, Target $target): RedirectResponse
    {
        [$data, $products] = $this->validated($request);
        $target = $this->service->save($request->user(), $target, $data, $products);

        return redirect()->route('targets.index', ['month' => $target->month->format('Y-m')])->with('success', 'Target updated.');
    }

    public function destroy(Target $target): RedirectResponse
    {
        $month = $target->month->format('Y-m');
        $target->delete();

        return redirect()->route('targets.index', ['month' => $month])->with('success', 'Target deleted.');
    }

    public function copy(Request $request): RedirectResponse
    {
        $month = $this->month($request->input('month'));
        $copied = $this->service->copyMonth($request->user(), $month->copy()->subMonthNoOverflow(), $month);

        return redirect()->route('targets.index', ['month' => $month->format('Y-m')])->with($copied ? 'success' : 'status', $copied
            ? "Copied {$copied} target(s) from ".$month->copy()->subMonthNoOverflow()->format('F Y').'. Adjust them as needed.'
            : 'Nothing to copy: everyone already has a target this month, or last month had none.');
    }

    private function month(mixed $value): Carbon
    {
        if (is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return Carbon::createFromFormat('Y-m-d', $value.'-01')->startOfDay();
        }

        return today()->startOfMonth();
    }

    private function formData(Target $target): array
    {
        $rows = old('products', $target->products->map(fn ($l) => ['product_id' => $l->product_id, 'qty' => $l->qty, 'value' => $l->value])->all());

        return [
            'target' => $target,
            'users' => User::where('workspace_id', auth()->user()->workspace_id)
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $target->user_id))
                ->orderBy('name')->pluck('name', 'id')->all(),
            'products' => Product::where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_column($rows, 'product_id')))
                ->orderBy('name')->get(['id', 'code', 'name', 'pack_size']),
            'rows' => $rows ?: [[]],
        ];
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', WorkspaceRules::exists('users')],
            'month' => ['required', 'date_format:Y-m'],
            'order_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'collection_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'meetings' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:500'],
            'products' => ['nullable', 'array', 'max:200'],
            'products.*.product_id' => ['nullable', 'integer', WorkspaceRules::exists('products')],
            'products.*.qty' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'products.*.value' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
        ], ['month.date_format' => 'Choose a month.']);

        $products = [];
        foreach ($data['products'] ?? [] as $i => $line) {
            if (empty($line['product_id'])) {
                continue;
            }
            if (isset($products[$line['product_id']])) {
                throw ValidationException::withMessages(["products.{$i}.product_id" => 'This product is listed twice.']);
            }
            if (($line['qty'] ?? null) === null && ($line['value'] ?? null) === null) {
                throw ValidationException::withMessages(["products.{$i}.qty" => 'Give a quantity or a value for this product.']);
            }
            $products[$line['product_id']] = ['product_id' => (int) $line['product_id'], 'qty' => $line['qty'] ?? null, 'value' => $line['value'] ?? null];
        }
        unset($data['products']);

        $metrics = array_filter([$data['order_value'] ?? null, $data['collection_value'] ?? null, $data['meetings'] ?? null], fn ($v) => $v !== null);
        if (! $metrics && ! $products) {
            throw ValidationException::withMessages(['order_value' => 'Set at least one target: orders, collections, meetings or a product.']);
        }

        $data['month'] = $data['month'].'-01';

        return [$data + ['user_id' => null, 'order_value' => null, 'collection_value' => null, 'meetings' => null, 'notes' => null], array_values($products)];
    }
}
