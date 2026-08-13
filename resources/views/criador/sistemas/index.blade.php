<x-layouts.app title="Meus Sistemas — RPG D20" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',   'route' => 'criador.painel'],
        ['label' => 'Sistemas', 'route' => null],
    ]" />

    <livewire:criador.sistemas-index />

</x-layouts.app>
