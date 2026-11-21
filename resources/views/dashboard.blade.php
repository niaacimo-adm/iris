<x-layouts::app :title="__('Dashboard')">
    {{-- Dashboard styles live here so the page looks right even before the CSS bundle is rebuilt --}}
    <style>
/* Dashboard bars and mini table */
a.ia-stat { display: block; text-decoration: none; }
a.ia-stat:hover { border-color: #16a34a; }
.ia-bar-row { display: grid; grid-template-columns: minmax(7rem, 11rem) 1fr 3rem; align-items: center; gap: 0.6rem; padding: 0.3rem 0; font-size: 0.85rem; }
.ia-bar-label { color: rgb(63 63 70); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dark .ia-bar-label { color: rgb(228 228 231); }
.ia-bar-track { height: 0.6rem; border-radius: 9999px; background: rgb(244 244 245); overflow: hidden; }
.dark .ia-bar-track { background: rgb(255 255 255 / 0.08); }
.ia-bar-fill { height: 100%; border-radius: 9999px; background: #16a34a; min-width: 2px; }
.ia-bar-fill.ia-bar-nis { background: #3b82f6; }
.ia-bar-fill.ia-bar-spip { background: #f59e0b; }
.ia-bar-fill.ia-bar-office { background: #0f766e; }
.ia-bar-value { text-align: right; font-variant-numeric: tabular-nums; color: rgb(24 24 27); font-weight: 500; }
.dark .ia-bar-value { color: #fff; }
.ia-mini-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
.ia-mini-table th { padding: 0.5rem 0.75rem; text-align: left; font-size: 0.72rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: rgb(113 113 122); border-bottom: 1px solid rgb(228 228 231); }
.ia-mini-table td { padding: 0.55rem 0.75rem; border-bottom: 1px solid rgb(244 244 245); color: rgb(24 24 27); }
.dark .ia-mini-table th, .dark .ia-mini-table td { border-color: rgb(255 255 255 / 0.08); color: rgb(228 228 231); }
.ia-mini-table .text-right { text-align: right; }

/* Skeleton loading (same look as the table skeletons in the other modules) */
.ia-skel { border-radius: 0.375rem; background: rgb(228 228 231); animation: ia-skel-pulse 1.4s ease-in-out infinite; }
.dark .ia-skel { background: rgb(63 63 70); }
@keyframes ia-skel-pulse { 0%, 100% { opacity: 1; } 50% { opacity: 0.45; } }
.ia-skel-bar-row { display: grid; grid-template-columns: minmax(7rem, 11rem) 1fr 3rem; align-items: center; gap: 0.6rem; padding: 0.45rem 0; }
.ia-skel-line { display: grid; grid-template-columns: 1.4fr 0.5fr 0.6fr 1fr 1fr 1.4fr; gap: 1rem; align-items: center; padding: 0.7rem 0.75rem; border-top: 1px solid rgb(244 244 245); }
.dark .ia-skel-line { border-top-color: rgb(39 39 42); }
.ia-skel-line.is-head { border-top: 0; border-bottom: 1px solid rgb(228 228 231); }
.dark .ia-skel-line.is-head { border-bottom-color: rgb(63 63 70); }
#dash-error { display: none; }
    </style>

    <div id="ia-page" class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl">{{ __('Dashboard') }}</flux:heading>
                <flux:subheading>
                    {{ __('Welcome, :name.', ['name' => auth()->user()->name]) }}
                    @if ($canSeeIa) {{ __('Showing: :scope', ['scope' => $scopeLabel]) }} @endif
                </flux:subheading>
            </div>
            @if ($canSeeIa)
                <flux:button variant="primary" icon="building-office-2" :href="route('ia-profiles.index')" wire:navigate>{{ __('IA Profiles') }}</flux:button>
            @endif
        </div>

        @unless ($canSeeIa)
            <div class="ia-card text-sm text-zinc-500">{{ __('Your role has no dashboard widgets yet.') }}</div>
        @else
            {{-- Skeleton: shown until the numbers have been loaded --}}
            <div id="dash-skeleton" aria-hidden="true" class="flex flex-col gap-6">
                <div class="ia-stats">
                <div class="ia-stat"><div class="ia-skel" style="height:0.7rem;width:55%"></div><div class="ia-skel" style="height:1.6rem;width:40%;margin-top:0.7rem"></div></div>
                <div class="ia-stat"><div class="ia-skel" style="height:0.7rem;width:55%"></div><div class="ia-skel" style="height:1.6rem;width:40%;margin-top:0.7rem"></div></div>
                <div class="ia-stat"><div class="ia-skel" style="height:0.7rem;width:55%"></div><div class="ia-skel" style="height:1.6rem;width:40%;margin-top:0.7rem"></div></div>
                <div class="ia-stat"><div class="ia-skel" style="height:0.7rem;width:55%"></div><div class="ia-skel" style="height:1.6rem;width:40%;margin-top:0.7rem"></div></div>
                <div class="ia-stat"><div class="ia-skel" style="height:0.7rem;width:55%"></div><div class="ia-skel" style="height:1.6rem;width:40%;margin-top:0.7rem"></div></div>
                <div class="ia-stat"><div class="ia-skel" style="height:0.7rem;width:55%"></div><div class="ia-skel" style="height:1.6rem;width:40%;margin-top:0.7rem"></div></div>
                </div>
                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="ia-card"><div class="ia-skel" style="height:1rem;width:40%;margin-bottom:0.8rem"></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:60%"></div><div class="ia-skel" style="height:0.6rem;width:80%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:73%"></div><div class="ia-skel" style="height:0.6rem;width:45%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:86%"></div><div class="ia-skel" style="height:0.6rem;width:20%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    </section>
                    <section class="ia-card"><div class="ia-skel" style="height:1rem;width:50%;margin-bottom:0.8rem"></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:60%"></div><div class="ia-skel" style="height:0.6rem;width:90%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:73%"></div><div class="ia-skel" style="height:0.6rem;width:70%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:86%"></div><div class="ia-skel" style="height:0.6rem;width:55%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:64%"></div><div class="ia-skel" style="height:0.6rem;width:40%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:77%"></div><div class="ia-skel" style="height:0.6rem;width:30%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    <div class="ia-skel-bar-row"><div class="ia-skel" style="height:0.8rem;width:90%"></div><div class="ia-skel" style="height:0.6rem;width:20%;border-radius:9999px"></div><div class="ia-skel" style="height:0.8rem;width:70%;margin-left:auto"></div></div>
                    </section>
                </div>
                <section class="ia-card"><div class="ia-skel" style="height:1rem;width:30%;margin-bottom:0.8rem"></div>
                    <div class="ia-skel-line is-head"><div class="ia-skel" style="height:0.7rem;width:50%"></div><div class="ia-skel" style="height:0.7rem;width:50%;margin-left:auto"></div><div class="ia-skel" style="height:0.7rem;width:50%;margin-left:auto"></div><div class="ia-skel" style="height:0.7rem;width:60%;margin-left:auto"></div><div class="ia-skel" style="height:0.7rem;width:60%;margin-left:auto"></div><div class="ia-skel" style="height:0.7rem;width:50%"></div></div>
                    <div class="ia-skel-line"><div class="ia-skel" style="height:0.85rem;width:70%"></div><div class="ia-skel" style="height:0.85rem;width:50%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:55%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:65%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:65%;margin-left:auto"></div><div class="ia-skel" style="height:0.6rem;width:90%;border-radius:9999px"></div></div>
                    <div class="ia-skel-line"><div class="ia-skel" style="height:0.85rem;width:70%"></div><div class="ia-skel" style="height:0.85rem;width:50%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:55%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:65%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:65%;margin-left:auto"></div><div class="ia-skel" style="height:0.6rem;width:90%;border-radius:9999px"></div></div>
                    <div class="ia-skel-line"><div class="ia-skel" style="height:0.85rem;width:70%"></div><div class="ia-skel" style="height:0.85rem;width:50%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:55%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:65%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:65%;margin-left:auto"></div><div class="ia-skel" style="height:0.6rem;width:90%;border-radius:9999px"></div></div>
                    <div class="ia-skel-line"><div class="ia-skel" style="height:0.85rem;width:70%"></div><div class="ia-skel" style="height:0.85rem;width:50%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:55%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:65%;margin-left:auto"></div><div class="ia-skel" style="height:0.85rem;width:65%;margin-left:auto"></div><div class="ia-skel" style="height:0.6rem;width:90%;border-radius:9999px"></div></div>
                </section>
                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="ia-card"><div class="ia-skel" style="height:1rem;width:40%;margin-bottom:0.8rem"></div>
                    <div style="padding:0.55rem 0"><div class="ia-skel" style="height:0.85rem;width:55%"></div><div class="ia-skel" style="height:0.65rem;width:35%;margin-top:0.4rem"></div></div>
                    <div style="padding:0.55rem 0"><div class="ia-skel" style="height:0.85rem;width:72%"></div><div class="ia-skel" style="height:0.65rem;width:35%;margin-top:0.4rem"></div></div>
                    <div style="padding:0.55rem 0"><div class="ia-skel" style="height:0.85rem;width:89%"></div><div class="ia-skel" style="height:0.65rem;width:35%;margin-top:0.4rem"></div></div>
                    <div style="padding:0.55rem 0"><div class="ia-skel" style="height:0.85rem;width:71%"></div><div class="ia-skel" style="height:0.65rem;width:35%;margin-top:0.4rem"></div></div>
                    </section>
                    <section class="ia-card"><div class="ia-skel" style="height:1rem;width:40%;margin-bottom:0.8rem"></div>
                    <div style="padding:0.55rem 0"><div class="ia-skel" style="height:0.85rem;width:55%"></div><div class="ia-skel" style="height:0.65rem;width:35%;margin-top:0.4rem"></div></div>
                    <div style="padding:0.55rem 0"><div class="ia-skel" style="height:0.85rem;width:72%"></div><div class="ia-skel" style="height:0.65rem;width:35%;margin-top:0.4rem"></div></div>
                    <div style="padding:0.55rem 0"><div class="ia-skel" style="height:0.85rem;width:89%"></div><div class="ia-skel" style="height:0.65rem;width:35%;margin-top:0.4rem"></div></div>
                    <div style="padding:0.55rem 0"><div class="ia-skel" style="height:0.85rem;width:71%"></div><div class="ia-skel" style="height:0.65rem;width:35%;margin-top:0.4rem"></div></div>
                    </section>
                </div>
            </div>

            <div id="dash-error" class="ia-card text-sm">
                <span class="text-red-600 dark:text-red-400">{{ __('The dashboard could not be loaded.') }}</span>
                <button type="button" id="dash-retry" class="ut-btn" style="margin-inline-start:0.75rem">{{ __('Try again') }}</button>
            </div>

            <div id="dash-content" data-url="{{ route('dashboard', ['partial' => 1]) }}" class="flex flex-col gap-6"></div>

            <script>
            (function () {
                function init() {
                    var box = document.getElementById('dash-content');
                    if (!box || box.dataset.started) return;
                    box.dataset.started = '1';
                    load(box);
                }

                function load(box) {
                    var skel = document.getElementById('dash-skeleton'), err = document.getElementById('dash-error');
                    skel.style.display = ''; err.style.display = 'none'; box.innerHTML = '';
                    fetch(box.dataset.url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } })
                        .then(function (r) {
                            if (r.status === 401 || r.status === 419 || r.redirected) { window.location.reload(); throw new Error('session'); }
                            if (!r.ok) throw new Error('http ' + r.status);
                            return r.text();
                        })
                        .then(function (html) { box.innerHTML = html; skel.style.display = 'none'; })
                        .catch(function (e) { if (e.message === 'session') return; skel.style.display = 'none'; err.style.display = 'block'; });
                }

                var retry = document.getElementById('dash-retry');
                if (retry) retry.addEventListener('click', function () { var b = document.getElementById('dash-content'); delete b.dataset.started; init(); });

                if (!window.__iaDash) { window.__iaDash = true; document.addEventListener('livewire:navigated', init); }
                init();
            })();
            </script>
        @endunless
    </div>
</x-layouts::app>
