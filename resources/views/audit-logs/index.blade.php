@php
    $selectClass = 'w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 shadow-xs dark:border-white/10 dark:bg-zinc-900 dark:text-white';
    $labelClass = 'mb-1 block text-sm font-medium text-zinc-800 dark:text-white';
    $badge = fn (string $a) => match (true) {
        in_array($a, ['created', 'restored'], true) => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
        in_array($a, ['deleted', 'archived', 'rejected'], true) => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        $a === 'updated' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        $a === 'export' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300',
        default => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200',
    };
@endphp

<x-layouts::app :title="__('Audit log')">
    <div class="flex w-full flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl">{{ __('Audit log') }}</flux:heading>
                <flux:subheading>
                    {{ $regionWide ? __('Everything recorded in the system, all offices.') : __('Everything recorded for your office.') }}
                    {{ __('This list is read-only.') }}
                </flux:subheading>
            </div>
            <flux:button variant="ghost" icon="arrow-down-tray" :href="route('audit-logs.export', $filters)">{{ __('Download CSV') }}</flux:button>
        </div>

        <form method="GET" action="{{ route('audit-logs.index') }}" class="ia-card grid gap-4 md:grid-cols-4">
            <div class="md:col-span-2">
                <flux:input name="q" :label="__('Search (description, user e-mail, IP address)')" :value="$filters['q'] ?? ''" />
            </div>
            <div>
                <label for="f-action" class="{{ $labelClass }}">{{ __('Action') }}</label>
                <select id="f-action" name="action" class="{{ $selectClass }}">
                    <option value="">{{ __('All actions') }}</option>
                    @foreach ($actions as $a)
                        <option value="{{ $a }}" @selected(($filters['action'] ?? '') === $a)>{{ $a }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="f-entity" class="{{ $labelClass }}">{{ __('Record type') }}</label>
                <select id="f-entity" name="entity_type" class="{{ $selectClass }}">
                    <option value="">{{ __('All types') }}</option>
                    @foreach ($entities as $e)
                        <option value="{{ $e }}" @selected(($filters['entity_type'] ?? '') === $e)>{{ $e }}</option>
                    @endforeach
                </select>
            </div>
            <flux:input type="date" name="from" :label="__('From')" :value="$filters['from'] ?? ''" />
            <flux:input type="date" name="to" :label="__('To')" :value="$filters['to'] ?? ''" />
            @if ($regionWide)
                <div>
                    <label for="f-office" class="{{ $labelClass }}">{{ __('Office') }}</label>
                    <select id="f-office" name="office_id" class="{{ $selectClass }}">
                        <option value="">{{ __('All offices') }}</option>
                        @foreach ($offices as $o)
                            <option value="{{ $o->id }}" @selected((int) ($filters['office_id'] ?? 0) === $o->id)>{{ $o->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="flex items-end gap-2">
                <flux:button type="submit" variant="primary" icon="funnel">{{ __('Filter') }}</flux:button>
                <flux:button variant="ghost" :href="route('audit-logs.index')">{{ __('Clear') }}</flux:button>
            </div>
        </form>

        <div class="ia-card">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 text-start text-xs uppercase text-zinc-500 dark:border-white/10">
                            <th class="px-2 py-2 text-start">{{ __('When') }}</th>
                            <th class="px-2 py-2 text-start">{{ __('User') }}</th>
                            <th class="px-2 py-2 text-start">{{ __('Action') }}</th>
                            <th class="px-2 py-2 text-start">{{ __('Record') }}</th>
                            <th class="px-2 py-2 text-start">{{ __('What happened') }}</th>
                            <th class="px-2 py-2 text-start">{{ __('IP address') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            <tr class="border-b border-zinc-100 align-top dark:border-white/5">
                                <td class="whitespace-nowrap px-2 py-2">{{ $log->created_at?->format('M d, Y H:i:s') }}</td>
                                <td class="px-2 py-2">{{ $log->user?->email ?? ($log->user_id ? '#'.$log->user_id : '—') }}</td>
                                <td class="px-2 py-2"><span class="rounded px-2 py-0.5 text-xs font-medium {{ $badge($log->action) }}">{{ $log->action }}</span></td>
                                <td class="whitespace-nowrap px-2 py-2">{{ $log->entity_type }}@if ($log->entity_id) #{{ $log->entity_id }} @endif</td>
                                <td class="px-2 py-2">
                                    {{ $log->description }}
                                    @if ($log->field_name)
                                        <div class="mt-1 text-xs">
                                            <span class="text-zinc-500">{{ $log->field_name }}:</span>
                                            <span class="ia-old">{{ \Illuminate\Support\Str::limit((string) $log->old_value, 80) ?: '—' }}</span>
                                            →
                                            <span class="ia-new">{{ \Illuminate\Support\Str::limit((string) $log->new_value, 80) ?: '—' }}</span>
                                        </div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-2 py-2" title="{{ $log->user_agent }}">{{ $log->ip_address }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-2 py-8 text-center text-zinc-500">{{ __('No entries match these filters.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $logs->links() }}</div>
        </div>
    </div>
</x-layouts::app>
