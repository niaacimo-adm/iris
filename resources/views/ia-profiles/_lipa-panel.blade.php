{{-- LIPA records of one IA: toolbar, totals, filters, table and the add / edit modal.
     Used by the LIPA tab on the profile page and by the stand-alone LIPA page.
     Needs: $profile, $canEdit. Everything else is worked out here when the caller did not pass it. --}}
@php
    $lipaLines = $profile->lipaEntries();
    $years = $years ?? (clone $lipaLines)->distinct()->orderByDesc('crop_year')->pluck('crop_year');
    $sectors = $sectors ?? (clone $lipaLines)->distinct()->pluck('sector')->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    $seasons = $seasons ?? \App\Models\IaLipaEntry::SEASONS;
    $selectedYear = $selectedYear ?? (request()->integer('year') ?: null);
    $selectedSeason = $selectedSeason ?? (array_key_exists((string) request()->query('season'), $seasons) ? request()->query('season') : null);
    $periods = \App\Models\IaLipaPeriod::summary($profile);
    $canReopen = \App\Support\IaAccess::canApproveDeletion(auth()->user());
    $nextYear = min((int) now()->year + 1, (int) ($periods->max('year') ?? now()->year) + 1);
@endphp

<div class="flex flex-wrap items-center justify-between gap-3">
    <p class="ut-sub">{{ __('List of Irrigated and Planted Area, per crop year and season.') }}</p>
    <div class="flex flex-wrap items-center gap-2">
        @if (auth()->user()->hasPermission('ia.export') && ! $profile->trashed())
            <flux:button variant="ghost" icon="arrow-down-tray" type="button" data-report-export
                         data-url="{{ route('reports.lipa') }}" data-profile="{{ $profile->id }}">{{ __('Export to Excel') }}</flux:button>
        @endif
        @if ($canEdit && $periods->isNotEmpty())
            <flux:button variant="ghost" icon="document-duplicate" type="button" id="lipa-carry-open">{{ __('Carry over to new year') }}</flux:button>
        @endif
        @if ($canEdit)
            <flux:button variant="primary" icon="plus" type="button" id="lipa-add">{{ __('Add LIPA record') }}</flux:button>
        @endif
    </div>
</div>

{{-- ===== Periods: one chip per crop year + season. Archived periods are read-only but never deleted. ===== --}}
@if ($periods->isNotEmpty())
    <div class="ia-periods" id="lipa-periods"
         data-archive-url="{{ route('ia-profiles.lipa.archive', $profile) }}"
         data-reopen-url="{{ route('ia-profiles.lipa.reopen', $profile) }}"
         data-carry-url="{{ route('ia-profiles.lipa.carry-over', $profile) }}">
        @foreach ($periods as $p)
            <div class="ia-period {{ $p->closed ? 'is-closed' : '' }}">
                <button type="button" class="ia-period-main" data-period-filter data-year="{{ $p->year }}" data-season="{{ $p->season }}"
                        title="{{ __('Show only this period') }}">
                    <strong>{{ $p->label }}</strong>
                    <span class="ut-sub">{{ number_format($p->records) }} {{ __('records') }}</span>
                    @if ($p->closed)<span class="ia-period-badge">{{ __('Archived') }}</span>@endif
                </button>
                @if ($canEdit && ! $p->closed)
                    <button type="button" class="ia-period-act" data-period-archive data-year="{{ $p->year }}" data-season="{{ $p->season }}" data-label="{{ $p->label }}">{{ __('Archive') }}</button>
                @elseif ($canEdit && $p->closed && $canReopen)
                    <button type="button" class="ia-period-act" data-period-reopen data-year="{{ $p->year }}" data-season="{{ $p->season }}" data-label="{{ $p->label }}">{{ __('Reopen') }}</button>
                @endif
            </div>
        @endforeach
    </div>
