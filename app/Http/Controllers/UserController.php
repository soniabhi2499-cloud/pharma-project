<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\Users\UserRequest;
use App\Models\Territory;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(UserRole::class)],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $users = User::inWorkspace($request->user()->workspace_id)
            ->with('roles')
            ->when($filters['q'] ?? null, function ($query, string $term) {
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%"));
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->role($role))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'filters' => $filters,
            'roles' => UserRole::options(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('users.form', ['user' => new User, 'roles' => UserRole::options(), 'territories' => Territory::options()]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $user = DB::transaction(function () use ($request) {
            $user = new User($request->safe()->only(['name', 'email', 'phone', 'territory_id', 'password']));
            $user->workspace_id = $request->user()->workspace_id;
            $user->save();
            $user->assignRole($request->validated('role'));

            Audit::record('role_changed', $user, null, ['role' => $request->validated('role')]);

            return $user;
        });

        return redirect()->route('users.index')->with('success', __('User :name created.', ['name' => $user->name]));
    }

    public function edit(User $user): View
    {
        Gate::authorize('update', $user);

        return view('users.form', ['user' => $user->load('roles'), 'roles' => UserRole::options(), 'territories' => Territory::options()]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        DB::transaction(function () use ($request, $user) {
            $data = $request->safe()->only(['name', 'email', 'phone', 'territory_id']);
            if ($request->filled('password')) {
                $data['password'] = $request->validated('password');
            }
            $user->update($data);

            // An admin cannot change their own role, so a workspace is never left without one.
            $newRole = $request->validated('role');
            $oldRole = $user->primaryRole()?->value;
            if (! $request->user()->is($user) && $newRole && $newRole !== $oldRole) {
                $user->syncRoles([$newRole]);
                Audit::record('role_changed', $user, ['role' => $oldRole], ['role' => $newRole]);
            }
        });

        return redirect()->route('users.index')->with('success', __('User :name updated.', ['name' => $user->name]));
    }

    public function toggleStatus(User $user): RedirectResponse
    {
        Gate::authorize('toggleStatus', $user);

        $user->forceFill(['is_active' => ! $user->is_active])->save();

        return back()->with('success', $user->is_active
            ? __('User :name activated.', ['name' => $user->name])
            : __('User :name deactivated.', ['name' => $user->name]));
    }
}
