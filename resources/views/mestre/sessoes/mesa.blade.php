<x-layouts.app title="{{ $sessao->nome }} — {{ $campanha->nome }}" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'mestre.painel'],
        ['label' => 'Campanhas',    'route' => 'mestre.campanhas.index'],
        ['label' => $campanha->nome, 'route' => 'mestre.campanhas.show', 'params' => $campanha],
        ['label' => $sessao->nome,  'route' => null],
    ]" />

    <livewire:mesa-virtual-board :sessao="$sessao" papel="mestre" />

</x-layouts.app>
