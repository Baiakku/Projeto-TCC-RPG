@props(['status'])

@php
    $mapa = [
        // campanha
        'ativa'        => ['label' => 'Ativa',        'classes' => 'border-emerald-600/25 bg-emerald-600/10 text-emerald-300'],
        'pausada'      => ['label' => 'Pausada',      'classes' => 'border-gold/25 bg-gold/10 text-gold'],
        'terminada'    => ['label' => 'Terminada',    'classes' => 'border-white/10 bg-white/5 text-parchment/40'],
        // sessão
        'aguardando'   => ['label' => 'Aguardando',   'classes' => 'border-gold/25 bg-gold/10 text-gold'],
        'em_andamento' => ['label' => 'Em andamento', 'classes' => 'border-emerald-600/25 bg-emerald-600/10 text-emerald-300'],
        'encerrado'    => ['label' => 'Encerrada',    'classes' => 'border-white/10 bg-white/5 text-parchment/40'],
    ];

    $info = $mapa[$status] ?? ['label' => ucfirst($status), 'classes' => 'border-white/10 bg-white/5 text-parchment/40'];
@endphp

<span {{ $attributes->merge(['class' => 'rounded-full border px-3 py-1 font-heading text-[.6rem] uppercase tracking-wider '.$info['classes']]) }}>
    {{ $info['label'] }}
</span>
