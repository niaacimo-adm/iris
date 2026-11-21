@php
    $n = fn ($v, $d = 2) => $v === null ? null : number_format((float) $v, $d);
    $d = fn ($v) => $v?->format('M d, Y');
    $sections = [
        __('Basic information') => [
            __('IA name') => $profile->ia_name,
            __('IA code') => $profile->ia_code,
            __('Name of CIS') => $profile->cis_name,
            __('Name of NIS') => $profile->nis,
            __('Name of SPIP') => $profile->spip_name,
            __('Assigned to') => $profile->assignedUser?->name,
            __('President') => $profile->president_name,
            __('Contact number') => $profile->contact_number,
        ],
        __('Area & membership') => [
            __('Service area (ha)') => $n($profile->service_area_ha),
            __('FUSA (ha)') => $n($profile->fusa_ha),
            __('Canal length (km)') => $n($profile->canal_length_km, 3),
            __('Farmer beneficiaries') => $n($profile->farmer_beneficiaries, 0),
            __('Actual IA members') => $n($profile->actual_ia_members, 0),
            __('Male members') => $n($profile->male_members, 0),
            __('Female members') => $n($profile->female_members, 0),
            __('No. of TSAGs') => $n($profile->tsags_count, 0),
        ],
        __('Location & legal') => [
            __('Office') => $profile->office?->name,
            __('Province') => $profile->province?->name,
            __('District') => $profile->district?->name,
            __('Mailing address') => $profile->mailing_address,
            __('Date organized') => $d($profile->date_organized),
            __('SEC registration date') => $d($profile->sec_registration_date),
            __('SEC registration number') => $profile->sec_registration_number,
            __('IA TIN') => $profile->ia_tin,
            __('Existing contract') => $profile->existing_contract,
            __('Contract effectivity date') => $d($profile->contract_effectivity_date),
        ],
    ];
    $inputClass = 'w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs dark:border-white/10 dark:bg-zinc-900 dark:text-white';
@endphp

