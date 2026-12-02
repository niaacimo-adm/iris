{{-- The "CIS profile" tab of the IA profile page. Needs: $profile, $canEdit. --}}
@php
    $cis = \App\Models\IaCisProfile::query()->where('ia_profile_id', $profile->id)->with('updater')->first();
    $prog = \App\Support\CisProfileData::progress($cis);
    $canExport = auth()->user()->hasPermission('ia.export');
    $profile->loadMissing('province:id,name');
    $o = \App\Support\CisProfileData::compose($profile, $cis);
    $typeLabel = ['gravity' => __('Gravity'), 'gravity_pump' => __('Gravity with pump'), 'pump' => __('Pump')][$o['irrigation_type'] ?? ''] ?? null;
    // Small read-only table: $cols = [key => heading], $align = [key => 'right'|'center']
    $dash = fn ($v) => filled($v) ? $v : '—';
@endphp

<section class="ia-card cis-head">
    <div class="cis-head-top">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h3 class="ia-section-title" style="margin:0">{{ __("Communal Irrigation System's Profile") }}</h3>
                <span class="cis-status {{ $prog['complete'] === 5 ? 'is-done' : ($cis ? 'is-partial' : 'is-none') }}">
                    {{ $prog['complete'] === 5 ? __('Complete') : (! $cis ? __('Not started') : __(':n of 5 sections complete', ['n' => $prog['complete']])) }}
                </span>
            </div>
            <p class="ut-sub mt-1">{{ __('Standard 3-page form. IA name, address, SEC details, members and service area come from this profile.') }}</p>
        </div>

        <div class="cis-head-actions">
            @if ($canExport)
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('ia-profiles.cis-profile.docx', $profile)">{{ __('Word') }}</flux:button>
                <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('ia-profiles.cis-profile.pdf', $profile)" target="_blank">{{ __('PDF') }}</flux:button>
            @endif
            @if ($canEdit)
                <flux:button size="sm" variant="primary" icon="pencil-square" :href="route('ia-profiles.cis-profile.edit', $profile)" wire:navigate>
                    {{ $cis ? __('Edit') : __('Fill in') }}
                </flux:button>
            @endif
        </div>
    </div>

    <div class="cis-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $prog['percent'] }}" aria-label="{{ __('How much of the form is filled') }}">
        <span style="width: {{ $prog['percent'] }}%"></span>
    </div>
    <div class="cis-progress-meta">
        <span>{{ $prog['percent'] }}% {{ __('filled') }}</span>
        <span>
            @if ($cis)
                {{ __('Last saved :when by :who', ['when' => $cis->updated_at?->format('M d, Y h:i A'), 'who' => $cis->updater?->name ?? __('unknown')]) }}
            @else
                {{ __('Nothing saved yet. The downloads still print what this profile already has.') }}
            @endif
        </span>
    </div>

    <div class="cis-chips">
        @foreach ($prog['sections'] as $label => $st)
            <button type="button" class="cis-chip {{ $st['filled'] === $st['total'] ? '' : ($st['filled'] === 0 ? 'is-empty' : 'is-partial') }}"
                    data-cis-jump="cis-sec-{{ $loop->index }}" title="{{ __('Go to this section') }}">
                <span>{{ $st['filled'] === $st['total'] ? '✓' : '○' }} {{ __($label) }}</span>
                <span class="cis-chip-count">{{ $st['filled'] }}/{{ $st['total'] }}</span>
            </button>
        @endforeach
    </div>
</section>

