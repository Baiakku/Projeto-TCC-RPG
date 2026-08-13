<x-layouts.app title="Minhas Campanhas — RPG D20" perfil="jogador">

    <x-slot:nav>
        @include('jogador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',    'route' => 'jogador.painel'],
        ['label' => 'Campanhas', 'route' => null],
    ]" />

    <livewire:jogador.campanhas-index />

</x-layouts.app>
