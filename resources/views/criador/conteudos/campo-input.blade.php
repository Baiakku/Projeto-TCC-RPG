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

    @elseif ($campo->tipo === 'numero')
        <input type="number" step="any" name="campos[{{ $campo->id }}]" value="{{ $valor }}"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">

    @elseif ($campo->tipo === 'dado')
        <input type="text" name="campos[{{ $campo->id }}]" value="{{ $valor }}" placeholder="ex: 1d6+2"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment placeholder:text-parchment/25 focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">

    @else {{-- texto --}}
        <input type="text" name="campos[{{ $campo->id }}]" value="{{ $valor }}"
            class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10">
    @endif
</div>
