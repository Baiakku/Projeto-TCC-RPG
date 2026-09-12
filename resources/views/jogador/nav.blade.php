{{-- resources/views/jogador/nav.blade.php --}}

<x-nav-section>Geral</x-nav-section>
<x-nav-item route="jogador.painel">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1" y="1" width="6" height="6" rx="1"/><rect x="9" y="1" width="6" height="6" rx="1"/><rect x="1" y="9" width="6" height="6" rx="1"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
    </x-slot:icon>
    Painel
</x-nav-item>

<x-nav-section>Personagens</x-nav-section>
<x-nav-item route="jogador.personagens.index" route-pattern="jogador.personagens.index,jogador.personagens.edit">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="8" cy="5" r="3"/><path d="M2 15c0-3.3 2.7-6 6-6s6 2.7 6 6"/></svg>
    </x-slot:icon>
    Meus Personagens
</x-nav-item>
<x-nav-item route="jogador.personagens.create">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8 2v12M2 8h12"/></svg>
    </x-slot:icon>
    Novo Personagem
</x-nav-item>

<x-nav-section>Campanhas</x-nav-section>
<x-nav-item route="jogador.campanhas.index" route-pattern="jogador.campanhas.index,jogador.campanhas.show">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 4h12v9a1 1 0 01-1 1H3a1 1 0 01-1-1V4z"/></svg>
    </x-slot:icon>
    Minhas Campanhas
</x-nav-item>

<x-nav-section>Outros</x-nav-section>
<x-nav-item route="jogador.notas">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 5h10M3 9h7M3 13h5"/></svg>
    </x-slot:icon>
    Notas
</x-nav-item>