{{-- ===== Overview: the whole form at a glance, read-only ===== --}}
@php
    $tables = [
        'works' => [__('Works'), ['label' => 'Works', 'fund' => 'Fund source', 'amount' => 'Amount of POW (P)', 'schedule' => 'Implementation schedule'], ['amount' => 'right']],
        'canals' => [__('Canals and structures'), ['name' => 'Canal', 'length' => 'Length (kms)', 'structures' => 'Structures', 'mto' => 'MTO', 'mfd' => 'MFD', 'area' => 'Area served (has.)'], ['length' => 'right', 'structures' => 'right', 'mto' => 'right', 'mfd' => 'right', 'area' => 'right']],
        'moa' => [__('MOA signed'), ['date' => 'Date', 'amount' => 'Amount of POW', 'fund' => 'Fund source'], ['amount' => 'right']],
        'turnover' => [__('Turn-over'), ['label' => 'Works', 'date' => 'Date', 'cost' => 'Chargeable cost (P)', 'equity' => 'Equity (P)', 'years' => 'Years to pay'], ['cost' => 'right', 'equity' => 'right']],
        'trainings' => [__('Training conducted'), ['title' => 'Title', 'participants' => 'Participants', 'dates' => 'Inclusive date'], []],
        'loans' => [__('IA loan'), ['label' => 'Works', 'cost' => 'Chargeable cost (P)', 'equity' => 'Equity (P)', 'annual' => 'Annual amortization', 'years' => 'Years to pay / inclusive'], ['cost' => 'right', 'equity' => 'right', 'annual' => 'right']],
        'cropping' => [__('Cropping calendar'), ['label' => 'Season', 'crop' => 'Crop', 'area' => 'Ave. area (has.)', 'production' => 'Ave. production / ha.'], ['area' => 'right', 'production' => 'right']],
    ];
    $groups = [
        __('I. General information') => [
            'fields' => [
                __('Name of system') => $o['system_name'], __('Municipality / ies') => $o['municipalities'], __('Barangays covered') => $o['barangays'],
                __('Water source') => $o['water_source'], __('Water permit no. / date') => $o['permit'], __('Watershed area (sq. kms.)') => $o['watershed'],
                __('Service area (has.)') => $o['service_area'], __('Irrigated area, wet (has.)') => $o['irrigated_wet'], __('Irrigated area, dry (has.)') => $o['irrigated_dry'],
            ],
            'tables' => [],
        ],
        __('II. Physical aspect') => [
            'fields' => [
                __('Type of irrigation') => $typeLabel, __('Diversion works (units)') => $o['diversion_units'], __('Type of diversion') => $o['diversion_type'],
                __('Pump (units)') => $o['pump_units'], __('Pump type') => $o['pump_type'], __('Drainage facilities (kms.)') => $o['drainage'], __('Access road (kms.)') => $o['access'],
            ],
            'tables' => ['works', 'canals'],
        ],
        __('III. Institutional aspect') => [
            'fields' => [
                __('Name of IA') => $o['ia_name'], __('Address') => $o['ia_address'], __('Date organized') => $o['date_organized'],
                __('Membership: potential') => $o['potential'], __('Membership: firmed-up') => $o['firmed_up'], __('SEC / CDA registration') => $o['sec'],
                __('Number of BODs') => $o['bods'], __('General assembly') => $o['meet_ga'], __('Board of directors') => $o['meet_board'], __('Sectoral') => $o['meet_sectoral'],
            ],
            'tables' => ['moa', 'turnover', 'trainings'],
        ],
        __('IV. Financial aspect') => [
            'fields' => [
                __('Collection as of') => $o['coll_as_of'],
                __('Current: collectible / actual (P)') => trim($o['coll_current_c'].($o['coll_current_a'] !== '' ? ' / '.$o['coll_current_a'] : '')),
                __('Principal: collectible / actual (P)') => trim($o['coll_principal_c'].($o['coll_principal_a'] !== '' ? ' / '.$o['coll_principal_a'] : '')),
                __('Surcharge: collectible / actual (P)') => trim($o['coll_surcharge_c'].($o['coll_surcharge_a'] !== '' ? ' / '.$o['coll_surcharge_a'] : '')),
                __('Back accounts total: collectible / actual (P)') => trim($o['coll_total_c'].($o['coll_total_a'] !== '' ? ' / '.$o['coll_total_a'] : '')),
            ],
            'tables' => ['loans'],
        ],
        __('V. Operation and maintenance') => [
            'fields' => [
                __('Cropping season: wet') => $o['wet_months'], __('Cropping season: dry') => $o['dry_months'],
                __('Water distribution: wet') => $o['dist_wet'], __('Water distribution: dry') => $o['dist_dry'],
                __('Daily maintenance') => $o['maint_daily'], __('Monthly maintenance') => $o['maint_monthly'], __('Seasonal maintenance') => $o['maint_seasonal'],
            ],
            'tables' => ['cropping'],
            'texts' => [__('Existing O & M policies') => $o['policies'], __('Strategies for O & M conflicts') => $o['conflicts'], __('O & M problems') => $o['problems']],
        ],
    ];
