<div class="flex items-center justify-between border-t border-gray-200 px-5 py-4 text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">
    <span>{{ $items->total() }} data · halaman {{ $items->currentPage() }} dari {{ $items->lastPage() }}</span>
    <div class="flex gap-2">
        @if ($items->previousPageUrl())
            <a href="{{ $items->previousPageUrl() }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-white/5">‹ Sebelumnya</a>
        @endif
        @if ($items->nextPageUrl())
            <a href="{{ $items->nextPageUrl() }}" class="rounded-lg border border-gray-300 px-3 py-1.5 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-white/5">Berikutnya ›</a>
        @endif
    </div>
</div>
