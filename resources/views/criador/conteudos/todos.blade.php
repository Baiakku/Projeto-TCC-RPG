<x-layouts.app title="Catálogo de Itens — RPG D20" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',           'route' => 'criador.painel'],
        ['label' => 'Catálogo de Itens', 'route' => null],
    ]" />

    <livewire:criador.catalogo-itens />

</x-layouts.app>
