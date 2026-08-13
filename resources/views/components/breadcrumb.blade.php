@props(['items' => []])

<nav class="mb-6 flex flex-wrap items-center gap-2 font-heading text-[.65rem] uppercase tracking-[.15em]">
    @foreach ($items as $i => $item)
        @if ($i > 0)
            <svg width="10" height="10" viewBox="0 0 10 10" fill="none" class="text-parchment/20">
                <path d="M3 2l4 3-4 3" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/>
            </svg>
        @endif

        @if (!empty($item['route']))
            <a href="{{ route($item['route'], $item['params'] ?? []) }}"
               class="text-accent/60 no-underline transition-colors hover:text-accent">
                {{ $item['label'] }}
            </a>
        @else
            <span class="text-parchment/45">{{ $item['label'] }}</span>
        @endif
    @endforeach
</nav>