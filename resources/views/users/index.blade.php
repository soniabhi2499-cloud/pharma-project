<x-layouts.app title="Users">
    <x-page-header title="Users" subtitle="People who can sign in to this workspace.">
        <a href="{{ route('users.create') }}" class="btn btn-primary"><x-icon name="plus" class="h-4 w-4" /> Add user</a>
    </x-page-header>

    <form method="GET" class="card card-body mb-4 grid gap-3 sm:grid-cols-4 sm:items-end">
        <x-input name="q" label="Search" :value="$filters['q'] ?? ''" placeholder="Name, email or phone" />
        <x-select name="role" label="Role" :options="$roles" :value="$filters['role'] ?? ''" placeholder="All roles" />
        <x-select name="status" label="Status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :value="$filters['status'] ?? ''" placeholder="All" />
        <div class="flex gap-2">
            <button type="submit" class="btn btn-secondary"><x-icon name="search" class="h-4 w-4" /> Filter</button>
            @if (array_filter($filters))
                <a href="{{ route('users.index') }}" class="btn btn-secondary">Clear</a>
            @endif
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Contact</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Last login</th>
                    <th><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($users as $user)
                    <tr>
                        <td class="font-medium text-slate-900">{{ $user->name }}@if ($user->is(auth()->user())) <span class="text-xs text-slate-400">(you)</span>@endif</td>
                        <td>
                            <div>{{ $user->email }}</div>
                            <div class="text-xs text-slate-500">{{ $user->phone }}</div>
                        </td>
                        <td>{{ $user->primaryRole()?->label() ?? '—' }}</td>
                        <td>
                            @if ($user->is_active)
                                <span class="badge bg-emerald-50 text-emerald-700">Active</span>
                            @else
                                <span class="badge bg-slate-100 text-slate-600">Inactive</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-slate-500">{{ $user->last_login_at?->format('d M Y, h:i A') ?? 'Never' }}</td>
                        <td class="whitespace-nowrap text-right">
                            <a href="{{ route('users.edit', $user) }}" class="btn btn-secondary btn-sm">Edit</a>
                            @unless ($user->is(auth()->user()))
                                <form method="POST" action="{{ route('users.status', $user) }}" class="inline"
                                    data-confirm="{{ $user->is_active ? 'Deactivate '.$user->name.'? They will be signed out and cannot log in.' : 'Activate '.$user->name.'?' }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-secondary btn-sm">{{ $user->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center text-slate-500">No users match these filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $users->links() }}</div>
</x-layouts.app>
