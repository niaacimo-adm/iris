<x-layouts::app :title="__('Calendar')">
    <div id="ia-page" data-csrf="{{ csrf_token() }}" class="flex w-full flex-1 flex-col gap-6">

        {{-- Title, view switch, add button --}}
        <div class="cal-top">
            <flux:heading size="xl">{{ __('Calendar') }}</flux:heading>

            <div class="cal-seg" role="group" aria-label="{{ __('Calendar view') }}">
                <button type="button" data-cal-view="timeGridDay">{{ __('Day') }}</button>
                <button type="button" data-cal-view="timeGridWeek">{{ __('Week') }}</button>
                <button type="button" data-cal-view="dayGridMonth" class="is-active">{{ __('Month') }}</button>
                <button type="button" data-cal-view="listMonth">{{ __('List') }}</button>
            </div>

            @if ($canManage)
                <button id="cal-new-btn" type="button" class="cal-add">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    {{ __('Add event') }}
                </button>
            @else
                <span></span>
            @endif
        </div>

        <section class="cal-shell">
            {{-- Left: filters + mini calendar --}}
            <aside class="cal-side">
                <div class="cal-side-title">{{ __('Filters') }}</div>

                <div class="cal-filter-list" role="group" aria-label="{{ __('Event types') }}">
                    @foreach ($types as $type)
                        <label class="cal-check-row" style="--c: {{ $type['color'] }}">
                            <input type="checkbox" value="{{ $type['key'] }}" checked data-cal-type>
                            <span>{{ $type['label'] }}</span>
                        </label>
                    @endforeach
                </div>

                <select id="cal-status" class="ia-input cal-side-input" aria-label="{{ __('Status') }}">
                    <option value="">{{ __('Any status') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status['key'] }}">{{ $status['label'] }}</option>
                    @endforeach
                </select>

                <input id="cal-search" class="ia-input cal-side-input" type="search" placeholder="{{ __('Search events…') }}" aria-label="{{ __('Search events') }}">

                <div class="cal-density" role="group" aria-label="{{ __('Event size') }}">
                    <button type="button" data-cal-density="comfort" class="is-active">{{ __('Comfort') }}</button>
                    <button type="button" data-cal-density="compact">{{ __('Compact') }}</button>
                </div>

                <div id="cal-mini" class="cal-mini" aria-label="{{ __('Mini calendar') }}"></div>
            </aside>

            {{-- Right: month title + arrows + the calendar --}}
            <div class="cal-main">
                <div class="cal-head">
                    <h2 id="cal-title" class="cal-title"></h2>
                    <div class="cal-nav">
                        <button type="button" id="cal-today" class="cal-nav-btn cal-nav-today">{{ __('Today') }}</button>
                        <button type="button" id="cal-prev" class="cal-nav-btn" aria-label="{{ __('Previous') }}">&larr;</button>
                        <button type="button" id="cal-next" class="cal-nav-btn" aria-label="{{ __('Next') }}">&rarr;</button>
                    </div>
                </div>

                <div id="calendar"></div>
            </div>
        </section>
    </div>


    <script type="application/json" id="calendar-config">{!! json_encode([
        'feedUrl' => route('calendar.feed'),
        'storeUrl' => route('calendar.store'),
        'canManage' => $canManage,
        'regionWide' => $regionWide,
        'types' => $types,
        'statuses' => $statuses,
        'offices' => $offices,
        'iaOptions' => $iaOptions,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

    {{-- ===== Event details ===== --}}
    <div id="cal-view-modal" class="ia-modal" hidden>
        <div class="ia-modal-panel is-narrow" role="dialog" aria-modal="true" aria-labelledby="cal-view-title">
            <div class="ia-modal-head">
                <h3 id="cal-view-title"></h3>
                <button type="button" class="ia-modal-x" data-modal-close aria-label="{{ __('Close') }}">&times;</button>
            </div>
            <div class="ia-modal-body" id="cal-view-body"></div>
            <div class="ia-modal-foot">
                @if ($canManage)
                    <button type="button" class="ut-btn ut-btn-danger" id="cal-view-delete">{{ __('Delete') }}</button>
                    <button type="button" class="ut-btn" id="cal-view-edit">{{ __('Edit') }}</button>
                @endif
                <button type="button" class="ut-btn" data-modal-close>{{ __('Close') }}</button>
            </div>
        </div>
    </div>

    {{-- ===== Create / edit ===== --}}
    @if ($canManage)
        <div id="cal-form-modal" class="ia-modal" hidden>
            <form id="cal-form" class="ia-modal-panel" novalidate autocomplete="off" enctype="multipart/form-data">
                <div class="ia-modal-head">
                    <h3 id="cal-form-title">{{ __('New event') }}</h3>
                    <button type="button" class="ia-modal-x" data-modal-close aria-label="{{ __('Close') }}">&times;</button>
                </div>

                <div class="ia-modal-body">
                    <div>
                        <label class="ia-label" for="cal-title">{{ __('Title *') }}</label>
                        <input class="ia-input" id="cal-title" name="title" maxlength="160" placeholder="{{ __('e.g. Water management seminar') }}">
                    </div>

                    <div class="ia-grid">
                        <div>
                            <label class="ia-label" for="cal-type">{{ __('Type *') }}</label>
                            <select class="ia-input" id="cal-type" name="type">
                                @foreach ($types as $type)
                                    <option value="{{ $type['key'] }}">{{ $type['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="ia-label" for="cal-status-field">{{ __('Status *') }}</label>
                            <select class="ia-input" id="cal-status-field" name="status">
                                @foreach ($statuses as $status)
                                    <option value="{{ $status['key'] }}">{{ $status['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div id="cal-office-wrap" @if (count($offices) < 2) hidden @endif>
                            <label class="ia-label" for="cal-office">{{ __('Office *') }}</label>
                            <select class="ia-input" id="cal-office" name="office_id">
                                @foreach ($offices as $office)
                                    <option value="{{ $office['id'] }}">{{ $office['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="cal-check"><input type="checkbox" id="cal-all-day" name="all_day" value="1"> {{ __('All day') }}</label>
                        <div class="rp" id="cal-range" style="margin-top: 0.5rem">
                            <div hidden>
                                <input id="cal-start" name="starts_at" type="datetime-local">
                                <input id="cal-end" name="ends_at" type="datetime-local">
                            </div>
                            <label class="ia-label">{{ __('Select date') }} *</label>
                            <button type="button" class="rp-field" data-rp-field aria-expanded="false">
                                <span data-rp-from>{{ __('Start date') }}</span>
                                <span class="rp-sep">&mdash;</span>
                                <span data-rp-to class="rp-muted">{{ __('End date') }}</span>
                                <span class="rp-time-text" data-rp-times-text></span>
                                <svg class="rp-ico" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                            </button>

                            <div class="rp-panel" data-rp-panel hidden>
                                <div class="rp-head">
                                    <button type="button" class="rp-nav" data-rp-prev aria-label="{{ __('Previous month') }}">&lsaquo;</button>
                                    <strong data-rp-title></strong>
                                    <button type="button" class="rp-nav" data-rp-next aria-label="{{ __('Next month') }}">&rsaquo;</button>
                                </div>
                                <div class="rp-heads">
                                    <div class="rp-dow">{{ __('Week') }}</div>
                                    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)
                                        <div class="rp-dow">{{ $d }}</div>
                                    @endforeach
                                </div>
                                <div class="rp-grid" data-rp-grid></div>
                                <div class="rp-times" data-rp-times>
                                    <label>{{ __('Starts') }} <input type="time" data-rp-start-time></label>
                                    <label>{{ __('Ends') }} <input type="time" data-rp-end-time></label>
                                </div>
                                <div class="rp-foot">
                                    <span class="rp-count" data-rp-count></span>
                                    <span class="rp-hint" data-rp-hint></span>
                                    <button type="button" class="rp-btn rp-cancel" data-rp-cancel>{{ __('Cancel') }}</button>
                                    <button type="button" class="rp-btn rp-apply" data-rp-apply>&#10003; {{ __('Apply') }}</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ia-grid">
                        <div class="span-2" data-event-only>
                            <label class="ia-label" for="cal-venue">{{ __('Venue') }}</label>
                            <input class="ia-input" id="cal-venue" name="venue" maxlength="200">
                        </div>
                        <div class="span-2" data-event-only>
                            <label class="ia-label" for="cal-speaker">{{ __('Resource person / facilitator') }}</label>
                            <input class="ia-input" id="cal-speaker" name="resource_person" maxlength="160">
                        </div>
                        <div data-event-only>
                            <label class="ia-label" for="cal-expected">{{ __('Expected participants') }}</label>
                            <input class="ia-input" id="cal-expected" name="expected_participants" type="number" min="0" inputmode="numeric">
                        </div>
                        <div data-event-only>
                            <label class="ia-label" for="cal-actual">{{ __('Actual participants') }}</label>
                            <input class="ia-input" id="cal-actual" name="actual_participants" type="number" min="0" inputmode="numeric">
                        </div>
                    </div>

                    <div>
                        <label class="ia-label" for="cal-description">{{ __('Description / agenda') }}</label>
                        <textarea class="ia-input" id="cal-description" name="description" rows="3" maxlength="5000"></textarea>
                    </div>

                    <div>
                        <div class="ia-fieldset-title">{{ __('Target IAs (optional)') }}</div>
                        <input class="ia-input" id="cal-ia-filter" type="search" placeholder="{{ __('Filter IAs…') }}" aria-label="{{ __('Filter IAs') }}">
                        <div id="cal-ia-list" class="cal-ia-list" role="group" aria-label="{{ __('Target IAs') }}"></div>
                        <div class="cal-hint" id="cal-ia-count"></div>
                    </div>

                    <div>
                        <div class="ia-fieldset-title">{{ __('Attachments') }}</div>
                        <div id="cal-existing-files" class="cal-files"></div>
                        <input class="ia-input" id="cal-files" type="file" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png">
                        <div class="cal-hint">{{ __('Invitation letters, programs, photos. PDF, Word, Excel, PowerPoint or images, up to 10 MB each.') }}</div>
                    </div>
                </div>

                <div class="ia-modal-foot">
                    <button type="button" class="ut-btn" data-modal-close>{{ __('Cancel') }}</button>
                    <button type="submit" class="ut-btn" id="cal-save" style="background:#16a34a;color:#fff;border-color:#16a34a">{{ __('Save event') }}</button>
                </div>
            </form>
        </div>
    @endif
</x-layouts::app>