@endphp

@foreach ($groups as $title => $g)
    @php
        $filledFields = collect($g['fields'])->filter(fn ($v) => filled($v))->count();
        $filledTables = collect($g['tables'])->filter(fn ($t) => ! empty($o[$t]))->count();
        $filledTexts = collect($g['texts'] ?? [])->filter(fn ($v) => filled($v))->count();
        $missing = count($g['fields']) + count($g['tables']) + count($g['texts'] ?? []) - $filledFields - $filledTables - $filledTexts;
    @endphp
    <details class="ia-card cis-view" id="cis-sec-{{ $loop->index }}" open>
        <summary class="cis-view-head">
            <span class="ia-section-title" style="margin:0">{{ $title }}</span>
            <span class="ut-sub">{{ $missing > 0 ? trans_choice(':n item not filled|:n items not filled', $missing, ['n' => $missing]) : __('Complete') }}</span>
        </summary>

        <dl class="ia-dl mt-4">
            @foreach ($g['fields'] as $label => $value)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd class="{{ filled($value) ? '' : 'cis-empty' }}">{{ $dash($value) }}</dd>
                </div>
            @endforeach
        </dl>

        @foreach ($g['tables'] as $key)
            @php [$tTitle, $cols, $align] = $tables[$key]; @endphp
            <div class="mt-5">
                <div class="ia-fieldset-title">{{ $tTitle }}</div>
                @if (empty($o[$key]))
                    <p class="cis-empty text-sm">{{ __('Not filled') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="cis-view-table">
                            <thead><tr>@foreach ($cols as $c => $h)<th class="{{ $align[$c] ?? '' }}">{{ __($h) }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($o[$key] as $row)
                                    <tr>@foreach ($cols as $c => $h)<td class="{{ $align[$c] ?? '' }}">{{ $dash($row[$c] ?? '') }}</td>@endforeach</tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endforeach

        @foreach ($g['texts'] ?? [] as $label => $text)
            <div class="mt-5">
                <div class="ia-fieldset-title">{{ $label }}</div>
                @if (filled($text))
                    <p class="whitespace-pre-line text-sm text-zinc-800 dark:text-zinc-200">{{ $text }}</p>
                @else
                    <p class="cis-empty text-sm">{{ __('Not filled') }}</p>
                @endif
            </div>
        @endforeach
    </details>
@endforeach

@if (filled(collect($o['signatories'])->flatten()->filter()->all()))
    <section class="ia-card">
        <div class="ia-fieldset-title">{{ __('Prepared by') }}</div>
        <p class="text-sm">{{ collect($o['signatories'])->map(fn ($s) => trim(($s['name'] ?? '').(filled($s['position'] ?? '') ? ' ('.$s['position'].')' : '')))->filter()->implode(' · ') }}</p>
    </section>
@endif


<script>
    (function () {
        // Chips jump to their section below and open it. (Not links: the page address already holds the tab name.)
        if (window.__cisJump) return;
        window.__cisJump = true;

        document.addEventListener('click', (e) => {
            const chip = e.target.closest('[data-cis-jump]');
            if (! chip) return;

            const target = document.getElementById(chip.dataset.cisJump);
            if (! target) return;

            target.open = true;
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    })();
</script>
