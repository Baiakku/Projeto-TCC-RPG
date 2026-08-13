<x-layouts.app title="Módulos — RPG D20" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',  'route' => 'criador.painel'],
        ['label' => 'Módulos', 'route' => null],
    ]" />

    <livewire:criador.modulos-global-index />

</x-layouts.app>
