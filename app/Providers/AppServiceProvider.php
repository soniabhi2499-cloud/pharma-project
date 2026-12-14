<?php

namespace App\Providers;

use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Doctor;
use App\Models\Product;
use App\Models\Receipt;
use App\Models\Task;
use App\Models\SalesReturn;
use App\Models\Territory;
use App\Models\User;
use App\Models\Visit;
use App\Models\Workspace;
use App\Support\Audit;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Short, stable type names in audit_logs and role tables instead of PHP class names.
        Relation::morphMap([
            'user' => User::class,
            'workspace' => Workspace::class,
            'territory' => Territory::class,
            'customer' => Customer::class,
            'product' => Product::class,
            'doctor' => Doctor::class,
            'visit' => Visit::class,
            'order' => Order::class,
            'dispatch' => Dispatch::class,
            'invoice' => Invoice::class,
            'sales_return' => SalesReturn::class,
            'credit_note' => CreditNote::class,
            'receipt' => Receipt::class,
            'task' => Task::class,
            'target' => \App\Models\Target::class,
            'expense' => \App\Models\Expense::class,
        ]);

        Model::preventLazyLoading(! $this->app->isProduction());

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        Paginator::defaultView('vendor.pagination.crm');

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
                Audit::record('login', $event->user, userId: $event->user->getKey());
            }
        });

        Event::listen(Logout::class, function (Logout $event) {
            if ($event->user instanceof User) {
                Audit::record('logout', $event->user, userId: $event->user->getKey());
            }
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event) {
            if ($event->user instanceof User) {
                Audit::record('password_reset', $event->user, userId: $event->user->getKey());
            }
        });
    }
}
