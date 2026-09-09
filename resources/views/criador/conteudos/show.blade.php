<x-layouts.app title="{{ $conteudo->nome }}" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',        'route' => 'criador.painel'],
        ['label' => 'Sistemas',      'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome,  'route' => 'criador.sistemas.edit', 'params' => $sistema],
        ['label' => 'Módulos',       'route' => 'criador.sistemas.modulos.index', 'params' => $sistema],
        ['label' => $modulo->nome,   'route' => 'criador.sistemas.modulos.conteudos.index', 'params' => [$sistema, $modulo]],
        ['label' => $conteudo->nome, 'route' => null],
    ]" />

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    @php
        $visLabels = ['privado' => 'Privado', 'campanha' => 'Campanha', 'publico' => 'Público'];
        $visCores  = [
            'privado'  => 'border-white/15 bg-white/5 text-parchment/50',
            'campanha' => 'border-sky-500/25 bg-sky-500/10 text-sky-300',
            'publico'  => 'border-emerald-500/25 bg-emerald-500/10 text-emerald-300',
        ];
    @endphp

    <div class="relative mb-6 overflow-hidden rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm">
        <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-[rgb(var(--accent-light))]/40"></span>
        <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-[rgb(var(--accent-light))]/40"></span>

        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="mb-2 flex items-center gap-3">
                    <h1 class="font-heading text-2xl text-parchment">{{ $conteudo->nome }}</h1>
                    <span class="rounded-full border px-2.5 py-0.5 font-heading text-[.65rem] uppercase tracking-wider {{ $visCores[$conteudo->visibilidade] }}">
                        {{ $visLabels[$conteudo->visibilidade] }}
                    </span>
                </div>
                <p class="text-parchment/40">
                    {{ $modulo->nome }} · {{ $sistema->nome }}
                </p>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('criador.sistemas.modulos.conteudos.edit', [$sistema, $modulo, $conteudo]) }}"
                   class="rounded border border-white/15 px-4 py-2 font-heading text-[.68rem] uppercase tracking-wider text-parchment/60 no-underline transition-colors hover:text-parchment">
                    Editar
                </a>
                <button type="button" x-data="{}"
                    @click="$dispatch('confirm-delete', {
                        action: '{{ route('criador.sistemas.modulos.conteudos.destroy', [$sistema, $modulo, $conteudo]) }}',
                        nome: '{{ addslashes($conteudo->nome) }}'
                    })"
                    class="rounded border border-ember/40 px-4 py-2 font-heading text-[.68rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                    Excluir
                </button>
            </div>
        </div>

        @if ($conteudo->descricao)
            <p class="mt-5 max-w-2xl leading-relaxed text-parchment/55">{{ $conteudo->descricao }}</p>
        @endif

        <div class="mt-5 border-t border-white/5 pt-4 text-[.8rem] text-parchment/30">
            Criado por {{ $conteudo->criador->user->name ?? 'Desconhecido' }} · {{ $conteudo->created_at->diffForHumans() }}
        </div>
    </div>

    @if ($conteudo->prerequisitos->isNotEmpty())
        <div class="mb-6 rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm">
            <div class="mb-3 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
                Pré-requisitos
                <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
            </div>
            <ul class="flex flex-col gap-1.5">
                @foreach ($conteudo->prerequisitos as $p)
                    <li class="text-[.9rem] text-parchment/60">
                        @if ($p->tipo === 'item' && $p->itemPrerequisito)
                            <a href="{{ route('criador.sistemas.modulos.conteudos.show', [$sistema, $modulo, $p->itemPrerequisito]) }}" class="text-accent no-underline hover:text-[rgb(var(--accent-light))]">{{ $p->itemPrerequisito->nome }}</a>
                        @else
                            {{ $p->descricaoFormatada() }}
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($campos->isNotEmpty())
        <div class="rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm">
            <div class="mb-2 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
                Atributos
                <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
            </div>
            @foreach ($campos as $campo)
                @include('criador.conteudos._campo-valor', ['campo' => $campo])
            @endforeach
        </div>
    @endif

    <x-modal-confirm title="Excluir Item" confirm-label="Sim, excluir">
        Tem certeza que deseja excluir <strong class="text-parchment" x-text="nome"></strong>?
    </x-modal-confirm>

</x-layouts.app>