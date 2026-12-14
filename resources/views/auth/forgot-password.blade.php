<x-layouts.guest title="Forgot password">
    <h1 class="text-2xl font-extrabold tracking-tight text-ink-900">Reset your password</h1>
    <p class="mt-1.5 mb-7 text-sm text-slate-500">Enter your account email and we will send you a link to choose a new password.</p>
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <x-input name="email" type="email" label="Email" required autofocus autocomplete="username" />
        <button type="submit" class="btn btn-primary w-full">Send reset link</button>
    </form>
    <p class="mt-5 text-center text-sm">
        <a href="{{ route('login') }}" class="font-semibold text-brand-700 hover:text-brand-800">← Back to sign in</a>
    </p>
</x-layouts.guest>
