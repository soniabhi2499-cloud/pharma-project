<x-layouts.guest title="Choose a new password">
    <h1 class="mb-7 text-2xl font-extrabold tracking-tight text-ink-900">Choose a new password</h1>
    <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-input name="email" type="email" label="Email" :value="$email" required autocomplete="username" />
        <x-input name="password" type="password" label="New password" required autocomplete="new-password" hint="At least 8 characters, with letters and numbers." />
        <x-input name="password_confirmation" type="password" label="Confirm new password" required autocomplete="new-password" />
        <button type="submit" class="btn btn-primary w-full">Reset password</button>
    </form>
</x-layouts.guest>
