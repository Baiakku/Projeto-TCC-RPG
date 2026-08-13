@props(['value', 'label'])

<div class="relative overflow-hidden rounded border border-accent/20 bg-ink/70 p-5 backdrop-blur-sm
            before:absolute before:inset-x-0 before:top-0 before:h-0.5 before:bg-gradient-to-r before:from-transparent before:via-accent before:to-transparent">
    <div class="font-display text-[2rem] leading-none text-[rgb(var(--accent-light))]">{{ $value }}</div>
    <div class="mt-1.5 font-heading text-[.62rem] uppercase tracking-[.2em] text-parchment/40">{{ $label }}</div>
</div>
