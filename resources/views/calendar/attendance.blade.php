<x-layouts::app :title="__('Attendance')">
    <div id="ia-page" data-csrf="{{ csrf_token() }}" class="flex w-full flex-1 flex-col gap-6">

        <div class="att-head">
            <div class="min-w-0">
                <a href="{{ route('calendar.index') }}" class="att-back" wire:navigate>&larr; {{ __('Back to calendar') }}</a>
                <flux:heading size="xl" class="mt-1">{{ $event->title }}</flux:heading>
                <flux:subheading>
                    {{ $typeLabel }} · {{ $when }}
                    @if ($event->venue) · {{ $event->venue }} @endif
                </flux:subheading>
            </div>

            <div class="att-actions">
                <a class="ut-btn" href="{{ route('calendar.attendance.docx', $event) }}">{{ __('Print sheet (Word)') }}</a>
                <a class="ut-btn" href="{{ route('calendar.attendance.export', $event) }}">{{ __('Export Excel') }}</a>
                @if ($canManage)
                    <button type="button" class="ut-btn" id="att-officers-btn">{{ __('Add officers of target IAs') }}</button>
                    <button type="button" class="ut-btn" id="att-markall-btn">{{ __('Mark all present') }}</button>
                    <button type="button" class="ut-btn att-primary" id="att-add-btn">{{ __('Add person') }}</button>
                @endif
            </div>
        </div>

        <div class="att-tiles" id="att-tiles" aria-live="polite"></div>

        <section class="ia-card">
            <div class="att-filters">
                <input id="att-search" class="ia-input" type="search" placeholder="{{ __('Search name, IA or position…') }}" aria-label="{{ __('Search attendees') }}">
                <select id="att-status-filter" class="ia-input" aria-label="{{ __('Status') }}">
                    <option value="">{{ __('Any status') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status['key'] }}">{{ $status['label'] }}</option>
                    @endforeach
                </select>
            </div>

            <div class="att-table-wrap">
                <table class="att-table">
                    <thead>
                        <tr>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('IA / Organization') }}</th>
                            <th>{{ __('Sex') }}</th>
                            <th>{{ __('Contact') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Remarks') }}</th>
                            <th class="att-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody id="att-body">
                        <tr><td colspan="7" class="att-empty">{{ __('Loading…') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <script type="application/json" id="attendance-config">{!! json_encode([
        'dataUrl' => $dataUrl,
        'storeUrl' => $storeUrl,
        'officersUrl' => $officersUrl,
        'markAllUrl' => $markAllUrl,
        'canManage' => $canManage,
        'statuses' => $statuses,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

    @if ($canManage)
        <div id="att-modal" class="ia-modal" hidden>
            <form id="att-form" class="ia-modal-panel is-narrow" novalidate autocomplete="off">
                <div class="ia-modal-head">
                    <h3 id="att-modal-title">{{ __('Add person') }}</h3>
                    <button type="button" class="ia-modal-x" data-modal-close aria-label="{{ __('Close') }}">&times;</button>
                </div>

                <div class="ia-modal-body">
                    <div>
                        <label class="ia-label" for="att-ia">{{ __('Irrigators\' Association') }}</label>
                        <select class="ia-input" id="att-ia" name="ia_profile_id"></select>
                    </div>

                    <div id="att-officer-wrap">
                        <label class="ia-label" for="att-officer">{{ __('Officer of this IA') }}</label>
                        <select class="ia-input" id="att-officer" name="ia_officer_id"></select>
                        <div class="cal-hint">{{ __('Pick an officer to fill the details, or choose "Someone else" and type the name.') }}</div>
                    </div>

                    <div>
                        <label class="ia-label" for="att-name">{{ __('Name *') }}</label>
                        <input class="ia-input" id="att-name" name="name" maxlength="160">
                    </div>

                    <div class="ia-grid">
                        <div class="span-2">
                            <label class="ia-label" for="att-position">{{ __('Position') }}</label>
                            <input class="ia-input" id="att-position" name="position" maxlength="100" placeholder="{{ __('e.g. President, Farmer-member') }}">
                        </div>
                        <div>
                            <label class="ia-label" for="att-sex">{{ __('Sex') }}</label>
                            <select class="ia-input" id="att-sex" name="sex">
                                <option value="">{{ __('Not set') }}</option>
                                <option value="M">{{ __('Male') }}</option>
                                <option value="F">{{ __('Female') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="ia-label" for="att-status">{{ __('Status') }}</label>
                            <select class="ia-input" id="att-status" name="status">
                                @foreach ($statuses as $status)
                                    <option value="{{ $status['key'] }}">{{ $status['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="span-2">
                            <label class="ia-label" for="att-contact">{{ __('Contact number') }}</label>
                            <input class="ia-input" id="att-contact" name="contact_number" inputmode="tel" maxlength="100" placeholder="{{ __('Contact no. or email (optional)') }}">
                        </div>
                        <div class="span-2 att-checks">
                            <label><input type="checkbox" name="is_senior" value="1"> {{ __('Senior citizen') }}</label>
                            <label><input type="checkbox" name="is_pwd" value="1"> {{ __('PWD') }}</label>
                            <label><input type="checkbox" name="is_ip" value="1" id="att-ip"> {{ __('Indigenous people') }}</label>
                        </div>
                        <div class="span-2" id="att-tribe-wrap" hidden>
                            <label class="ia-label" for="att-tribe">{{ __('Name of tribe') }}</label>
                            <input class="ia-input" id="att-tribe" name="ip_tribe" maxlength="100">
                        </div>
                    </div>

                    <div id="att-org-wrap">
                        <label class="ia-label" for="att-org">{{ __('Organization (when not from an IA)') }}</label>
                        <input class="ia-input" id="att-org" name="organization" maxlength="160" placeholder="{{ __('e.g. DA, LGU, NIA staff') }}">
                    </div>

                    <div>
                        <label class="ia-label" for="att-remarks">{{ __('Remarks') }}</label>
                        <input class="ia-input" id="att-remarks" name="remarks" maxlength="255">
                    </div>
                </div>

                <div class="ia-modal-foot">
                    <button type="button" class="ut-btn" data-modal-close>{{ __('Cancel') }}</button>
                    <button type="submit" class="ut-btn att-primary" id="att-save">{{ __('Save') }}</button>
                </div>
            </form>
        </div>
    @endif
</x-layouts::app>
