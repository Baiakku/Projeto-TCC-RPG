{{-- resources/views/criador/nav.blade.php --}}

<x-nav-section>Geral</x-nav-section>
<x-nav-item route="criador.painel">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1" y="1" width="6" height="6" rx="1"/><rect x="9" y="1" width="6" height="6" rx="1"/><rect x="1" y="9" width="6" height="6" rx="1"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
    </x-slot:icon>
    Painel
</x-nav-item>

<x-nav-section>Sistemas</x-nav-section>
<x-nav-item route="criador.sistemas.index"
            route-pattern="criador.sistemas.index,criador.sistemas.create,criador.sistemas.edit">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="8" cy="8" r="6"/><path d="M8 4v4l3 2"/></svg>
    </x-slot:icon>
    Meus Sistemas
</x-nav-item>

<x-nav-section>Conteúdo</x-nav-section>
<x-nav-item route="criador.modulos.index">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 2h8v12H4z"/><path d="M6 6h4M6 9h4M6 12h2"/></svg>
    </x-slot:icon>
    Módulos
</x-nav-item>
<x-nav-item route="criador.catalogo.index">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 12l3-7 3 4 2-2 3 5H3z" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </x-slot:icon>
    Catálogo de Itens
</x-nav-item>

<x-nav-section>Comunidade</x-nav-section>
<x-nav-item route="criador.sistemas.explorar">
    <x-slot:icon>
        <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 8a2 2 0 100-4 2 2 0 000 4zM2 14c0-2.2 1.8-4 4-4"/><path d="M10 8a2 2 0 100-4 2 2 0 000 4zM14 14c0-2.2-1.8-4-4-4"/></svg>
    </x-slot:icon>
    Explorar Sistemas
</x-nav-item>
