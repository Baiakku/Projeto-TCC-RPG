{{-- Versão "somente leitura" do _campo-input, usada na tela de Ver (show.blade.php) --}}
@php
    $valor = $conteudo->data_json[$campo->id] ?? null;
@endphp

<div class="border-b border-white/5 py-2.5 last:border-0">
    <div class="text-[.72rem] uppercase tracking-wider text-parchment/35">{{ $campo->nome }}</div>
    <div class="mt-0.5 text-[.95rem] text-parchment/80">
        @if ($campo->tipo === 'booleano')
            <span class="{{ $valor ? 'text-emerald-300' : 'text-parchment/30' }}">{{ $valor ? 'Sim' : 'Não' }}</span>
        @elseif ($campo->tipo === 'numero' && $campo->modo === 'tabela')
            @php $tabelaFormatada = \App\Support\TabelaPorNivel::formatar((array) $valor); @endphp
            @if ($tabelaFormatada === '')
                <span class="italic text-parchment/25">— não preenchido —</span>
            @else
                <span class="font-mono">{{ $tabelaFormatada }}</span>
            @endif
        @elseif ($campo->tipo === 'referencia')
            @php
                $idsReferenciados = array_filter((array) $valor);
                $nomesReferenciados = $idsReferenciados
                    ? \App\Models\ModuloConteudo::whereIn('id', $idsReferenciados)->pluck('nome')
                    : collect();
            @endphp
            @if ($nomesReferenciados->isEmpty())
                <span class="italic text-parchment/25">— não preenchido —</span>
            @else
                {{ $nomesReferenciados->implode(', ') }}
            @endif
        @elseif ($valor === null || $valor === '')
            <span class="italic text-parchment/25">— não preenchido —</span>
        @else
            {{ $valor }}
        @endif
    </div>
</div>
