<x-layouts.app title="{{ $estrutura->nome }} — Estrutura" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'mestre.painel'],
        ['label' => 'Estruturas',   'route' => 'mestre.estruturas.index'],
        ['label' => $estrutura->nome, 'route' => null],
    ]" />

    <livewire:mestre.estrutura-editor :estrutura="$estrutura" />

</x-layouts.app>
