@php
    $selectClass = 'w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs dark:border-white/10 dark:bg-zinc-900 dark:text-white';
    $labelClass = 'mb-1 block text-sm font-medium text-zinc-800 dark:text-white';
    $v = fn (string $k, $default = null) => old($k, $cis->{$k} ?? $default);
    $d = fn (string $k) => old($k, $cis->{$k}?->format('Y-m-d'));
    $dec = fn (string $k, int $max = 4) => old($k, $cis->{$k} !== null ? \App\Support\CisProfileData::num($cis->{$k}, $max) : null);
    $rowsOf = fn (string $k) => old($k, $cis->{$k} ?? []);
    $canExport = auth()->user()->hasPermission('ia.export');
@endphp

<x-layouts::app :title="__('CIS Profile').' - '.$profile->ia_name">
    <div id="ia-page"
         data-status="{{ session('status') }}"
         data-error="{{ session('error') }}"
         data-errors="{{ json_encode($errors->all()) }}"
         class="flex w-full flex-1 flex-col gap-6">

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl">{{ __("Communal Irrigation System's Profile") }}</flux:heading>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    <a href="{{ route('ia-profiles.show', $profile) }}#cis" class="ut-name">{{ $profile->ia_name }}</a>
                    <span class="ut-sub">{{ $profile->province?->name }}</span>
                </div>
                <flux:subheading>{{ __('Fill in what you have. Empty parts print as blank lines. The IA name, address, SEC details, members and service area come from the IA profile.') }}</flux:subheading>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <flux:button variant="ghost" icon="arrow-left" :href="route('ia-profiles.show', $profile).'#cis'" wire:navigate>{{ __('Back to profile') }}</flux:button>
                @if ($canExport)
                    <flux:button variant="ghost" icon="arrow-down-tray" :href="route('ia-profiles.cis-profile.docx', $profile)">{{ __('Word') }}</flux:button>
                    <flux:button variant="ghost" icon="arrow-down-tray" :href="route('ia-profiles.cis-profile.pdf', $profile)" target="_blank">{{ __('PDF') }}</flux:button>
                @endif
            </div>
        </div>

        @if ($errors->any())
            <div class="ia-banner">
                <strong>{{ __('Please check the form:') }}</strong>
                <ul class="mt-1 list-disc ps-5">@foreach ($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('ia-profiles.cis-profile.update', $profile) }}" class="flex flex-col gap-6" id="cis-form" autocomplete="off">
            @csrf
            @method('PUT')

            {{-- ===== I. General information ===== --}}
            <section class="ia-card">
                <h3 class="ia-section-title">{{ __('I. General information') }}</h3>
                <div class="grid gap-4 md:grid-cols-2">
                    <flux:input :label="__('Name of system')" :value="$profile->cis_name ?: $profile->ia_name" disabled />
                    <flux:input name="municipalities" :label="__('Municipality / ies')" :value="$v('municipalities', $profile->province?->name)" />
                    <div class="md:col-span-2">
                        <label class="{{ $labelClass }}" for="barangays">{{ __('Barangays covered') }}</label>
                        <textarea id="barangays" name="barangays" rows="2" class="{{ $selectClass }}">{{ $v('barangays') }}</textarea>
                    </div>
                    <flux:input name="water_source" :label="__('Water source')" :value="$v('water_source')" />
                    <flux:input name="permit_no" :label="__('Water permit number')" :value="$v('permit_no')" />
                    <flux:input type="date" name="permit_date" :label="__('Water permit date')" :value="$d('permit_date')" />
                    <flux:input type="number" step="any" min="0" name="watershed_km2" :label="__('Watershed area (sq. kms.)')" :value="$dec('watershed_km2', 3)" />
                    <flux:input :label="__('Service area (has.) — from the IA profile')" :value="\App\Support\CisProfileData::num($profile->service_area_ha)" disabled />
                    <div></div>
                    <div>
                        <flux:input type="number" step="any" min="0" id="irrigated_wet_ha" name="irrigated_wet_ha" :label="__('Irrigated area, wet season (has.)')" :value="$dec('irrigated_wet_ha')" />
                        @isset($lipaHint['wet'])
                            <button type="button" class="cis-hint" data-fill="irrigated_wet_ha" data-value="{{ $lipaHint['wet']['ha'] }}">{{ __('Use LIPA :y wet: :ha ha', ['y' => $lipaHint['wet']['year'], 'ha' => $lipaHint['wet']['ha']]) }}</button>
                        @endisset
                    </div>
                    <div>
                        <flux:input type="number" step="any" min="0" id="irrigated_dry_ha" name="irrigated_dry_ha" :label="__('Irrigated area, dry season (has.)')" :value="$dec('irrigated_dry_ha')" />
                        @isset($lipaHint['dry'])
                            <button type="button" class="cis-hint" data-fill="irrigated_dry_ha" data-value="{{ $lipaHint['dry']['ha'] }}">{{ __('Use LIPA :y dry: :ha ha', ['y' => $lipaHint['dry']['year'], 'ha' => $lipaHint['dry']['ha']]) }}</button>
                        @endisset
                    </div>
                </div>
            </section>

            {{-- ===== II. Physical aspect ===== --}}
            <section class="ia-card">
                <h3 class="ia-section-title">{{ __('II. Physical aspect') }}</h3>

                <div class="ia-fieldset-title">{{ __('1. Record of construction / rehabilitation works undertaken') }}</div>
                @include('ia-profiles._cis-rows', ['name' => 'works', 'columns' => $tables['works'], 'rows' => $rowsOf('works'), 'addLabel' => __('Add work')])

                <div class="ia-fieldset-title mt-6">{{ __('2. Irrigation facilities') }}</div>
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label class="{{ $labelClass }}" for="irrigation_type">{{ __('Type of irrigation') }}</label>
                        <select id="irrigation_type" name="irrigation_type" class="{{ $selectClass }}">
                            <option value="">—</option>
                            @foreach (['gravity' => __('Gravity'), 'gravity_pump' => __('Gravity with pump'), 'pump' => __('Pump')] as $val => $lbl)
                                <option value="{{ $val }}" @selected($v('irrigation_type') === $val)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <flux:input name="diversion_units" :label="__('a. Diversion works (units)')" :value="$v('diversion_units')" />
                    <flux:input name="diversion_type" :label="__('Type of diversion (e.g. barrage)')" :value="$v('diversion_type')" />
                    <flux:input name="pump_units" :label="__('Pump (units)')" :value="$v('pump_units')" />
                    <flux:input name="pump_type" :label="__('Pump type (STW / surface)')" :value="$v('pump_type')" />
                </div>

                <div class="ia-fieldset-title mt-6">{{ __('b. Canals and structures') }}</div>
                @include('ia-profiles._cis-rows', ['name' => 'canals', 'columns' => $tables['canals'], 'rows' => $rowsOf('canals'), 'addLabel' => __('Add canal')])

                <div class="mt-4 grid gap-4 md:grid-cols-3">
                    <flux:input name="drainage" :label="__('c. Drainage facilities (kms.)')" :value="$v('drainage')" placeholder="none" />
                    <flux:input name="access_road" :label="__('d. Access road (kms.)')" :value="$v('access_road')" placeholder="none" />
                </div>
            </section>

            {{-- ===== III. Institutional aspect ===== --}}
            <section class="ia-card">
                <h3 class="ia-section-title">{{ __('III. Institutional aspect') }}</h3>
                <p class="ut-sub mb-3">{{ __('Name, address, date organized, firmed-up members and SEC registration are taken from the IA profile.') }}</p>
                <div class="grid gap-4 md:grid-cols-3">
                    <flux:input type="number" min="0" name="potential_members" :label="__('Membership: potential')" :value="$v('potential_members')" />
                    <flux:input type="number" min="0" name="bods" :label="__('Number of BODs')" :value="$v('bods')" :placeholder="$officersCount ? (string) $officersCount.' ('.__('officers on the profile').')' : ''" />
                </div>

                <div class="ia-fieldset-title mt-6">{{ __('6. MOA signed') }}</div>
                @include('ia-profiles._cis-rows', ['name' => 'moa', 'columns' => $tables['moa'], 'rows' => $rowsOf('moa'), 'addLabel' => __('Add MOA')])

                <div class="ia-fieldset-title mt-6">{{ __('7. Turn-over') }}</div>
                @include('ia-profiles._cis-rows', ['name' => 'turnover', 'columns' => $tables['turnover'], 'rows' => $rowsOf('turnover'), 'addLabel' => __('Add turn-over')])

                <div class="ia-fieldset-title mt-6">{{ __('8. Training conducted') }}</div>
                @include('ia-profiles._cis-rows', ['name' => 'trainings', 'columns' => $tables['trainings'], 'rows' => $rowsOf('trainings'), 'addLabel' => __('Add training')])

                <div class="ia-fieldset-title mt-6">{{ __('9. Regular meetings') }}</div>
                <div class="grid gap-4 md:grid-cols-3">
                    <flux:input name="meet_ga" :label="__('General assembly')" :value="$v('meet_ga')" placeholder="Last Sunday of January" />
                    <flux:input name="meet_board" :label="__('Board of directors')" :value="$v('meet_board')" placeholder="Last Sunday of the month" />
                    <flux:input name="meet_sectoral" :label="__('Sectoral')" :value="$v('meet_sectoral')" placeholder="as the need arises" />
                </div>
            </section>

            {{-- ===== IV. Financial aspect ===== --}}
            <section class="ia-card">
                <h3 class="ia-section-title">{{ __('IV. Financial aspect') }}</h3>
                <div class="ia-fieldset-title">{{ __('1. IA loan') }}</div>
                @include('ia-profiles._cis-rows', ['name' => 'loans', 'columns' => $tables['loans'], 'rows' => $rowsOf('loans'), 'addLabel' => __('Add loan')])

                <div class="ia-fieldset-title mt-6">{{ __('2. Collection status') }}</div>
                <div class="grid gap-4 md:grid-cols-3">
                    <flux:input type="date" name="coll_as_of" :label="__('As of')" :value="$d('coll_as_of')" />
                </div>
                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <flux:input type="number" step="0.01" min="0" name="coll_current_c" :label="__('a. Current: collectible (P)')" :value="$dec('coll_current_c', 2)" />
                    <flux:input type="number" step="0.01" min="0" name="coll_current_a" :label="__('a. Current: actual collection (P)')" :value="$dec('coll_current_a', 2)" />
                    <flux:input type="number" step="0.01" min="0" name="coll_principal_c" :label="__('b. Back accounts, principal: collectible (P)')" :value="$dec('coll_principal_c', 2)" />
                    <flux:input type="number" step="0.01" min="0" name="coll_principal_a" :label="__('b. Back accounts, principal: actual (P)')" :value="$dec('coll_principal_a', 2)" />
                    <flux:input type="number" step="0.01" min="0" name="coll_surcharge_c" :label="__('b. Back accounts, surcharge: collectible (P)')" :value="$dec('coll_surcharge_c', 2)" />
                    <flux:input type="number" step="0.01" min="0" name="coll_surcharge_a" :label="__('b. Back accounts, surcharge: actual (P)')" :value="$dec('coll_surcharge_a', 2)" />
                </div>
                <p class="ut-sub mt-2">{{ __('The TOTAL of the back accounts is worked out for you.') }}</p>
            </section>

            {{-- ===== V. Operation and maintenance ===== --}}
            <section class="ia-card">
                <h3 class="ia-section-title">{{ __('V. Operation and maintenance') }}</h3>
                <div class="grid gap-4 md:grid-cols-2">
                    <flux:input name="wet_months" :label="__('1. Cropping season: wet (months)')" :value="$v('wet_months')" placeholder="June to November" />
                    <flux:input name="dry_months" :label="__('1. Cropping season: dry (months)')" :value="$v('dry_months')" placeholder="December to May" />
                    <flux:input name="dist_wet" :label="__('2. Water distribution: wet season')" :value="$v('dist_wet')" placeholder="simultaneous" />
                    <flux:input name="dist_dry" :label="__('2. Water distribution: dry season')" :value="$v('dist_dry')" placeholder="simultaneous" />
                    <flux:input name="maint_daily" :label="__('3. Daily maintenance')" :value="$v('maint_daily')" />
                    <flux:input name="maint_monthly" :label="__('3. Monthly maintenance')" :value="$v('maint_monthly')" />
                    <div class="md:col-span-2"><flux:input name="maint_seasonal" :label="__('3. Seasonal maintenance')" :value="$v('maint_seasonal')" /></div>
                </div>

                <div class="ia-fieldset-title mt-6">{{ __('Cropping calendar') }}</div>
                @include('ia-profiles._cis-rows', ['name' => 'cropping', 'columns' => $tables['cropping'], 'rows' => $rowsOf('cropping'), 'addLabel' => __('Add crop')])

                <div class="mt-6 grid gap-4">
                    @foreach (['policies' => '4. Existing O & M policies (explain briefly)', 'conflicts' => '5. Strategies used in resolving O & M conflicts', 'problems' => '6. O & M problems'] as $key => $label)
                        <div>
                            <label class="{{ $labelClass }}" for="{{ $key }}">{{ __($label) }}</label>
                            <textarea id="{{ $key }}" name="{{ $key }}" rows="4" maxlength="4000" class="{{ $selectClass }}">{{ $v($key) }}</textarea>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- ===== Signatories ===== --}}
            <section class="ia-card">
                <h3 class="ia-section-title">{{ __('Prepared by (printed at the bottom)') }}</h3>
                @include('ia-profiles._cis-rows', ['name' => 'signatories', 'columns' => $tables['signatories'], 'rows' => $rowsOf('signatories'), 'max' => 3, 'addLabel' => __('Add name')])
            </section>

            <div class="flex flex-wrap items-center justify-end gap-2">
                <flux:button variant="ghost" :href="route('ia-profiles.show', $profile).'#cis'" wire:navigate>{{ __('Cancel') }}</flux:button>
                <flux:button type="submit" variant="primary" icon="check">{{ __('Save CIS Profile') }}</flux:button>
            </div>
        </form>
    </div>

    <script>
        (function () {
            const init = () => {
                const form = document.getElementById('cis-form');
                if (! form || form.dataset.ready) return;
                form.dataset.ready = '1';

                form.querySelectorAll('[data-cis-rows]').forEach((box) => {
                    const body = box.querySelector('[data-cis-body]');
                    const tpl = box.querySelector('[data-cis-template]');
                    const max = Number(box.dataset.max || 30);
                    const addBtn = box.querySelector('[data-cis-add]');
                    let next = body.children.length;

                    const refresh = () => { addBtn.hidden = body.children.length >= max; };
                    refresh();

                    addBtn.addEventListener('click', () => {
                        if (body.children.length >= max) return;
                        const html = tpl.innerHTML.replaceAll('__i__', String(next++));
                        body.insertAdjacentHTML('beforeend', html);
                        body.lastElementChild.querySelector('input')?.focus();
                        refresh();
                    });

                    body.addEventListener('click', (e) => {
                        const del = e.target.closest('[data-cis-del]');
                        if (! del) return;
                        del.closest('tr').remove();
                        refresh();
                    });
                });

                // "Use LIPA ..." buttons copy the planted-area total into the field.
                form.querySelectorAll('[data-fill]').forEach((btn) => btn.addEventListener('click', () => {
                    const input = document.getElementById(btn.dataset.fill);
                    if (input) { input.value = btn.dataset.value; input.focus(); }
                }));
            };

            document.addEventListener('DOMContentLoaded', init);
            document.addEventListener('livewire:navigated', init);
            if (document.readyState !== 'loading') init();
        })();
    </script>
</x-layouts::app>
