@props(['type' => 'success'])

@php
$styles = $type === 'success'
    ? 'bg-emerald-600/10 border-emerald-600/30 text-emerald-300'
    : 'bg-ember/10 border-ember/30 text-orange-300';
@endphp

<div class="mb-5 rounded border px-4 py-3 text-[.9rem] {{ $styles }}">
    {{ $slot }}
</div>