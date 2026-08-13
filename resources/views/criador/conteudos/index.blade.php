<x-layouts.app title="{{ $modulo->nome }} — {{ $sistema->nome }}" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'criador.painel'],
        ['label' => 'Sistemas',     'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome, 'route' => 'criador.sistemas.edit', 'params' => $sistema],
        ['label' => 'Módulos',      'route' => 'criador.sistemas.modulos.index', 'params' => $sistema],
        ['label' => $modulo->nome,  'route' => 'criador.sistemas.modulos.edit', 'params' => [$sistema, $modulo]],
        ['label' => 'Conteúdo',     'route' => null],
    ]" />

    <livewire:criador.conteudos-index :modulo="$modulo" />

</x-layouts.app>