<x-layouts::app :title="$profile->ia_name">
    <div id="ia-page"
         data-status="{{ session('status') }}"
         data-error="{{ session('error') }}"
         data-csrf="{{ csrf_token() }}"
         class="flex w-full flex-1 flex-col gap-6">

        @if ($archived)
            <div class="ia-banner">
                {{ __('This IA profile is archived (:date, by :user). It is read-only until it is restored.', [
                    'date' => $profile->deleted_at?->format('M d, Y h:i A'),
                    'user' => $profile->updater?->name ?? __('unknown'),
                ]) }}
            </div>
        @endif

        @if ($pendingDeletion)
            <div class="ia-banner">
                {{ __('Deletion requested by :user on :date. Waiting for approval from Super Admin / Regional Staff.', [
                    'user' => $pendingDeletion->requester?->name ?? __('a user'),
                    'date' => $pendingDeletion->created_at?->format('M d, Y h:i A'),
                ]) }}
                <a href="{{ route('ia-profiles.deletion-requests.index') }}" class="underline">{{ __('View request') }}</a>
            </div>
        @endif

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl">{{ $profile->ia_name }}</flux:heading>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    <span class="ut-badge {{ $profile->status === 'operational' ? 'ut-badge-active' : 'ut-badge-inactive' }}">
                        {{ $statusLabel ?? \App\Models\IaProfile::STATUSES[$profile->status] ?? $profile->status }}
                    </span>
                    @foreach ($profile->systems() as $system)<span class="ia-sys ia-sys-{{ strtolower($system) }}">{{ $system }}</span>@endforeach
                    @if ($profile->ia_code)<span class="ut-sub">{{ $profile->ia_code }}</span>@endif
                    <span class="ut-sub">{{ $profile->office?->code }}</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <flux:button variant="ghost" icon="arrow-left" :href="$archived ? route('ia-profiles.archived') : route('ia-profiles.index')" wire:navigate>{{ $archived ? __('Back to archive') : __('Back') }}</flux:button>
                @if (((int) $mapInfo->lots > 0 || (int) $netInfo->items > 0) && ! $archived)
                    <flux:button variant="ghost" icon="globe-asia-australia" :href="route('ia-map.index', ['ia' => $profile->id])">{{ __('View on map') }}</flux:button>
                @endif
                @if ($canRestore)
                    <button type="button" class="ut-btn" data-ia-restore-profile
                            data-url="{{ route('ia-profiles.restore', $profile->id) }}"
                            data-name="{{ $profile->ia_name }}"
                            data-redirect="{{ route('ia-profiles.show', $profile->id) }}">{{ __('Restore') }}</button>
                @endif
                @if ($canEdit)
                    <flux:button variant="primary" icon="pencil-square" :href="route('ia-profiles.edit', $profile)" wire:navigate>{{ __('Edit') }}</flux:button>
                @endif
                @if ($canDelete)
                    @if ($pendingDeletion)
                        <a href="{{ route('ia-profiles.deletion-requests.index') }}" class="ut-btn" title="{{ __('Waiting for approval') }}">{{ __('Deletion pending') }}</a>
                    @else
                        <button type="button" class="ut-btn ut-btn-danger" data-ia-archive
                                data-mode="{{ $deleteMode }}"
                                data-url="{{ route('ia-profiles.destroy', $profile) }}"
                                data-request-url="{{ route('ia-profiles.deletion-requests.store', $profile) }}"
                                data-name="{{ $profile->ia_name }}"
                                data-redirect="{{ route('ia-profiles.index') }}">{{ __('Delete') }}</button>
                    @endif
                @endif
            </div>
        </div>

        @php
            $hasMap = \Illuminate\Support\Facades\Route::has('ia-profiles.map.store');
            $tabs = [
                'overview' => [__('Overview'), null],
                'lipa' => [__('LIPA'), (int) $profile->lipaEntries()->count() ?: null],
                'officers' => [__('Officers'), $profile->officers->count() ?: null],
                'cis' => [__('CIS profile'), null],
                'map' => [__('Map'), (int) $mapInfo->lots > 0 ? (int) $mapInfo->lots : null],
                'activity' => [__('Activity history'), $history->count() ?: null],
            ];
            if (! $hasMap) { unset($tabs['map']); }
        @endphp

        <div class="ia-tabs" role="tablist" aria-label="{{ __('IA profile sections') }}" id="ia-tabs">
            @foreach ($tabs as $key => [$label, $count])
                <button type="button" role="tab" class="ia-tab" id="tab-{{ $key }}" data-tab="{{ $key }}"
                        aria-controls="panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                    {{ $label }}@if ($count) <span class="ia-tab-count">{{ $count }}</span>@endif
                </button>
            @endforeach
        </div>

        {{-- ===== Overview ===== --}}
        <div class="ia-panel grid w-full items-start gap-6 xl:grid-cols-2" role="tabpanel" id="panel-overview" aria-labelledby="tab-overview" data-panel="overview">
        @foreach ($sections as $title => $items)
            <section class="ia-card {{ $loop->last ? 'xl:col-span-2' : '' }}">
                <h3 class="ia-section-title">{{ $title }}</h3>
                <dl class="ia-dl">
                    @foreach ($items as $label => $value)
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>{{ filled($value) ? $value : '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endforeach
        </div>

        {{-- ===== LIPA records (summary; the full list and the add / edit / delete are on its own page) ===== --}}
        <div class="ia-panel flex flex-col gap-6" role="tabpanel" id="panel-lipa" aria-labelledby="tab-lipa" data-panel="lipa" hidden>
        @include('ia-profiles._lipa-panel')
        </div>

        @if ($hasMap)
            <div class="ia-panel flex w-full flex-col gap-6" role="tabpanel" id="panel-map" aria-labelledby="tab-map" data-panel="map" hidden>
                @include('ia-profiles._map-card')
            </div>
        @endif

        {{-- ===== CIS Profile (the standard 3-page form: edit, Word, PDF) ===== --}}
        <div class="ia-panel flex w-full flex-col gap-6" role="tabpanel" id="panel-cis" aria-labelledby="tab-cis" data-panel="cis" hidden>
            @include('ia-profiles._cis-card')
        </div>

        {{-- ===== Officers ===== --}}
        <div class="ia-panel flex w-full flex-col gap-6" role="tabpanel" id="panel-officers" aria-labelledby="tab-officers" data-panel="officers" hidden>
        <section class="ia-card">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <h3 class="ia-section-title" style="margin:0">{{ __('IA officers') }}</h3>
                @if ($canEdit)
                    <flux:button size="sm" variant="primary" icon="plus" type="button" data-officer-add>{{ __('Add officer') }}</flux:button>
                @endif
            </div>

            @forelse ($profile->officers as $officer)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 py-3 last:border-0 dark:border-white/10">
                    <div>
                        <div class="ut-name">{{ $officer->officer_name }}</div>
                        <div class="ut-sub">
                            {{ collect([$officer->position, $officer->contact_number, $officer->email])->filter()->implode(' · ') ?: '—' }}
                        </div>
                    </div>
                    @if ($canEdit)
                        <div class="ut-actions">
                            <button type="button" class="ut-btn" data-officer-edit
                                    data-officer="{{ json_encode(['id' => $officer->id, 'officer_name' => $officer->officer_name, 'position' => $officer->position, 'contact_number' => $officer->contact_number, 'email' => $officer->email, 'url' => route('ia-profiles.officers.update', [$profile, $officer])]) }}">{{ __('Edit') }}</button>
                            <button type="button" class="ut-btn ut-btn-danger" data-officer-delete
                                    data-url="{{ route('ia-profiles.officers.destroy', [$profile, $officer]) }}"
                                    data-name="{{ $officer->officer_name }}">{{ __('Delete') }}</button>
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-sm text-zinc-500">{{ __('No officers recorded yet.') }}</p>
            @endforelse
        </section>
        </div>

        @if ($canEdit)
            <div id="officer-modal" class="ia-modal" hidden>
                <form id="officer-form" class="ia-modal-panel is-narrow" novalidate autocomplete="off"
                      data-store-url="{{ route('ia-profiles.officers.store', $profile) }}">
                    <div class="ia-modal-head">
                        <h3 id="officer-modal-title">{{ __('Add officer') }}</h3>
                        <button type="button" class="ia-modal-x" data-modal-close aria-label="{{ __('Close') }}">&times;</button>
                    </div>
                    <div class="ia-modal-body">
                        <div>
                            <label class="ia-label" for="officer-officer_name">{{ __('Name *') }}</label>
                            <input class="ia-input" id="officer-officer_name" name="officer_name" maxlength="255">
                        </div>
                        <div>
                            <label class="ia-label" for="officer-position">{{ __('Position') }}</label>
                            <input class="ia-input" id="officer-position" name="position" maxlength="100" placeholder="{{ __('e.g. Treasurer') }}">
                        </div>
                        <div>
                            <label class="ia-label" for="officer-contact_number">{{ __('Contact number') }}</label>
                            <input class="ia-input" id="officer-contact_number" name="contact_number" inputmode="tel" maxlength="20">
                        </div>
                        <div>
                            <label class="ia-label" for="officer-email">{{ __('Email') }}</label>
                            <input class="ia-input" id="officer-email" name="email" type="email" maxlength="190">
                        </div>
                    </div>
                    <div class="ia-modal-foot">
                        <button type="button" class="ut-btn" data-modal-close>{{ __('Cancel') }}</button>
                        <button type="submit" class="ut-btn" id="officer-save" style="background:#16a34a;color:#fff;border-color:#16a34a">{{ __('Save officer') }}</button>
                    </div>
                </form>
            </div>
        @endif

        {{-- ===== History (newest first; 15 at a time) ===== --}}
        <div class="ia-panel flex w-full flex-col gap-6" role="tabpanel" id="panel-activity" aria-labelledby="tab-activity" data-panel="activity" hidden>
        <section class="ia-card">
            <h3 class="ia-section-title">{{ __('Activity history') }}</h3>

            @forelse ($history as $item)
                <div class="ia-history-item ia-history-{{ $item->action }}" data-history-item>
                    <div class="text-sm font-medium text-zinc-900 dark:text-white">{{ $item->description }}</div>
                    @if ($item->field_name)
                        <div class="ia-history-change">
                            <span class="ia-old">{{ $item->old_value ?? '—' }}</span>
                            <span>→</span>
                            <span class="ia-new">{{ $item->new_value ?? '—' }}</span>
                        </div>
                    @endif
                    <div class="ut-sub">
                        {{ $item->user?->name ?? __('System') }} · {{ $item->created_at?->format('M d, Y h:i A') }}
                    </div>
                </div>
            @empty
                <p class="text-sm text-zinc-500">{{ __('No activity recorded yet.') }}</p>
            @endforelse

            @if ($history->count() > 15)
                <div class="mt-4 flex items-center justify-between gap-3">
                    <span class="ut-sub" id="history-count"></span>
                    <button type="button" class="ut-btn" id="history-more">{{ __('Show 15 more') }}</button>
                </div>
            @endif
            @if ($history->count() >= 50)
                <p class="ut-sub mt-3">{{ __('Showing the latest 50 changes. The full trail is in the Audit log.') }}</p>
            @endif
        </section>
        </div>

        <script>
            (function () {
                const init = () => {
                    const bar = document.getElementById('ia-tabs');
                    if (! bar || bar.dataset.ready) return;
                    bar.dataset.ready = '1';

                    const tabs = [...bar.querySelectorAll('[data-tab]')];
                    const panels = [...document.querySelectorAll('[data-panel]')];
                    const names = tabs.map((t) => t.dataset.tab);

                    const show = (name, focus) => {
                        if (! names.includes(name)) name = 'overview';
                        tabs.forEach((t) => {
                            const on = t.dataset.tab === name;
                            t.setAttribute('aria-selected', on ? 'true' : 'false');
                            t.tabIndex = on ? 0 : -1;
                            if (on && focus) t.focus();
                        });
                        panels.forEach((p) => { p.hidden = p.dataset.panel !== name; });
                        if (name === 'lipa') window.dispatchEvent(new Event('resize'));
                        try { history.replaceState(null, '', '#' + name); } catch (e) {}
                    };

                    tabs.forEach((t, i) => {
                        t.addEventListener('click', () => show(t.dataset.tab));
                        t.addEventListener('keydown', (e) => {
                            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                            e.preventDefault();
                            const next = (i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                            show(tabs[next].dataset.tab, true);
                        });
                    });

                    // A page that was just saved or uploaded to comes back on the tab it was on.
                    show(location.hash.replace('#', ''));

                    // Activity history: show 15, then 15 more each click.
                    const items = [...document.querySelectorAll('[data-history-item]')];
                    const more = document.getElementById('history-more');
                    const label = document.getElementById('history-count');
                    let shown = 15;
                    const paint = () => {
                        items.forEach((el, i) => { el.hidden = i >= shown; });
                        if (label) label.textContent = Math.min(shown, items.length) + ' / ' + items.length;
                        if (more) more.hidden = shown >= items.length;
                    };
                    if (more) more.addEventListener('click', () => { shown += 15; paint(); });
                    paint();
                };

                document.addEventListener('DOMContentLoaded', init);
                document.addEventListener('livewire:navigated', init);
                if (document.readyState !== 'loading') init();
            })();
        </script>
    </div>
</x-layouts::app>
