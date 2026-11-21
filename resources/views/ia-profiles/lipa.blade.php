<x-layouts::app :title="__('LIPA records').' - '.$profile->ia_name">
    <div id="ia-page"
         data-status="{{ session('status') }}"
         data-error="{{ session('error') }}"
         data-csrf="{{ csrf_token() }}"
         class="flex w-full flex-1 flex-col gap-6">

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl">{{ __('LIPA records') }}</flux:heading>
                <div class="mt-1 flex flex-wrap items-center gap-2">
                    <a href="{{ route('ia-profiles.show', $profile) }}" class="ut-name">{{ $profile->ia_name }}</a>
                    @if ($profile->ia_code)<span class="ut-sub">{{ $profile->ia_code }}</span>@endif
                    <span class="ut-sub">{{ $profile->province?->name }} · {{ $profile->office?->code }}</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <flux:button variant="ghost" icon="arrow-left" :href="route('ia-profiles.show', $profile)" wire:navigate>{{ __('Back to profile') }}</flux:button>
            </div>
        </div>

        @if ($profile->trashed())
            <div class="ia-banner">{{ __('This IA profile is archived, so its LIPA records are read-only. Restore the profile to change them.') }}</div>
        @endif

        @include('ia-profiles._lipa-panel')
    </div>
</x-layouts::app>
