{{--
    Top header for desktop screens (the mobile header stays in layouts/app/sidebar.blade.php).
    Left: breadcrumb. Middle: IA search (Ctrl+K focuses it). Right: office scope, pending-deletion bell, theme, user menu.
--}}
@props([
    'title' => null,
])

@php
    $me = auth()->user();
    $canSearch = $me->hasPermission('ia.view');
    $scope = \App\Support\IaAccess::regionWide($me)
        ? __('All offices')
        : ($me->office?->code ?? __('Your office'));
    $pending = \App\Models\IaDeletionRequest::badgeCount($me);
@endphp

<flux:header class="sticky top-0 z-20 hidden h-14 items-center gap-3 border-b border-zinc-200 bg-white px-6 lg:flex dark:border-zinc-700 dark:bg-zinc-900">
    {{-- Breadcrumb --}}
    <nav aria-label="{{ __('Breadcrumb') }}" class="flex items-center gap-1.5 whitespace-nowrap text-sm text-zinc-500 dark:text-zinc-400">
        <span>{{ __('Platform') }}</span>
        @if ($title)
            <span aria-hidden="true">/</span>
            <span class="font-medium text-zinc-900 dark:text-white" aria-current="page">{{ $title }}</span>
        @endif
    </nav>

    {{-- Search: Enter opens IA Profiles filtered by the term --}}
    <div class="flex flex-1 justify-center px-4">
        @if ($canSearch)
            <form method="GET" action="{{ route('ia-profiles.index') }}" role="search" class="relative w-full max-w-md" data-header-search>
                <flux:icon.magnifying-glass class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-zinc-400" />
                <input
                    type="search"
                    name="search"
                    value="{{ request()->routeIs('ia-profiles.index') ? request('search') : '' }}"
                    placeholder="{{ __('Find an IA, CIS or NIS…') }}"
                    aria-label="{{ __('Search IA profiles') }}"
                    autocomplete="off"
                    class="h-9 w-full rounded-lg border border-zinc-200 bg-zinc-50 ps-9 pe-16 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"
                />
                <kbd class="pointer-events-none absolute end-2 top-1/2 -translate-y-1/2 rounded border border-zinc-300 bg-white px-1.5 py-0.5 text-[11px] text-zinc-500 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-400">Press Enter</kbd>
            </form>
        @endif
    </div>

    {{-- Office scope --}}
    <span class="inline-flex h-7 items-center gap-1.5 whitespace-nowrap rounded-full bg-brand-100 px-3 text-xs font-medium text-brand-900 dark:bg-brand-800/40 dark:text-brand-100" title="{{ __('Data you are viewing') }}">
        <flux:icon.building-office-2 class="size-3.5" />
        {{ $scope }}
    </span>

    {{-- Pending deletion requests (the only notification feed in IRIS today) --}}
    @if ($canSearch)
        <div class="relative">
            <flux:button
                as="a"
                :href="route('ia-profiles.deletion-requests.index')"
                variant="subtle"
                square
                icon="bell"
                wire:navigate
                aria-label="{{ $pending > 0 ? __(':n deletion request(s) need attention', ['n' => $pending]) : __('Deletion requests') }}"
            />
            @if ($pending > 0)
                <span class="pointer-events-none absolute -end-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-medium text-white">
                    {{ $pending > 99 ? '99+' : $pending }}
                </span>
            @endif
        </div>
    @endif

    {{-- Theme --}}
    <flux:button x-data x-on:click="$flux.dark = ! $flux.dark" variant="subtle" square aria-label="{{ __('Toggle theme') }}">
        <flux:icon.moon x-show="! $flux.dark" class="size-5" />
        <flux:icon.sun x-show="$flux.dark" x-cloak class="size-5" />
    </flux:button>

    {{-- User menu --}}
    <flux:dropdown position="bottom" align="end">
        <flux:profile
            :name="$me->name"
            :initials="$me->initials()"
            icon:trailing="chevron-down"
            data-test="header-user-menu-button"
        />

        <flux:menu>
            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                <flux:avatar :name="$me->name" :initials="$me->initials()" />
                <div class="grid flex-1 text-start text-sm leading-tight">
                    <flux:heading class="truncate">{{ $me->name }}</flux:heading>
                    <flux:text class="truncate">{{ $me->email }}</flux:text>
                    @if ($me->role?->name)
                        <flux:text class="truncate text-xs">{{ $me->role->name }}</flux:text>
                    @endif
                </div>
            </div>
            <flux:menu.separator />
            <flux:menu.radio.group>
                <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                    {{ __('Settings') }}
                </flux:menu.item>
                <form method="POST" action="{{ route('logout') }}" class="w-full">
                    @csrf
                    <flux:menu.item
                        as="button"
                        type="submit"
                        icon="arrow-right-start-on-rectangle"
                        class="w-full cursor-pointer"
                        data-test="logout-button"
                    >
                        {{ __('Log out') }}
                    </flux:menu.item>
                </form>
            </flux:menu.radio.group>
        </flux:menu>
    </flux:dropdown>
</flux:header>

{{-- Ctrl/Cmd+K focuses the search. On the IA Profiles page typing filters the table live; elsewhere Enter opens it filtered. Bound once, survives wire:navigate. --}}
<script>
    if (! window.__irisHeaderKeys) {
        window.__irisHeaderKeys = true;

        const tableSearchBox = () =>
            document.getElementById('ia-table')
                ?.closest('.dt-container, .dataTables_wrapper')
                ?.querySelector('.dt-search input, .dataTables_filter input');

        document.addEventListener('input', (event) => {
            if (! event.target.matches('[data-header-search] input')) return;

            const box = tableSearchBox();

            if (box) {
                box.value = event.target.value;
                box.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });

        document.addEventListener('submit', (event) => {
            if (event.target.matches('[data-header-search]') && tableSearchBox()) {
                event.preventDefault(); // already filtering the table on this page
            }
        });

        document.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                const box = document.querySelector('[data-header-search] input');

                if (box) {
                    event.preventDefault();
                    box.focus();
                    box.select();
                }
            }
        });
    }
</script>
