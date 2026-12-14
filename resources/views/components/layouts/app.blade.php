@props(['title' => null])
@php
    $authUser = auth()->user();
    $dueTasks = $authUser->can('tasks.manage') ? \App\Models\Task::due()->for($authUser)->count() : 0;
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $quick = array_values(array_filter([
        $authUser->can('visits.manage') ? ['route' => 'visits.create', 'label' => 'Log visit', 'icon' => 'list', 'tone' => 'from-sky-400 to-sky-600'] : null,
        $authUser->can('orders.manage') ? ['route' => 'orders.create', 'label' => 'Book order', 'icon' => 'cart', 'tone' => 'from-brand-400 to-brand-600'] : null,
        $authUser->can('payments.manage') ? ['route' => 'receipts.create', 'label' => 'Record receipt', 'icon' => 'cash', 'tone' => 'from-emerald-400 to-emerald-600'] : null,
        $authUser->can('expenses.manage') ? ['route' => 'expenses.create', 'label' => 'Add expense', 'icon' => 'wallet', 'tone' => 'from-amber-400 to-orange-500'] : null,
        $authUser->can('tasks.manage') ? ['route' => 'tasks.create', 'label' => 'Add reminder', 'icon' => 'bell', 'tone' => 'from-violet-400 to-violet-600'] : null,
    ]));
    $bottom = array_values(array_filter([
        ['href' => route('dashboard'), 'label' => 'Home', 'icon' => 'home', 'active' => request()->routeIs('dashboard')],
        $authUser->can('visits.view')
            ? ['href' => route('beat-plans.today'), 'label' => 'Today', 'icon' => 'calendar', 'active' => request()->routeIs('beat-plans.*', 'visits.*')]
            : ($authUser->can('orders.view') ? ['href' => route('orders.index'), 'label' => 'Orders', 'icon' => 'cart', 'active' => request()->routeIs('orders.*')] : null),
        'fab',
        $authUser->can('tasks.manage')
            ? ['href' => route('tasks.index'), 'label' => 'Tasks', 'icon' => 'tasks', 'active' => request()->routeIs('tasks.*'), 'badge' => $dueTasks]
            : ($authUser->can('reports.view') ? ['href' => route('reports.index'), 'label' => 'Reports', 'icon' => 'chart', 'active' => request()->routeIs('reports.*')] : null),
        'menu',
    ]));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f172a">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-700 antialiased">
    {{-- Soft brand glow behind the top of every page. --}}
    <div aria-hidden="true" class="pointer-events-none fixed inset-x-0 top-0 -z-10 h-[460px] bg-[radial-gradient(55%_60%_at_85%_0%,rgb(20_173_148/0.13),transparent_70%),radial-gradient(45%_55%_at_15%_0%,rgb(14_165_233/0.09),transparent_70%)] print:hidden"></div>

    <div id="sidebar-backdrop" class="animate-fade fixed inset-0 z-40 hidden bg-ink-950/60 backdrop-blur-sm lg:hidden" data-sidebar-toggle></div>

    <aside id="sidebar" class="print:hidden fixed inset-y-0 left-0 z-50 flex w-[17.5rem] -translate-x-full flex-col overflow-hidden bg-ink-950 shadow-2xl transition-transform duration-300 ease-[cubic-bezier(.2,.7,.2,1)] lg:w-64 lg:translate-x-0 lg:shadow-none">
        <div aria-hidden="true" class="bg-grid-light pointer-events-none absolute inset-0 opacity-40 [mask-image:linear-gradient(to_bottom,black,transparent_45%)]"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -top-24 -right-24 h-64 w-64 rounded-full bg-brand-500/20 blur-3xl"></div>
        <div class="relative flex h-16 shrink-0 items-center justify-between px-5">
            <a href="{{ route('dashboard') }}" aria-label="Dashboard"><x-brand dark /></a>
            <button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-white/10 hover:text-white lg:hidden" data-sidebar-toggle aria-label="Close menu"><x-icon name="x" class="h-5 w-5" /></button>
        </div>
        @if ($quick)
            <div class="relative px-4 pt-1 pb-3">
                <a href="{{ route($quick[0]['route']) }}" class="flex items-center justify-center gap-2 rounded-xl bg-white/[0.06] px-3 py-2.5 text-sm font-semibold text-white ring-1 ring-white/10 transition hover:bg-white/[0.1]">
                    <x-icon name="plus" class="h-4 w-4 text-brand-300" /> {{ $quick[0]['label'] }}
                </a>
            </div>
        @endif
        <nav class="relative flex-1 space-y-0.5 overflow-y-auto px-3 pb-6 [scrollbar-width:thin]" aria-label="Main">
            <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="home">Dashboard</x-nav-link>
            @can('tasks.manage')
                <x-nav-link :href="route('tasks.index')" :active="request()->routeIs('tasks.*')" icon="tasks">Tasks &amp; reminders</x-nav-link>
            @endcan
            @can('reports.view')
                <x-nav-link :href="route('reports.index')" :active="request()->routeIs('reports.*')" icon="chart">Reports</x-nav-link>
            @endcan

            @can('visits.view')
                <x-nav-section>Field work</x-nav-section>
                <x-nav-link :href="route('beat-plans.today')" :active="request()->routeIs('beat-plans.show') && request()->route('date') === today()->toDateString()" icon="check">Today's plan</x-nav-link>
                <x-nav-link :href="route('beat-plans.index')" :active="request()->routeIs('beat-plans.index') || (request()->routeIs('beat-plans.show') && request()->route('date') !== today()->toDateString())" icon="calendar">Beat plan</x-nav-link>
                <x-nav-link :href="route('visits.index')" :active="request()->routeIs('visits.*')" icon="list">Visits (DCR)</x-nav-link>
                <x-nav-link :href="route('follow-ups.index')" :active="request()->routeIs('follow-ups.*')" icon="bell">Follow-ups</x-nav-link>
            @endcan

            @if ($authUser->can('orders.view') || $authUser->can('fulfilment.view'))
                <x-nav-section>Sales</x-nav-section>
            @endif
            @can('orders.view')
                <x-nav-link :href="route('orders.index')" :active="request()->routeIs('orders.*')" icon="cart">Orders</x-nav-link>
            @endcan
            @can('fulfilment.view')
                <x-nav-link :href="route('dispatches.index')" :active="request()->routeIs('dispatches.*')" icon="truck">Dispatches</x-nav-link>
                <x-nav-link :href="route('invoices.index')" :active="request()->routeIs('invoices.*')" icon="document">Invoices</x-nav-link>
                <x-nav-link :href="route('returns.index')" :active="request()->routeIs('returns.*')" icon="return">Returns</x-nav-link>
                <x-nav-link :href="route('credit-notes.index')" :active="request()->routeIs('credit-notes.*')" icon="receipt">Credit notes</x-nav-link>
            @endcan

            @can('payments.view')
                <x-nav-section>Receivables</x-nav-section>
                <x-nav-link :href="route('receipts.index')" :active="request()->routeIs('receipts.*')" icon="cash">Receipts</x-nav-link>
                <x-nav-link :href="route('ageing.index')" :active="request()->routeIs('ageing.*', 'ledger.*')" icon="clock">Outstanding &amp; ageing</x-nav-link>
            @endcan
            @can('payments.manage')
                <x-nav-link :href="route('opening-dues.create')" :active="request()->routeIs('opening-dues.*')" icon="upload">Opening dues</x-nav-link>
            @endcan

            @if ($authUser->can('targets.manage') || $authUser->can('expenses.manage'))
                <x-nav-section>Team</x-nav-section>
            @endif
            @can('targets.manage')
                <x-nav-link :href="route('targets.index')" :active="request()->routeIs('targets.*')" icon="target">Targets</x-nav-link>
            @endcan
            @can('expenses.manage')
                <x-nav-link :href="route('expenses.index')" :active="request()->routeIs('expenses.*')" icon="wallet">Expenses</x-nav-link>
            @endcan

            @can('masters.view')
                <x-nav-section>Masters</x-nav-section>
                <x-nav-link :href="route('doctors.index')" :active="request()->routeIs('doctors.*')" icon="doctor">Doctors</x-nav-link>
                <x-nav-link :href="route('customers.index')" :active="request()->routeIs('customers.*')" icon="building">Stockists &amp; Chemists</x-nav-link>
                <x-nav-link :href="route('products.index')" :active="request()->routeIs('products.*')" icon="cube">Products</x-nav-link>
                <x-nav-link :href="route('territories.index')" :active="request()->routeIs('territories.*')" icon="map">Territories</x-nav-link>
            @endcan
            @can('masters.import')
                <x-nav-link :href="route('import.index')" :active="request()->routeIs('import.*')" icon="upload">Import from Excel</x-nav-link>
            @endcan

            @if ($authUser->can('users.manage') || $authUser->can('settings.manage') || $authUser->can('audit.view'))
                <x-nav-section>Administration</x-nav-section>
            @endif
            @can('users.manage')
                <x-nav-link :href="route('users.index')" :active="request()->routeIs('users.*')" icon="users">Users</x-nav-link>
            @endcan
            @can('settings.manage')
                <x-nav-link :href="route('settings.edit')" :active="request()->routeIs('settings.*')" icon="cog">Settings</x-nav-link>
            @endcan
            @can('audit.view')
                <x-nav-link :href="route('audit.index')" :active="request()->routeIs('audit.*')" icon="clipboard">Audit Log</x-nav-link>
            @endcan
        </nav>
        <div class="relative border-t border-white/[0.06] p-3">
            <a href="{{ route('profile.edit') }}" class="flex items-center gap-3 rounded-xl p-2 transition hover:bg-white/[0.05]">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-linear-to-br from-brand-300 to-accent-500 text-sm font-bold text-ink-950">{{ strtoupper(mb_substr($authUser->name, 0, 1)) }}</span>
                <span class="min-w-0">
                    <span class="block truncate text-sm font-semibold text-white">{{ $authUser->name }}</span>
                    <span class="block truncate text-xs text-slate-400">{{ $authUser->workspace->name }}</span>
                </span>
            </a>
        </div>
    </aside>

    <div class="lg:pl-64 print:pl-0">
        <header class="print:hidden sticky top-0 z-30 border-b border-slate-200/70 bg-white/75 backdrop-blur-xl supports-[backdrop-filter]:bg-white/65">
            <div class="mx-auto flex h-16 max-w-7xl items-center gap-2 px-4 sm:px-6">
                <a href="{{ route('dashboard') }}" class="lg:hidden" aria-label="Dashboard"><x-brand /></a>
                <div class="hidden min-w-0 lg:block">
                    <p class="truncate text-sm font-semibold text-ink-900">{{ $greeting }}, {{ \Illuminate\Support\Str::before($authUser->name, ' ') }}</p>
                    <p class="truncate text-xs text-slate-500">{{ now()->format('l, d F Y') }} · {{ $authUser->workspace->name }}</p>
                </div>

                <div class="ml-auto flex items-center gap-1.5">
                    @if ($quick)
                        <div class="relative hidden lg:block">
                            <button type="button" class="btn btn-primary" data-menu-button="quick-menu" aria-haspopup="true"><x-icon name="plus" class="h-4 w-4" /> New</button>
                            <div id="quick-menu" data-menu class="absolute right-0 mt-2 hidden w-60 origin-top-right rounded-2xl border border-slate-200/80 bg-white p-1.5 shadow-[var(--shadow-lift)]">
                                @foreach ($quick as $q)
                                    <a href="{{ route($q['route']) }}" class="flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm font-medium text-ink-700 hover:bg-slate-50">
                                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-linear-to-br {{ $q['tone'] }} text-white"><x-icon :name="$q['icon']" class="h-4 w-4" /></span>{{ $q['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    @can('tasks.manage')
                        <a href="{{ route('tasks.index') }}" class="relative rounded-xl p-2.5 text-slate-500 transition hover:bg-slate-100 hover:text-ink-900" title="{{ $dueTasks }} task(s) due" aria-label="{{ $dueTasks }} task(s) due">
                            <x-icon name="bell" @class(['h-[22px] w-[22px]', 'origin-top animate-[wiggle_1.2s_ease-in-out_2]' => $dueTasks]) />
                            @if ($dueTasks)
                                <span class="absolute top-1 right-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white ring-2 ring-white">{{ $dueTasks > 99 ? '99+' : $dueTasks }}</span>
                            @endif
                        </a>
                    @endcan
                    <div class="relative">
                        <button type="button" class="flex items-center gap-2 rounded-xl p-1 pr-1 text-sm transition hover:bg-slate-100 sm:pr-2" data-menu-button="user-menu" aria-haspopup="true" aria-label="Account menu">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-linear-to-br from-brand-400 to-accent-500 text-sm font-bold text-white">{{ strtoupper(mb_substr($authUser->name, 0, 1)) }}</span>
                            <span class="hidden text-left sm:block">
                                <span class="block text-[0.8125rem] leading-tight font-semibold text-ink-900">{{ $authUser->name }}</span>
                                <span class="block text-[0.6875rem] leading-tight text-slate-500">{{ $authUser->primaryRole()?->label() }}</span>
                            </span>
                            <x-icon name="chevron-down" class="hidden h-4 w-4 text-slate-400 sm:block" />
                        </button>
                        <div id="user-menu" data-menu class="absolute right-0 mt-2 hidden w-56 origin-top-right rounded-2xl border border-slate-200/80 bg-white p-1.5 shadow-[var(--shadow-lift)]">
                            <div class="px-3 py-2 sm:hidden">
                                <p class="text-sm font-semibold text-ink-900">{{ $authUser->name }}</p>
                                <p class="text-xs text-slate-500">{{ $authUser->primaryRole()?->label() }}</p>
                            </div>
                            <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm font-medium text-ink-700 hover:bg-slate-50">
                                <x-icon name="user" class="h-4 w-4 text-slate-400" /> My profile
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-sm font-medium text-rose-600 hover:bg-rose-50">
                                    <x-icon name="logout" class="h-4 w-4" /> Log out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <main id="content" class="mx-auto max-w-7xl px-4 pt-5 pb-32 sm:px-6 sm:pt-7 lg:pb-12 print:max-w-none print:p-0">
            {{ $slot }}
        </main>
    </div>

    <x-flash />

    {{-- Phones: bottom navigation with a quick-action button in the middle. --}}
    <nav class="print:hidden fixed inset-x-0 bottom-0 z-30 border-t border-slate-200/70 bg-white/85 backdrop-blur-xl pb-safe lg:hidden" aria-label="Quick navigation">
        <div class="mx-auto grid h-16 max-w-md grid-cols-5 items-center px-2">
            @foreach ($bottom as $item)
                @if ($item === 'fab')
                    <div class="flex justify-center">
                        @if ($quick)
                            <button type="button" data-sheet-toggle class="-mt-7 flex h-14 w-14 items-center justify-center rounded-2xl bg-linear-to-br from-brand-400 to-accent-600 text-white shadow-[0_12px_28px_-8px_rgb(11_139_121/0.8)] ring-4 ring-white transition active:scale-90" aria-label="Quick actions">
                                <x-icon name="plus" class="h-7 w-7" />
                            </button>
                        @endif
                    </div>
                @elseif ($item === 'menu')
                    <button type="button" data-sidebar-toggle class="flex flex-col items-center gap-0.5 py-1 text-[0.6875rem] font-semibold text-slate-500">
                        <x-icon name="menu" class="h-6 w-6" /> Menu
                    </button>
                @else
                    <a href="{{ $item['href'] }}" @class(['relative flex flex-col items-center gap-0.5 py-1 text-[0.6875rem] font-semibold transition', 'text-brand-700' => $item['active'], 'text-slate-500' => ! $item['active']])>
                        <span @class(['flex h-7 w-12 items-center justify-center rounded-full transition', 'bg-brand-50' => $item['active']])><x-icon :name="$item['icon']" class="h-[22px] w-[22px]" /></span>
                        {{ $item['label'] }}
                        @if (! empty($item['badge']))
                            <span class="absolute top-0 right-2 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[9px] font-bold text-white ring-2 ring-white">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                        @endif
                    </a>
                @endif
            @endforeach
        </div>
    </nav>

    @if ($quick)
        <div id="quick-sheet" class="fixed inset-0 z-50 hidden lg:hidden" role="dialog" aria-modal="true" aria-label="Quick actions">
            <div class="animate-fade absolute inset-0 bg-ink-950/50 backdrop-blur-sm" data-sheet-toggle></div>
            <div class="animate-sheet absolute inset-x-0 bottom-0 rounded-t-[1.75rem] bg-white p-5 pb-8 shadow-2xl pb-safe">
                <div class="mx-auto mb-4 h-1.5 w-10 rounded-full bg-slate-200"></div>
                <p class="mb-3 text-sm font-bold text-ink-900">Quick actions</p>
                <div class="stagger grid grid-cols-3 gap-3">
                    @foreach ($quick as $q)
                        <a href="{{ route($q['route']) }}" class="flex flex-col items-center gap-2 rounded-2xl border border-slate-100 bg-slate-50/60 p-3 text-center text-xs font-semibold text-ink-700 transition active:scale-95">
                            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-linear-to-br {{ $q['tone'] }} text-white shadow-md"><x-icon :name="$q['icon']" class="h-5 w-5" /></span>
                            {{ $q['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</body>
</html>
