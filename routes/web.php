<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Masters\CustomerController;
use App\Http\Controllers\Masters\DoctorController;
use App\Http\Controllers\Masters\ImportController;
use App\Http\Controllers\Masters\ProductController;
use App\Http\Controllers\Masters\TerritoryController;
use App\Http\Controllers\Orders\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\Visits\BeatPlanController;
use App\Http\Controllers\Visits\BeatPlanItemController;
use App\Http\Controllers\Visits\FollowUpController;
use App\Http\Controllers\Visits\VisitController;
use App\Http\Controllers\Fulfilment\CreditNoteController;
use App\Http\Controllers\Fulfilment\DispatchController;
use App\Http\Controllers\Fulfilment\InvoiceController;
use App\Http\Controllers\Fulfilment\SalesReturnController;
use App\Http\Controllers\Receivables\AgeingController;
use App\Http\Controllers\Receivables\LedgerController;
use App\Http\Controllers\Receivables\OpeningDuesController;
use App\Http\Controllers\Receivables\ReceiptController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Tasks\TaskController;
use App\Http\Controllers\Targets\TargetController;
use App\Http\Controllers\Expenses\ExpenseController;
use App\Support\Permissions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::redirect('/', '/dashboard');

foreach (['user', 'territory', 'customer', 'product', 'doctor', 'auditLog', 'visit', 'item', 'order', 'dispatch', 'invoice', 'salesReturn', 'creditNote', 'receipt', 'task', 'target', 'expense'] as $parameter) {
    Route::pattern($parameter, '[0-9]+');
}

