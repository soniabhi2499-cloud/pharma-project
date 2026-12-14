<x-layouts.guest title="Sign in">
    <h1 class="text-2xl font-extrabold tracking-tight text-ink-900 sm:text-3xl">Welcome back</h1>
    <p class="mt-1.5 mb-7 text-sm text-slate-500">Sign in to your account to continue your day.</p>
    <form method="POST" action="{{ route('login.store') }}" class="space-y-4">
        @csrf
        <x-input name="email" type="email" label="Email" required autofocus autocomplete="username" placeholder="you@company.com" />
        <x-input name="password" type="password" label="Password" required autocomplete="current-password" placeholder="••••••••" />
        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2 text-slate-600">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                Remember me
            </label>
            <a href="{{ route('password.request') }}" class="font-semibold text-brand-700 hover:text-brand-800">Forgot password?</a>
        </div>
        <button type="submit" class="btn btn-primary min-h-12 w-full text-base">Sign in <x-icon name="chevron-down" class="h-4 w-4 -rotate-90" /></button>
    </form>
</x-layouts.guest>
