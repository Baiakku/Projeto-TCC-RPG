<x-layouts.app title="Layout da Ficha — {{ $sistema->nome }}" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',        'route' => 'criador.painel'],
        ['label' => 'Sistemas',      'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome,  'route' => 'criador.sistemas.edit', 'params' => $sistema],
        ['label' => 'Layout da Ficha', 'route' => null],
    ]" />

    <h1 class="mb-2 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Layout da Ficha
    </h1>
    <p class="mb-7 text-parchment/40">
        Arraste o cabeçalho de uma seção pra mover, ou puxe o canto inferior direito pra redimensionar -- vale pra
        qualquer módulo, de atributos ou de catálogo. Nas seções de atributos dá pra arrastar os campos também, um por
        um. As mudanças salvam sozinhas, na hora -- é exatamente assim que a ficha vai aparecer pra quem estiver
        jogando com o sistema "{{ $sistema->nome }}".
    </p>

    <livewire:criador.layout-ficha-editor :sistema="$sistema" />

</x-layouts.app>
