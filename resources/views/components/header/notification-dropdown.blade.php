@php
    $authUser = auth()->user();
    $notifications = collect();
    $unreadCount = 0;
    
    // Memakai tabel `notifications` bawaan Laravel (model User harus memakai trait Notifiable).
    // Konvensi isi kolom data (JSON): ['title' => '...', 'message' => '...', 'url' => '/...']
    try {
        if ($authUser) {
            $notifications = $authUser->notifications()->latest()->limit(10)->get();
            $unreadCount = $authUser->unreadNotifications()->count();
        }
    } catch (\Throwable $e) {
        report($e); // tetap tercatat di log, halaman tidak crash
    }
@endphp

<div class="contents" x-data="{ notifying: {{ $unreadCount > 0 ? 'true' : 'false' }} }">
    <x-ui.dropdown-menu>
        <x-ui.dropdown-menu.trigger as-child>
            <x-ui.button variant="outline" size="icon-lg" class="relative" aria-label="Notifikasi" x-on:click.capture="notifying = false">
                <span x-bind:class="notifying ? 'flex' : 'hidden'" class="absolute end-0 -top-0.5 z-10 h-2 w-2 translate-x-1/2 rounded-full bg-orange-400 rtl:-translate-x-1/2">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-orange-400 opacity-75"></span>
                </span>
                <x-svg.bell class="size-auto!" />
            </x-ui.button>
        </x-ui.dropdown-menu.trigger>

        <x-ui.dropdown-menu.content align="end" :side-offset="12" class="w-87.5 overflow-hidden p-3 sm:w-90.25 dark:bg-[#1E2635]">
            <div class="flex items-center justify-between pb-3">
                <h5 class="text-lg font-semibold text-gray-800 dark:text-gray-200">Notifikasi</h5>
                <x-ui.button variant="ghost" size="icon-xs" aria-label="Tutup notifikasi" x-on:click="close()">
                    <x-svg.x class="size-5" />
                </x-ui.button>
            </div>

            <x-ui.dropdown-menu.separator class="my-0" />

            <div class="max-h-96 overflow-y-auto overflow-x-hidden custom-scrollbar">
                <div class="flex flex-col pe-2">
                    @forelse ($notifications as $item)
                        @php $data = $item->data; @endphp
                        <x-ui.dropdown-menu.item :to="$data['url'] ?? null" class="flex items-start gap-3 rounded-lg p-3 hover:bg-gray-100 dark:hover:bg-white/5">
                            <span class="mt-0.5 flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
                                <x-svg.bell class="size-5" />
                            </span>
                            <span class="block flex-1 text-start">
                                <span class="mb-1 block text-sm font-medium text-gray-800 dark:text-white/90">
                                    {{ $data['title'] ?? 'Notifikasi' }}
                                    @if (is_null($item->read_at))
                                        <span class="ms-1 inline-block size-2 rounded-full bg-orange-400 align-middle"></span>
                                    @endif
                                </span>
                                @if (!empty($data['message']))
                                    <span class="block text-sm text-gray-500 dark:text-gray-400">{{ $data['message'] }}</span>
                                @endif
                                <span class="mt-1.5 block text-xs text-gray-500 dark:text-gray-400">{{ $item->created_at?->diffForHumans() }}</span>
                            </span>
                        </x-ui.dropdown-menu.item>
                        <x-ui.dropdown-menu.separator class="my-0.5 bg-gray-100 last-of-type:hidden dark:bg-gray-700" />
                    @empty
                        <p class="px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada notifikasi.</p>
                    @endforelse
                </div>
            </div>
        </x-ui.dropdown-menu.content>
    </x-ui.dropdown-menu>
</div>