@endif

    {{-- Totals of the rows currently shown in the table --}}
    <div class="ia-stats">
        <div class="ia-stat"><div class="ia-stat-label">{{ __('Records shown') }}</div><div class="ia-stat-value" id="stat-count">—</div></div>
        <div class="ia-stat"><div class="ia-stat-label">{{ __('Service area (ha)') }}</div><div class="ia-stat-value" id="stat-service">—</div></div>
        <div class="ia-stat"><div class="ia-stat-label">{{ __('Irrigated planted area (ha)') }}</div><div class="ia-stat-value" id="stat-planted">—</div></div>
    </div>

    <div class="ut-card">
        <div class="mb-4 flex flex-wrap items-center gap-3">
            <select id="lipa-filter-year" class="ia-filter">
                <option value="">{{ __('All crop years') }}</option>
                @foreach ($years as $year)
                    <option value="{{ $year }}" @selected($selectedYear === (int) $year)>{{ $year }}</option>
                @endforeach
            </select>
            <select id="lipa-filter-season" class="ia-filter">
                <option value="">{{ __('Wet and dry') }}</option>
                @foreach ($seasons as $value => $label)
                    <option value="{{ $value }}" @selected($selectedSeason === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select id="lipa-filter-sector" class="ia-filter">
                <option value="">{{ __('All sectors') }}</option>
                @foreach ($sectors as $sector)
                    <option value="{{ $sector }}">{{ $sector }}</option>
                @endforeach
            </select>
        </div>

        <div class="overflow-x-auto">
            <table id="lipa-table" class="display" style="width: 100%"
                   data-url="{{ route('ia-profiles.lipa.data', $profile) }}"
                   data-store-url="{{ route('ia-profiles.lipa.store', $profile) }}"
                   data-can-edit="{{ $canEdit ? 1 : 0 }}">
                <thead>
                    <tr>
                        <th>{{-- sector number, used for sorting --}}</th>
                        <th>{{ __('Period') }}</th>
                        <th>{{ __('Sector') }}</th>
                        <th>{{ __('No.') }}</th>
                        <th>{{ __('Lot no.') }}</th>
                        <th>{{ __('Landowner') }}</th>
                        <th>{{ __('Service area (ha)') }}</th>
                        <th>{{ __('Planted area (ha)') }}</th>
                        <th>{{ __('Variety') }}</th>
                        <th>{{ __('Date sown') }}</th>
                        <th>{{ __('Date planted') }}</th>
                        <th>{{ __('Exp. harvest') }}</th>
                        <th>{{ __('RSBSA no.') }}</th>
                        <th>{{ __('Remarks') }}</th>
                        <th style="text-align: end">{{ __('Actions') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>

    {{-- ===== Add / edit modal ===== --}}
    @if ($canEdit)
        <div id="lipa-modal" class="ia-modal" hidden>
            <form id="lipa-form" class="ia-modal-panel" novalidate autocomplete="off">
                <div class="ia-modal-head">
                    <h3 id="lipa-modal-title">{{ __('Add LIPA record') }}</h3>
                    <button type="button" class="ia-modal-x" data-modal-close aria-label="{{ __('Close') }}">&times;</button>
                </div>

                <div class="ia-modal-body">
                    <div>
                        <div class="ia-fieldset-title">{{ __('Period and location') }}</div>
                        <div class="ia-grid">
                            <div>
                                <label class="ia-label" for="lipa-crop_year">{{ __('Crop year *') }}</label>
                                <input class="ia-input" id="lipa-crop_year" name="crop_year" type="number" min="2000" max="{{ now()->year + 1 }}" value="{{ now()->year }}">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-season">{{ __('Season *') }}</label>
                                <select class="ia-input" id="lipa-season" name="season">
                                    <option value="">{{ __('Select') }}</option>
                                    @foreach ($seasons as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-sector">{{ __('Sector *') }}</label>
                                <input class="ia-input" id="lipa-sector" name="sector" list="lipa-sector-list" maxlength="50" placeholder="Sector 1">
                                <datalist id="lipa-sector-list">
                                    @foreach ($sectors as $sector)<option value="{{ $sector }}"></option>@endforeach
                                </datalist>
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-no">{{ __('No.') }}</label>
                                <input class="ia-input" id="lipa-no" name="no" type="number" min="1">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-lot_no">{{ __('Lot no.') }}</label>
                                <input class="ia-input" id="lipa-lot_no" name="lot_no" maxlength="30">
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="ia-fieldset-title">{{ __('Landowner') }}</div>
                        <div class="ia-grid">
                            <div>
                                <label class="ia-label" for="lipa-landowner_first_name">{{ __('First name *') }}</label>
                                <input class="ia-input" id="lipa-landowner_first_name" name="landowner_first_name" maxlength="100">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-landowner_mi">{{ __('M.I.') }}</label>
                                <input class="ia-input" id="lipa-landowner_mi" name="landowner_mi" maxlength="10">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-landowner_last_name">{{ __('Last name *') }}</label>
                                <input class="ia-input" id="lipa-landowner_last_name" name="landowner_last_name" maxlength="100">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-rsbsa_reg_no">{{ __('RSBSA reg. no.') }}</label>
                                <input class="ia-input" id="lipa-rsbsa_reg_no" name="rsbsa_reg_no" maxlength="50" placeholder="05-05-14-032-000056">
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="ia-fieldset-title">{{ __('Area and variety') }}</div>
                        <div class="ia-grid">
                            <div>
                                <label class="ia-label" for="lipa-service_area_ha">{{ __('Service area (ha) *') }}</label>
                                <input class="ia-input" id="lipa-service_area_ha" name="service_area_ha" type="number" step="0.0001" min="0" inputmode="decimal">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-irrigated_planted_area_ha">{{ __('Irrigated planted area (ha) *') }}</label>
                                <input class="ia-input" id="lipa-irrigated_planted_area_ha" name="irrigated_planted_area_ha" type="number" step="0.0001" min="0" inputmode="decimal">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-variety_inbred">{{ __('Inbred variety') }}</label>
                                <input class="ia-input" id="lipa-variety_inbred" name="variety_inbred" maxlength="30">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-variety_hybrid">{{ __('Hybrid variety') }}</label>
                                <input class="ia-input" id="lipa-variety_hybrid" name="variety_hybrid" maxlength="30">
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="ia-fieldset-title">{{ __('Schedule') }}</div>
                        <div class="ia-grid">
                            <div>
                                <label class="ia-label" for="lipa-date_sown">{{ __('Date sown') }}</label>
                                <input class="ia-input" id="lipa-date_sown" name="date_sown" type="date">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-date_planted">{{ __('Date planted') }}</label>
                                <input class="ia-input" id="lipa-date_planted" name="date_planted" type="date">
                            </div>
                            <div>
                                <label class="ia-label" for="lipa-expected_harvest_date">{{ __('Expected harvest date') }}</label>
                                <input class="ia-input" id="lipa-expected_harvest_date" name="expected_harvest_date" type="date">
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="ia-fieldset-title">{{ __('Other') }}</div>
                        <div class="ia-grid">
                            <div class="span-2">
                                <label class="ia-label" for="lipa-crop_insurance">{{ __('Crop insurance') }}</label>
                                <input class="ia-input" id="lipa-crop_insurance" name="crop_insurance" maxlength="150">
                            </div>
                            <div class="span-2">
                                <label class="ia-label" for="lipa-remarks">{{ __('Remarks') }}</label>
                                <input class="ia-input" id="lipa-remarks" name="remarks" maxlength="255">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="ia-modal-foot">
                    <button type="button" class="ut-btn" data-modal-close>{{ __('Cancel') }}</button>
                    <button type="submit" class="ut-btn" id="lipa-save" style="background:#16a34a;color:#fff;border-color:#16a34a">{{ __('Save record') }}</button>
                </div>
            </form>
        </div>

        {{-- ===== Carry over to a new crop year ===== --}}
        <div id="lipa-carry-modal" class="ia-modal" hidden>
            <form id="lipa-carry-form" class="ia-modal-panel is-narrow" novalidate autocomplete="off">
                <div class="ia-modal-head">
                    <h3>{{ __('Carry over to a new crop year') }}</h3>
                    <button type="button" class="ia-modal-x" data-modal-close aria-label="{{ __('Close') }}">&times;</button>
                </div>
                <div class="ia-modal-body">
                    <p class="ut-sub">{{ __('Copies the lots, landowners, RSBSA numbers and service areas, so you only update what changed. The old period is kept; nothing is deleted or overwritten.') }}</p>
                    <div>
                        <label class="ia-label" for="carry-from">{{ __('Copy from') }}</label>
                        <select class="ia-input" id="carry-from" name="from">
                            @foreach ($periods as $p)
                                <option value="{{ $p->year }}|{{ $p->season }}">{{ $p->label }} ({{ number_format($p->records) }} {{ __('records') }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ia-grid">
                        <div>
                            <label class="ia-label" for="carry-to-year">{{ __('New crop year') }}</label>
                            <input class="ia-input" id="carry-to-year" name="to_year" type="number" min="2000" max="{{ now()->year + 1 }}" value="{{ $nextYear }}">
                        </div>
                        <div>
                            <label class="ia-label" for="carry-to-season">{{ __('Season') }}</label>
                            <select class="ia-input" id="carry-to-season" name="to_season">
                                @foreach ($seasons as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <label class="flex items-start gap-2 text-sm text-zinc-800 dark:text-zinc-200">
                        <input type="checkbox" name="copy_details" value="1" class="mt-1 rounded border-zinc-300">
                        <span>{{ __('Also copy planted area, varieties, dates and remarks (as a starting point to correct). Leave unticked to start those empty.') }}</span>
                    </label>
                    <label class="flex items-start gap-2 text-sm text-zinc-800 dark:text-zinc-200">
                        <input type="checkbox" name="archive_source" value="1" class="mt-1 rounded border-zinc-300" checked>
                        <span>{{ __('Archive the old period after copying (read-only, still kept and in reports).') }}</span>
                    </label>
                </div>
                <div class="ia-modal-foot">
                    <button type="button" class="ut-btn" data-modal-close>{{ __('Cancel') }}</button>
                    <button type="submit" class="ut-btn" id="lipa-carry-save" style="background:#16a34a;color:#fff;border-color:#16a34a">{{ __('Carry over') }}</button>
                </div>
            </form>
        </div>
    @endif
