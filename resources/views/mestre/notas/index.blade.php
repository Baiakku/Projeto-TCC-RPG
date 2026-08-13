<x-layouts.app title="Notas — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel', 'route' => 'mestre.painel'],
        ['label' => 'Notas',  'route' => null],
    ]" />

    <h1 class="mb-6 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Notas
    </h1>

    <livewire:notas-index contexto-pagina="mestre" />

</x-layouts.app>
