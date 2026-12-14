@php($editing = $user->exists)
@php($isSelf = $editing && $user->is(auth()->user()))
<x-layouts.app :title="$editing ? 'Edit user' : 'Add user'">
    <x-page-header :title="$editing ? 'Edit '.$user->name : 'Add user'" />

    <form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}" class="card card-body max-w-2xl space-y-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-input name="name" label="Full name" :value="$user->name" required />
            <x-input name="phone" label="Phone" :value="$user->phone" />
            <x-select name="territory_id" label="Territory" :options="$territories" :value="$user->territory_id" placeholder="— None —" />
            <x-input name="email" type="email" label="Email" :value="$user->email" required autocomplete="off" />
            @if ($isSelf)
                <div>
                    <span class="form-label">Role</span>
                    <p class="form-input bg-slate-100 text-slate-600">{{ $user->primaryRole()?->label() }}</p>
                    <p class="form-hint">You cannot change your own role.</p>
                </div>
            @else
                <x-select name="role" label="Role" :options="$roles" :value="$user->primaryRole()?->value" placeholder="Select role" required />
            @endif
        </div>

        <div class="grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
            <x-input name="password" type="password" :label="$editing ? 'New password' : 'Password'" :required="! $editing" autocomplete="new-password"
                :hint="$editing ? 'Leave blank to keep the current password.' : 'At least 8 characters, with letters and numbers.'" />
            <x-input name="password_confirmation" type="password" label="Confirm password" :required="! $editing" autocomplete="new-password" />
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="{{ route('users.index') }}" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $editing ? 'Save changes' : 'Create user' }}</button>
        </div>
    </form>
</x-layouts.app>
