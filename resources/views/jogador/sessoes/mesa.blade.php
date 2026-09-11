<x-layouts.app title="{{ $sessao->nome }} — {{ $campanha->nome }}" perfil="jogador">

    <x-slot:nav>
        @include('jogador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'jogador.painel'],
        ['label' => 'Campanhas',    'route' => 'jogador.campanhas.index'],
        ['label' => $campanha->nome, 'route' => 'jogador.campanhas.show', 'params' => $campanha],
        ['label' => $sessao->nome,  'route' => null],
    ]" />

    <livewire:mesa-virtual-board :sessao="$sessao" papel="jogador" />

</x-layouts.app>
