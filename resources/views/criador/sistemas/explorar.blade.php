<x-layouts.app title="Explorar Sistemas — RPG D20" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',            'route' => 'criador.painel'],
        ['label' => 'Explorar Sistemas', 'route' => null],
    ]" />

    <livewire:criador.explorar-sistemas />

</x-layouts.app>
