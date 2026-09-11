<x-layouts.app title="{{ $layout->nome }} — Layout" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',    'route' => 'mestre.painel'],
        ['label' => 'Layouts',   'route' => 'mestre.layouts.index'],
        ['label' => $layout->nome, 'route' => null],
    ]" />

    <livewire:mestre.layout-editor :layout="$layout" />

</x-layouts.app>
