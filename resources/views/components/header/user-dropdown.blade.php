@php
    $user = auth()->user();
    $name = $user?->name ?? 'Pengguna';
    $email = $user?->email ?? '';
    $initials = strtoupper(collect(explode(' ', trim($name)))->filter()->map(fn ($n) => mb_substr($n, 0, 1))->take(2)->implode(''));
    // Nama role pertama (Spatie). Aman dipanggil sebelum Spatie dipasang.
    $roleLabel = $user && method_exists($user, 'getRoleNames') ? ($user->getRoleNames()->first() ?? '') : '';
@endphp
<x-ui.dropdown-menu>
    <x-ui.dropdown-menu.trigger class="dropdown-toggle flex items-center text-gray-700 dark:text-gray-400">
        <span class="me-3 flex h-11 w-11 items-center justify-center overflow-hidden rounded-lg bg-brand-50 text-sm font-semibold text-brand-600 dark:bg-brand-500/15 dark:text-brand-400">
            {{ $initials ?: 'U' }}
        </span>

        <span class="me-1 block max-w-40 truncate text-sm font-medium">{{ $name }}</span>

        <x-svg.chevron-down class="size-5 text-gray-500 duration-200 dark:text-gray-400" x-bind:class="open ? 'rotate-180' : 'rotate-0'" />
    </x-ui.dropdown-menu.trigger>

    <x-ui.dropdown-menu.content align="end" :side-offset="12" class="w-65 p-3">
        <div class="px-3 py-2">
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-400">{{ $name }}</span>
            <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{{ $email }}</span>
            @if ($roleLabel)
                <span class="mt-1 block text-xs font-medium capitalize text-brand-600 dark:text-brand-400">{{ str_replace('_', ' ', $roleLabel) }}</span>
            @endif
        </div>

        <x-ui.dropdown-menu.separator />

        <x-ui.dropdown-menu.item :to="route('profile.show')">
            <x-svg.user-circle class="size-6" />
            Profil Saya
        </x-ui.dropdown-menu.item>

        <x-ui.dropdown-menu.separator />

        {{-- Butuh route POST bernama "logout" (lihat README bundle) --}}
        <form id="logout-form" method="POST" action="{{ route('logout') }}" class="hidden">@csrf</form>
        <x-ui.dropdown-menu.item variant="destructive" x-on:click.capture="document.getElementById('logout-form').submit()">
            <x-svg.log-out />
            Keluar
        </x-ui.dropdown-menu.item>
    </x-ui.dropdown-menu.content>
</x-ui.dropdown-menu>
