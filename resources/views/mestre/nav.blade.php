{{-- resources/views/mestre/nav.blade.php --}}
{{-- Incluído dentro do <x-slot:nav> de toda tela do Mestre, via @include('mestre.nav') --}}

@php
    $sessaoAtivaMestre = auth()->user()->mestre?->sessaoAtiva();
@endphp

<x-nav-section>Geral</x-nav-section>
<x-nav-item route="mestre.painel">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1" y="1" width="6" height="6" rx="1"/><rect x="9" y="1" width="6" height="6" rx="1"/><rect x="1" y="9" width="6" height="6" rx="1"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
    </x-slot:icon>
    Painel
</x-nav-item>

<x-nav-section>Campanhas</x-nav-section>
<x-nav-item route="mestre.campanhas.index"
            route-pattern="mestre.campanhas.index,mestre.campanhas.show,mestre.campanhas.edit">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 4h12v9a1 1 0 01-1 1H3a1 1 0 01-1-1V4z"/><path d="M5 4V2h6v2"/></svg>
    </x-slot:icon>
    Minhas Campanhas
</x-nav-item>
<x-nav-item route="mestre.campanhas.create">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8 2v12M2 8h12"/></svg>
    </x-slot:icon>
    Nova Campanha
</x-nav-item>

<x-nav-section>Conteúdo</x-nav-section>
<x-nav-item route="mestre.notas">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 5h10M3 9h7M3 13h5"/></svg>
    </x-slot:icon>
    Notas
</x-nav-item>

<x-nav-section>Mesa Virtual</x-nav-section>
@if ($sessaoAtivaMestre)
    <x-nav-item
        href="{{ route('mestre.campanhas.sessoes.mesa', [$sessaoAtivaMestre->campanha_id, $sessaoAtivaMestre->id]) }}"
        route-pattern="mestre.campanhas.sessoes.mesa"
    >
        <x-slot:icon>
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="8" cy="8" r="6.5"/><circle cx="8" cy="8" r="2" fill="currentColor" stroke="none"/></svg>
        </x-slot:icon>
        Sessão Ativa
    </x-nav-item>
@endif
<x-nav-item route="mestre.layouts.index" route-pattern="mestre.layouts.index,mestre.layouts.create,mestre.layouts.edit">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1.5" y="1.5" width="13" height="13" rx="1"/><path d="M1.5 6h13M6 6v8.5"/></svg>
    </x-slot:icon>
    Meus Layouts
</x-nav-item>
<x-nav-item route="mestre.layouts.explorar">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="7" cy="7" r="5"/><path d="M10.8 10.8L14 14"/></svg>
    </x-slot:icon>
    Explorar Layouts
</x-nav-item>
<x-nav-item route="mestre.estruturas.index" route-pattern="mestre.estruturas.index,mestre.estruturas.create,mestre.estruturas.edit">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="6" width="5" height="8" rx=".5"/><rect x="9" y="2" width="5" height="12" rx=".5"/></svg>
    </x-slot:icon>
    Minhas Estruturas
</x-nav-item>
<x-nav-item route="mestre.estruturas.explorar">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="7" cy="7" r="5"/><path d="M10.8 10.8L14 14"/></svg>
    </x-slot:icon>
    Explorar Estruturas
</x-nav-item>