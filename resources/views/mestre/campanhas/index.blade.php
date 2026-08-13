<x-layouts.app title="Campanhas — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',    'route' => 'mestre.painel'],
        ['label' => 'Campanhas', 'route' => null],
    ]" />

    <livewire:mestre.campanhas-index />

</x-layouts.app>