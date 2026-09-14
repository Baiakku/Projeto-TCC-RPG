{{--
    Gêmea da resources/views/criador/conteudos/campo-input.blade.php, mas
    com wire:model em vez de name="campos[...]" -- a versão do Criador é um
    <form> comum (POST tradicional); aqui é tudo Livewire reativo, então
    precisa ligar direto em $valoresCampos.{id} do componente.
    Recebe $campo. Espera $valoresCampos, $opcoesReferenciaPorCampo,
    $valoresFormulaCalculados, $errosFormula e $orcamentoInfoPorCampo no
    escopo (variáveis da view pai, @include herda automaticamente).
--}}
@php
    // 3.00 -> "3", 3.50 -> "3.5" -- usado em todo valor calculado exibido
    // nesta tela (fórmula e custo de orçamento).
    $fmtNum = fn ($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
@endphp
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
                {{ $fmtNum($valoresFormulaCalculados[$campo->id] ?? 0) }}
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
                    sugestão calculada: {{ $fmtNum($valoresFormulaCalculados[$campo->id] ?? 0) }}
                </p>
            @endif
        @endif

    @elseif ($campo->tipo === 'dado')
        <input type="text" wire:model="valoresCampos.{{ $campo->id }}" placeholder="ex: 1d6+2 ou 8d10>=6 (pool de sucessos)"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none">

    @elseif ($campo->tipo === 'referencia' && $campo->multiplo && $campo->quantificavel)
        {{-- input de quantidade por item, em vez de checkbox+quantidade
             separados -- menos estado inválido possível (não tem como
             ficar "marcado mas com 0"). Vazio/0 = não tem o item; qualquer
             positivo = tem essa quantidade. Mutuamente exclusivo com
             modo=orcamento (ver CamposManager::validarQuantificavel()). --}}
        @php $opcoesReferencia = $opcoesReferenciaPorCampo[$campo->id] ?? collect(); @endphp
        <div class="flex flex-col gap-2">
            @forelse ($opcoesReferencia as $opcao)
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[.85rem] text-parchment/80">{{ $opcao->nome }}</span>
                    <input type="number" min="0" step="1" placeholder="0"
                        wire:model="valoresCampos.{{ $campo->id }}.{{ $opcao->id }}"
                        class="w-20 rounded border border-accent/25 bg-white/[.04] px-2 py-1 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                </div>
            @empty
                <p class="text-[.7rem] italic text-parchment/25">Nenhum item público em "{{ $campo->referenciaModulo?->nome }}" ainda.</p>
            @endforelse
        </div>

    @elseif ($campo->tipo === 'referencia' && $campo->modo === 'orcamento')
        {{-- sempre multiplo=true (garantido por CamposManager::
             validarModoOrcamento()) -- mesmo <select multiple> de um
             campo referencia comum, só que com o custo de cada item ao
             lado do nome e um contador de "quanto já gastei" embaixo.
             wire:model.live (não o "wire:model" deferido de todo resto
             desta tela) de propósito -- sem isso o contador de pontos só
             atualizaria no próximo save, não a cada escolha. --}}
        @php
            $opcoesReferencia = $opcoesReferenciaPorCampo[$campo->id] ?? collect();
            $infoOrcamento = $orcamentoInfoPorCampo[$campo->id] ?? ['custosPorItem' => collect(), 'gasto' => 0, 'maximo' => 0];
            $estourouOrcamento = $infoOrcamento['gasto'] > $infoOrcamento['maximo'];
        @endphp
        <select wire:model.live="valoresCampos.{{ $campo->id }}" multiple size="{{ min(6, max(3, $opcoesReferencia->count())) }}"
            class="w-full rounded border bg-white/[.04] px-3 py-2 text-[.88rem] text-parchment focus:outline-none {{ $estourouOrcamento ? 'border-ember/60 focus:border-ember/70' : 'border-accent/25 focus:border-accent/50' }}">
            @foreach ($opcoesReferencia as $opcao)
                <option value="{{ $opcao->id }}" class="bg-ink">{{ $opcao->nome }} ({{ $fmtNum($infoOrcamento['custosPorItem'][$opcao->id] ?? 0) }} pts)</option>
            @endforeach
        </select>
        <p class="mt-1 text-[.75rem] {{ $estourouOrcamento ? 'text-ember' : 'text-parchment/40' }}">
            {{ $fmtNum($infoOrcamento['gasto']) }} / {{ $infoOrcamento['maximo'] }} pontos usados
            @if ($estourouOrcamento)
                -- estourou o orçamento, desmarque algo antes de salvar
            @endif
        </p>
        @error("valoresCampos.{$campo->id}") <p class="mt-1 text-[.75rem] text-ember">{{ $message }}</p> @enderror
        @if ($opcoesReferencia->isEmpty())
            <p class="mt-1 text-[.7rem] italic text-parchment/25">Nenhum item público em "{{ $campo->referenciaModulo?->nome }}" ainda.</p>
        @endif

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

    @if ($campo->tipo === 'numero' && $campo->rastreia_atual)
        {{-- "atual" é independente de modo (livre ou fórmula) -- fica FORA
             do if/elseif de cima de propósito, pra valer tanto pro numero
             travado quanto pro destravado/livre (são ramos mutuamente
             exclusivos ali, mas rastreia_atual não é exclusivo de nenhum
             deles). "máximo" é o que já apareceu acima (travado/
             destravado/digitado); o atual é gasto/recuperado na sessão. --}}
        @php
            $maximo = ($campo->modo === 'formula' && $campo->formula_travada)
                ? ($valoresFormulaCalculados[$campo->id] ?? null)
                : ($valoresCampos[$campo->id] ?? null);
            $atual = $valoresAtuais[$campo->id] ?? $maximo;
            $acimaDoMaximo = is_numeric($maximo) && is_numeric($atual) && (float) $atual > (float) $maximo;
        @endphp
        <div class="mt-2 rounded border border-accent/15 bg-white/[.02] p-2">
            <div class="mb-1 flex items-center justify-between text-[.65rem] uppercase tracking-wider text-parchment/40">
                <span>Atual{{ is_numeric($maximo) ? ' / '.$fmtNum($maximo) : '' }}</span>
                <button type="button" wire:click="restaurarAtualParaMaximo({{ $campo->id }})" class="underline decoration-dotted hover:text-parchment/70">restaurar ao máximo</button>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" wire:click="ajustarAtual({{ $campo->id }}, -1)" class="rounded border border-accent/25 px-2 py-1 text-parchment/70 hover:text-parchment">-1</button>
                <span class="min-w-[2.5rem] text-center {{ $acimaDoMaximo ? 'text-ember' : 'text-parchment' }}">{{ $fmtNum((float) ($atual ?? 0)) }}</span>
                <button type="button" wire:click="ajustarAtual({{ $campo->id }}, 1)" class="rounded border border-accent/25 px-2 py-1 text-parchment/70 hover:text-parchment">+1</button>
                <input type="number" step="any" wire:model.defer="valoresAtuais.{{ $campo->id }}"
                    class="w-20 rounded border border-accent/25 bg-white/[.04] px-2 py-1 text-[.85rem] text-parchment focus:border-accent/50 focus:outline-none">
                <button type="button" wire:click="definirAtual({{ $campo->id }})" class="rounded border border-accent/25 px-2 py-1 text-[.75rem] text-parchment/70 hover:text-parchment">Definir</button>
            </div>
            @if ($acimaDoMaximo)
                <p class="mt-1 text-[.7rem] text-ember">Atual acima do máximo (o máximo diminuiu depois -- nada foi apagado).</p>
            @endif
        </div>
    @endif
</div>
