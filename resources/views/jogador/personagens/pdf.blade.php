<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    /* dompdf: CSS simples de propósito (tabela, sem grid/flexbox) --
       ver FichaController::pdf() sobre a decisão de um layout linear
       em vez de replicar o editor visual arrastável. */
    body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #222; }
    h1 { font-size: 20px; margin: 0; }
    .sub { color: #666; font-size: 11px; margin-top: 2px; }
    .cabecalho { width: 100%; margin-bottom: 14px; }
    .cabecalho td { vertical-align: middle; }
    .foto { width: 64px; height: 64px; border: 1px solid #999; }
    .secao { margin-top: 16px; page-break-inside: avoid; }
    .secao-titulo { font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px;
        border-bottom: 1px solid #999; padding-bottom: 3px; margin-bottom: 6px; color: #444; }
    table.campos { width: 100%; border-collapse: collapse; }
    table.campos td { border: 1px solid #ccc; padding: 4px 6px; vertical-align: top; }
    table.campos td.nome { width: 40%; color: #555; }
    table.campos td.valor { font-weight: bold; }
    .item-catalogo { border: 1px solid #ccc; padding: 6px 8px; margin-bottom: 6px; }
    .item-catalogo .nome { font-weight: bold; }
    .item-catalogo .descricao { color: #444; margin-top: 2px; }
    .item-catalogo .detalhe { margin-top: 3px; color: #555; }
    .item-catalogo .detalhe b { color: #222; }
</style>
</head>
<body>

    <table class="cabecalho">
        <tr>
            @if ($ficha->imagem)
                <td style="width: 70px;"><img class="foto" src="{{ public_path('storage/'.$ficha->imagem) }}"></td>
            @endif
            <td>
                <h1>{{ $ficha->nome }}</h1>
                <div class="sub">{{ $ficha->sistema->nome }}</div>
            </td>
        </tr>
    </table>

    @foreach ($modulosFicha as $modulo)
        @continue($modulo->campos->isEmpty())
        <div class="secao">
            <div class="secao-titulo">{{ $modulo->nome }}</div>
            <table class="campos">
                @foreach ($modulo->campos as $campo)
                    <tr>
                        <td class="nome">{{ $campo->nome }}</td>
                        <td class="valor">{{ $valores[$campo->id] ?? '—' }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach

    @foreach ($modulosCatalogo as $modulo)
        @php $escolhidos = $conteudosEscolhidosPorModulo[$modulo->id] ?? collect(); @endphp
        @continue($escolhidos->isEmpty())
        <div class="secao">
            <div class="secao-titulo">{{ $modulo->nome }}</div>
            @foreach ($escolhidos as $conteudo)
                <div class="item-catalogo">
                    <div class="nome">{{ $conteudo->nome }}</div>
                    @if ($conteudo->descricao)
                        <div class="descricao">{{ $conteudo->descricao }}</div>
                    @endif
                    @foreach ($modulo->campos as $campo)
                        @php $valorCampo = $conteudo->data_json[$campo->id] ?? null; @endphp
                        @continue($valorCampo === null || $valorCampo === '')
                        <div class="detalhe"><b>{{ $campo->nome }}:</b>
                            @if ($campo->tipo === 'booleano')
                                {{ $valorCampo ? 'Sim' : 'Não' }}
                            @elseif ($campo->tipo === 'referencia')
                                @php
                                    $ids = array_filter((array) $valorCampo);
                                    $nomes = $ids ? \App\Models\ModuloConteudo::whereIn('id', $ids)->pluck('nome') : collect();
                                @endphp
                                {{ $nomes->implode(', ') ?: '—' }}
                            @else
                                {{ $valorCampo }}
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endforeach

</body>
</html>
