<x-layouts.app title="Módulos — {{ $sistema->nome }}" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'criador.painel'],
        ['label' => 'Sistemas',     'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome, 'route' => 'criador.sistemas.edit', 'params' => $sistema],
        ['label' => 'Módulos',      'route' => null],
    ]" />

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    <livewire:criador.modulos-index :sistema="$sistema" />

</x-layouts.app>
