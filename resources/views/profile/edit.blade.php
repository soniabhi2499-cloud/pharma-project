<x-layouts.app title="My profile">
    <x-page-header title="My profile" subtitle="Update your contact details and password." />

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card card-body" aria-labelledby="details-heading">
            <h2 id="details-heading" class="mb-4 font-semibold text-ink-900">Details</h2>
            <form method="POST" action="{{ route('profile.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-input name="name" label="Full name" :value="$user->name" required />
                <x-input name="email" type="email" label="Email" :value="$user->email" required autocomplete="username" />
                <x-input name="phone" label="Phone" :value="$user->phone" autocomplete="tel" />
                <x-select name="territory_id" label="Territory" :options="$territories" :value="$user->territory_id" placeholder="— None —" />
                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary">Save details</button>
                </div>
            </form>
        </section>

        <section class="card card-body" aria-labelledby="password-heading">
            <h2 id="password-heading" class="mb-4 font-semibold text-ink-900">Change password</h2>
            <form method="POST" action="{{ route('profile.password') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-input name="current_password" type="password" label="Current password" bag="password" required autocomplete="current-password" />
                <x-input name="password" id="new_password" type="password" label="New password" bag="password" required autocomplete="new-password" hint="At least 8 characters, with letters and numbers." />
                <x-input name="password_confirmation" type="password" label="Confirm new password" bag="password" required autocomplete="new-password" />
                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary">Change password</button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.app>
