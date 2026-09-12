<x-layouts.app title="{{ $ficha->nome }} — Ficha" perfil="jogador">

    <x-slot:nav>
        @include('jogador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',      'route' => 'jogador.painel'],
        ['label' => 'Personagens', 'route' => 'jogador.personagens.index'],
        ['label' => $ficha->nome,  'route' => null],
    ]" />

    <livewire:jogador.ficha-editor :ficha="$ficha" />

</x-layouts.app>
