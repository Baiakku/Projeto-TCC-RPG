<x-layouts.app title="Notas — RPG D20" perfil="jogador">

    <x-slot:nav>
        @include('jogador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel', 'route' => 'jogador.painel'],
        ['label' => 'Notas',  'route' => null],
    ]" />

    <h1 class="mb-6 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Notas
    </h1>

    <livewire:notas-index contexto-pagina="jogador" />

</x-layouts.app>
