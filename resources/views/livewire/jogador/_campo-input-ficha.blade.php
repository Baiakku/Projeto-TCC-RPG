{{--
    Gêmea da resources/views/criador/conteudos/campo-input.blade.php, mas
    com wire:model em vez de name="campos[...]" -- a versão do Criador é um
    <form> comum (POST tradicional); aqui é tudo Livewire reativo, então
    precisa ligar direto em $valoresCampos.{id} do componente.
    Recebe $campo. Espera $valoresCampos, $opcoesReferenciaPorCampo,
    $valoresFormulaCalculados e $errosFormula no escopo (variáveis da view
    pai, @include herda automaticamente).
--}}
<div>
    <label class="mb-1 block font-heading text-[.65rem] uppercase tracking-wider text-parchment/50">
        {{ $campo->nome }}
        @if ($campo->necessario)
            <span class="text-ember">*</span>
        @endif
    </label>

    @if ($campo->tipo === 'booleano')
        <label class="flex w-fit cursor-pointer items-center gap-3">
            <span class="relative">
                <input type="checkbox" wire:model="valoresCampos.{{ $campo->id }}" class="peer sr-only">
                <span class="block h-6 w-11 rounded-full bg-white/10 transition-colors peer-checked:bg-accent/60"></span>
                <span class="absolute left-1 top-1 h-4 w-4 rounded-full bg-parchment/70 transition-transform peer-checked:translate-x-5"></span>
            </span>
        </label>

    @elseif ($campo->tipo === 'lista')
        <select wire:model="valoresCampos.{{ $campo->id }}"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">
            <option value="" class="bg-ink">--</option>
            @foreach (($campo->opcoes_json ?? []) as $opcao)
                <option value="{{ $opcao }}" class="bg-ink">{{ $opcao }}</option>
            @endforeach
        </select>

    @elseif ($campo->tipo === 'numero' && $campo->modo === 'formula' && $campo->formula_travada)
        {{-- travado: só leitura, sempre o valor calculado (ou o erro, se a
             fórmula desse Criador estiver quebrada -- não trava a ficha
             inteira, só esse campo mostra o aviso). --}}
        @if (isset($errosFormula[$campo->id]))
            <p class="w-full rounded border border-ember/30 bg-ember/10 px-3 py-2 text-[.8rem] text-ember" title="{{ $errosFormula[$campo->id] }}">
                Erro na fórmula
            </p>
        @else
            <p class="w-full rounded border border-lore/25 bg-lore/10 px-3 py-2 text-[.88rem] text-lore">
                {{ rtrim(rtrim(number_format($valoresFormulaCalculados[$campo->id] ?? 0, 2, '.', ''), '0'), '.') }}
            </p>
        @endif

    @elseif ($campo->tipo === 'numero')
        <input type="number" step="any" wire:model="valoresCampos.{{ $campo->id }}"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">
        @if ($campo->modo === 'formula')
            {{-- destravado: o jogador digita normalmente (input acima), a
                 fórmula aparece só como sugestão -- ele decide se usa. --}}
            @if (isset($errosFormula[$campo->id]))
                <p class="mt-1 text-[.7rem] italic text-ember/70" title="{{ $errosFormula[$campo->id] }}">Erro na fórmula sugerida</p>
            @else
                <p class="mt-1 text-[.7rem] italic text-parchment/30">
                    sugestão calculada: {{ rtrim(rtrim(number_format($valoresFormulaCalculados[$campo->id] ?? 0, 2, '.', ''), '0'), '.') }}
                </p>
            @endif
        @endif

    @elseif ($campo->tipo === 'dado')
        <input type="text" wire:model="valoresCampos.{{ $campo->id }}" placeholder="ex: 1d6+2"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">

    @elseif ($campo->tipo === 'referencia')
        @php $opcoesReferencia = $opcoesReferenciaPorCampo[$campo->id] ?? collect(); @endphp
        @if ($campo->multiplo)
            <select wire:model="valoresCampos.{{ $campo->id }}" multiple size="{{ min(6, max(3, $opcoesReferencia->count())) }}"
                class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">
                @foreach ($opcoesReferencia as $opcao)
                    <option value="{{ $opcao->id }}" class="bg-ink">{{ $opcao->nome }}</option>
                @endforeach
            </select>
        @else
            <select wire:model="valoresCampos.{{ $campo->id }}"
                class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">
                <option value="" class="bg-ink">Selecione...</option>
                @foreach ($opcoesReferencia as $opcao)
                    <option value="{{ $opcao->id }}" class="bg-ink">{{ $opcao->nome }}</option>
                @endforeach
            </select>
        @endif
        @if ($opcoesReferencia->isEmpty())
            <p class="mt-1 text-[.7rem] italic text-parchment/25">Nenhum item público em "{{ $campo->referenciaModulo?->nome }}" ainda.</p>
        @endif

    @else {{-- texto --}}
        <input type="text" wire:model="valoresCampos.{{ $campo->id }}"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:border-accent/50 focus:outline-none">
    @endif
</div>