Route::pattern('date', '\d{4}-\d{2}-\d{2}');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::resource('users', UserController::class)->except(['show', 'destroy']);
    Route::patch('users/{user}/status', [UserController::class, 'toggleStatus'])->name('users.status');

    // Masters. Manage routes are registered before view routes so "create" is not read as a record id.
    Route::middleware('permission:'.Permissions::MASTERS_MANAGE)->group(function () {
        foreach (['territories' => TerritoryController::class, 'customers' => CustomerController::class, 'products' => ProductController::class, 'doctors' => DoctorController::class] as $name => $controller) {
            Route::resource($name, $controller)->only(['create', 'store', 'edit', 'update']);
            Route::patch($name.'/{'.Str::singular($name).'}/status', [$controller, 'toggleStatus'])->name("{$name}.status");
        }
    });

    Route::middleware('permission:'.Permissions::MASTERS_VIEW)->group(function () {
        Route::get('territories', [TerritoryController::class, 'index'])->name('territories.index');
        foreach (['customers' => CustomerController::class, 'products' => ProductController::class, 'doctors' => DoctorController::class] as $name => $controller) {
            Route::get("{$name}/export", [$controller, 'export'])->name("{$name}.export");
            Route::resource($name, $controller)->only(['index', 'show']);
        }
    });

    Route::middleware('permission:'.Permissions::MASTERS_IMPORT)->prefix('import')->name('import.')->group(function () {
        Route::get('', [ImportController::class, 'index'])->name('index');
        Route::get('{type}', [ImportController::class, 'show'])->name('show');
        Route::get('{type}/template', [ImportController::class, 'template'])->name('template');
        Route::post('{type}', [ImportController::class, 'store'])->name('store');
    });

    // Field work: visits (DCR), follow-ups and beat plans.
    Route::middleware('permission:'.Permissions::VISITS_MANAGE)->group(function () {
        Route::resource('visits', VisitController::class)->only(['create', 'store', 'edit', 'update']);
        Route::patch('visits/{visit}/follow-up', [FollowUpController::class, 'update'])->name('follow-ups.update');

        Route::post('beat-plans/add', [BeatPlanController::class, 'quickAdd'])->name('beat-plans.quick-add');
        Route::put('beat-plans/{date}', [BeatPlanController::class, 'update'])->name('beat-plans.update');
        Route::post('beat-plans/{date}/items', [BeatPlanController::class, 'addItems'])->name('beat-plans.items.store');
        Route::post('beat-plans/{date}/copy', [BeatPlanController::class, 'copy'])->name('beat-plans.copy');
        Route::patch('plan-items/{item}/move', [BeatPlanItemController::class, 'move'])->name('plan-items.move');
        Route::patch('plan-items/{item}/missed', [BeatPlanItemController::class, 'missed'])->name('plan-items.missed');
        Route::patch('plan-items/{item}/reschedule', [BeatPlanItemController::class, 'reschedule'])->name('plan-items.reschedule');
        Route::delete('plan-items/{item}', [BeatPlanItemController::class, 'destroy'])->name('plan-items.destroy');
    });

    Route::middleware('permission:'.Permissions::VISITS_VIEW)->group(function () {
        Route::resource('visits', VisitController::class)->only(['index', 'show']);
        Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
        Route::get('beat-plans', [BeatPlanController::class, 'index'])->name('beat-plans.index');
        Route::get('beat-plans/today', fn () => redirect()->route('beat-plans.show', today()->toDateString()))->name('beat-plans.today');
        Route::get('beat-plans/{date}', [BeatPlanController::class, 'show'])->name('beat-plans.show');
    });

    // Orders.
    Route::middleware('permission:'.Permissions::ORDERS_MANAGE)->group(function () {
        Route::resource('orders', OrderController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
        Route::patch('orders/{order}/details', [OrderController::class, 'updateDetails'])->name('orders.details');
        Route::post('orders/{order}/confirm', [OrderController::class, 'confirm'])->name('orders.confirm');
        Route::get('orders/{order}/cancel', [OrderController::class, 'cancelForm'])->name('orders.cancel-form');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    });

    Route::middleware('permission:'.Permissions::ORDERS_VIEW)->group(function () {
        Route::resource('orders', OrderController::class)->only(['index', 'show']);
        Route::get('orders/{order}/print', [OrderController::class, 'print'])->name('orders.print');
    });

    // Fulfilment: dispatch, delivery, invoices, returns and credit notes.
    Route::middleware('permission:'.Permissions::FULFILMENT_MANAGE)->group(function () {
        Route::get('orders/{order}/dispatches/create', [DispatchController::class, 'create'])->name('dispatches.create');
        Route::post('orders/{order}/dispatches', [DispatchController::class, 'store'])->name('dispatches.store');
        Route::patch('dispatches/{dispatch}/deliver', [DispatchController::class, 'deliver'])->name('dispatches.deliver');
        Route::post('dispatches/{dispatch}/reverse', [DispatchController::class, 'reverse'])->name('dispatches.reverse');

        Route::resource('invoices', InvoiceController::class)->only(['create', 'store', 'edit', 'update']);
        Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->name('invoices.cancel');

        Route::resource('returns', SalesReturnController::class)->only(['create', 'store'])->parameters(['returns' => 'salesReturn']);
        Route::post('returns/{salesReturn}/cancel', [SalesReturnController::class, 'cancel'])->name('returns.cancel');

        Route::resource('credit-notes', CreditNoteController::class)->only(['create', 'store'])->parameters(['credit-notes' => 'creditNote']);
        Route::post('credit-notes/{creditNote}/cancel', [CreditNoteController::class, 'cancel'])->name('credit-notes.cancel');
    });

    Route::post('credit-notes/{creditNote}/confirm', [CreditNoteController::class, 'confirm'])
        ->middleware('permission:'.Permissions::CREDIT_NOTES_CONFIRM)->name('credit-notes.confirm');

    Route::middleware('permission:'.Permissions::FULFILMENT_VIEW)->group(function () {
        Route::resource('dispatches', DispatchController::class)->only(['index', 'show']);
        Route::resource('invoices', InvoiceController::class)->only(['index', 'show']);
        Route::resource('returns', SalesReturnController::class)->only(['index', 'show'])->parameters(['returns' => 'salesReturn']);
        Route::resource('credit-notes', CreditNoteController::class)->only(['index', 'show'])->parameters(['credit-notes' => 'creditNote']);
    });

    // Receivables: receipts, allocation, opening dues, customer ledger, outstanding and ageing.
    Route::middleware('permission:'.Permissions::PAYMENTS_MANAGE)->group(function () {
        Route::resource('receipts', ReceiptController::class)->only(['create', 'store']);
        Route::post('receipts/{receipt}/allocate', [ReceiptController::class, 'allocate'])->name('receipts.allocate');
        Route::post('receipts/{receipt}/reverse', [ReceiptController::class, 'reverse'])->name('receipts.reverse');

        Route::get('opening-dues/create', [OpeningDuesController::class, 'create'])->name('opening-dues.create');
        Route::post('opening-dues', [OpeningDuesController::class, 'store'])->name('opening-dues.store');
        Route::get('opening-dues/import', [OpeningDuesController::class, 'import'])->name('opening-dues.import');
        Route::get('opening-dues/import/template', [OpeningDuesController::class, 'template'])->name('opening-dues.template');
        Route::post('opening-dues/import', [OpeningDuesController::class, 'storeImport'])->name('opening-dues.import.store');
    });

    Route::middleware('permission:'.Permissions::PAYMENTS_VIEW)->group(function () {
        Route::resource('receipts', ReceiptController::class)->only(['index', 'show']);
        Route::get('customers/{customer}/ledger', [LedgerController::class, 'show'])->name('ledger.show');
        Route::get('customers/{customer}/ledger/export', [LedgerController::class, 'export'])->name('ledger.export');
        Route::get('outstanding', [AgeingController::class, 'index'])->name('ageing.index');
        Route::get('outstanding/export', [AgeingController::class, 'export'])->name('ageing.export');
    });

    // Tasks and reminders.
    Route::middleware('permission:'.Permissions::TASKS_MANAGE)->group(function () {
        Route::resource('tasks', TaskController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
        Route::post('tasks/{task}/snooze', [TaskController::class, 'snooze'])->name('tasks.snooze');
        Route::post('tasks/{task}/dismiss', [TaskController::class, 'dismiss'])->name('tasks.dismiss');
    });

    // Targets (set by admin) and expense claims (everyone submits; approvers review).
    Route::middleware('permission:'.Permissions::TARGETS_MANAGE)->group(function () {
        Route::post('targets/copy', [TargetController::class, 'copy'])->name('targets.copy');
        Route::resource('targets', TargetController::class)->except(['show']);
    });

    Route::middleware('permission:'.Permissions::EXPENSES_APPROVE)->group(function () {
        Route::post('expenses/approve', [ExpenseController::class, 'approveMany'])->name('expenses.approve-many');
        Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve'])->name('expenses.approve');
        Route::post('expenses/{expense}/reject', [ExpenseController::class, 'reject'])->name('expenses.reject');
    });

    Route::middleware('permission:'.Permissions::EXPENSES_MANAGE)->group(function () {
        Route::resource('expenses', ExpenseController::class);
        Route::get('expenses/{expense}/bill', [ExpenseController::class, 'bill'])->name('expenses.bill');
    });

    // Reports.
    Route::middleware('permission:'.Permissions::REPORTS_VIEW)->prefix('reports')->name('reports.')->group(function () {
        Route::get('', [ReportController::class, 'index'])->name('index');
        Route::get('{report}', [ReportController::class, 'show'])->name('show')->whereIn('report', ReportController::REPORTS);
        Route::get('{report}/export', [ReportController::class, 'export'])->name('export')->whereIn('report', ReportController::REPORTS);
    });

    Route::middleware('permission:'.Permissions::SETTINGS_MANAGE)->group(function () {
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });

    Route::middleware('permission:'.Permissions::AUDIT_VIEW)->group(function () {
        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
        Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit.show');
    });
});
