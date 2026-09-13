{{--
    Recebe $campo (o Campo do módulo) e $valorAtual (valor já salvo, se for edição).
    Reaproveitado por create.blade.php e edit.blade.php -- assim a lógica de "que
    input mostrar pra cada tipo" existe em um lugar só.
--}}
@php
    $valor = old("campos.{$campo->id}", $valorAtual ?? null);
@endphp

<div>
    <label class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
        {{ $campo->nome }}
        @if ($campo->necessario)
            <span class="text-ember">*</span>
        @endif
    </label>

    @if ($campo->tipo === 'booleano')
        <label class="flex w-fit cursor-pointer items-center gap-3">
            <span class="relative">
                <input type="checkbox" name="campos[{{ $campo->id }}]" value="1" class="peer sr-only" {{ $valor ? 'checked' : '' }}>
                <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-accent/60"></span>
                <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5"></span>
            </span>
        </label>

    @elseif ($campo->tipo === 'lista')
        <select name="campos[{{ $campo->id }}]"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
            <option value="" class="bg-ink">Selecione...</option>
            @foreach (($campo->opcoes_json ?? []) as $opcao)
                <option value="{{ $opcao }}" class="bg-ink" {{ (string) $valor === (string) $opcao ? 'selected' : '' }}>
                    {{ $opcao }}
                </option>
            @endforeach
        </select>

    @elseif ($campo->tipo === 'numero' && $campo->modo === 'formula')
        {{-- calculado no servidor ao salvar (ver ConteudoController::
             calcularCamposFormula()) -- sem "name", não é postado, nem dá
             pra digitar por cima (diferente da ficha, aqui não existe
             "destravado": ninguém preenche item de catálogo como jogador). --}}
        <p class="w-full rounded border border-lore/25 bg-lore/10 px-3.5 py-2.5 text-parchment"
            title="{{ $campo->formula }}">
            {{ $valorAtual !== null ? rtrim(rtrim(number_format((float) $valorAtual, 2, '.', ''), '0'), '.') : 'Calculado ao salvar' }}
        </p>

    @elseif ($campo->tipo === 'numero' && $campo->modo === 'tabela')
        {{-- tabela nível=>valor -- ex: espaços de magia por nível de uma
             Classe. Digitado como texto simples "nível:valor, ..."
             (mesmo espírito minimalista da lista de opções de tipo=lista),
             parseado no servidor (ver App\Support\TabelaPorNivel e
             ConteudoController::montarDataJson()). --}}
        @php
            $valorTabela = old("campos.{$campo->id}", \App\Support\TabelaPorNivel::formatar($valorAtual ?? []));
        @endphp
        <input type="text" name="campos[{{ $campo->id }}]" value="{{ $valorTabela }}" placeholder="ex: 1:2, 3:3, 5:4"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 font-mono text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
        <p class="mt-1 text-[.72rem] italic text-parchment/30">Nível:valor separados por vírgula -- segura o valor até o próximo nível definido (não precisa preencher todo nível).</p>

    @elseif ($campo->tipo === 'numero')
        <input type="number" step="any" name="campos[{{ $campo->id }}]" value="{{ $valor }}"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">

    @elseif ($campo->tipo === 'dado')
        <input type="text" name="campos[{{ $campo->id }}]" value="{{ $valor }}" placeholder="ex: 1d6+2"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">

    @elseif ($campo->tipo === 'referencia')
        @php
            $opcoesReferencia = $campo->referenciaModulo?->conteudos()->orderBy('nome')->get(['id', 'nome']) ?? collect();
            $valoresSelecionados = array_map('strval', (array) $valor);
        @endphp
        @if ($campo->multiplo)
            <select name="campos[{{ $campo->id }}][]" multiple size="{{ min(6, max(3, $opcoesReferencia->count())) }}"
                class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
                @foreach ($opcoesReferencia as $opcao)
                    <option value="{{ $opcao->id }}" class="bg-ink" {{ in_array((string) $opcao->id, $valoresSelecionados, true) ? 'selected' : '' }}>
                        {{ $opcao->nome }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-[.72rem] italic text-parchment/30">Segure Ctrl (ou Cmd) pra selecionar mais de um.</p>
        @else
            <select name="campos[{{ $campo->id }}]"
                class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
                <option value="" class="bg-ink">Selecione...</option>
                @foreach ($opcoesReferencia as $opcao)
                    <option value="{{ $opcao->id }}" class="bg-ink" {{ (string) $valor === (string) $opcao->id ? 'selected' : '' }}>
                        {{ $opcao->nome }}
                    </option>
                @endforeach
            </select>
        @endif
        @if ($opcoesReferencia->isEmpty())
            <p class="mt-1 text-[.72rem] italic text-parchment/30">O módulo "{{ $campo->referenciaModulo?->nome }}" ainda não tem nenhum item cadastrado.</p>
        @endif

    @else {{-- texto --}}
        <input type="text" name="campos[{{ $campo->id }}]" value="{{ $valor }}"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
    @endif
</div>
