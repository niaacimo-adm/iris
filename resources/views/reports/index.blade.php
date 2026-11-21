@php
    $selectClass = 'w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs dark:border-white/10 dark:bg-zinc-900 dark:text-white';
    $labelClass = 'mb-1 block text-sm font-medium text-zinc-800 dark:text-white';
@endphp

<x-layouts::app :title="__('Reports')">
    <div id="ia-page"
         data-status="{{ session('status') }}"
         data-error="{{ session('error') }}"
         data-errors="{{ json_encode($errors->all()) }}"
         class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6">

        <div>
            <flux:heading size="xl">{{ __('Reports') }}</flux:heading>
            <flux:subheading>{{ __('Excel reports on the official templates. Each download is recorded in the activity history.') }}</flux:subheading>
        </div>

        {{-- ===== IA Profile report ===== --}}
        <section class="ia-card">
            <h3 class="ia-section-title">{{ __('IA Profile report') }}</h3>
            <p class="mb-4 text-sm text-zinc-500">
                {{ __('One sheet per province (CIS IAs, grouped by congressional district with sub-totals and a grand total) and one sheet per NIS.') }}
            </p>

            <form method="GET" data-report-form="{{ __('IA Profile report') }}" action="{{ route('reports.ia-profiles') }}" class="grid gap-4 md:grid-cols-3">
                @if ($regionWide)
                    <div>
                        <label for="r-office" class="{{ $labelClass }}">{{ __('Office (IMO)') }}</label>
                        <select id="r-office" name="office_id" class="{{ $selectClass }}">
                            <option value="">{{ __('All IMOs') }}</option>
                            @foreach ($offices as $office)
                                <option value="{{ $office->id }}" @selected((int) old('office_id') === (int) $office->id)>{{ $office->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <flux:input :label="__('Office (IMO)')" :value="$offices->first()?->name" disabled />
                @endif

                <div>
                    <label for="r-status" class="{{ $labelClass }}">{{ __('Status') }}</label>
                    <select id="r-status" name="status" class="{{ $selectClass }}">
                        <option value="">{{ __('Operational and non-operational') }}</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected(old('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <flux:input type="date" name="as_of" :label="__('As of')" :value="old('as_of', now()->format('Y-m-d'))" />

                <div class="md:col-span-3">
                    <flux:button type="submit" variant="primary" icon="arrow-down-tray">{{ __('Download IA Profile report') }}</flux:button>
                </div>
            </form>
        </section>

        {{-- ===== LIPA report ===== --}}
        @if ($canLipa)
            <section class="ia-card">
                <h3 class="ia-section-title">{{ __('LIPA report') }}</h3>
                <p class="mb-4 text-sm text-zinc-500">
                    {{ __('For one IA, one crop year and season: one sheet per sector with the lots, areas, dates and a subtotal.') }}
                </p>

                <form method="GET" data-report-form="{{ __('LIPA report') }}" action="{{ route('reports.lipa') }}" class="grid gap-4 md:grid-cols-4">
                    <div class="md:col-span-4">
                        <label for="r-ia" class="{{ $labelClass }}">{{ __('Irrigators\' Association *') }}</label>
                        <select id="r-ia" name="ia_profile_id" class="{{ $selectClass }}">
                            <option value="">{{ __('Select an IA that has LIPA records') }}</option>
                            @foreach ($lipaProfiles as $ia)
                                <option value="{{ $ia->id }}" @selected((int) old('ia_profile_id') === (int) $ia->id)>
                                    {{ $ia->ia_name }}@if ($ia->province) ({{ $ia->province->name }}) @endif
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="r-year" class="{{ $labelClass }}">{{ __('Crop year *') }}</label>
                        <select id="r-year" name="year" class="{{ $selectClass }}">
                            @foreach ($years as $year)
                                <option value="{{ $year }}" @selected((int) old('year', $years->first()) === (int) $year)>{{ $year }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="r-season" class="{{ $labelClass }}">{{ __('Season *') }}</label>
                        <select id="r-season" name="season" class="{{ $selectClass }}">
                            @foreach ($seasons as $value => $label)
                                <option value="{{ $value }}" @selected(old('season', 'wet') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-2">
                        <flux:input name="sector" :label="__('Only this sector (optional)')" :value="old('sector')" placeholder="Sector 1" />
                    </div>

                    <div class="md:col-span-4">
                        <flux:button type="submit" variant="primary" icon="arrow-down-tray">{{ __('Download LIPA report') }}</flux:button>
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layouts::app>