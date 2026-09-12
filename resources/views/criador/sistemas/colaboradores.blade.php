<x-layouts.app title="Colaboradores — {{ $sistema->nome }}" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',       'route' => 'criador.painel'],
        ['label' => 'Sistemas',     'route' => 'criador.sistemas.index'],
        ['label' => $sistema->nome, 'route' => 'criador.sistemas.edit', 'params' => $sistema],
        ['label' => 'Colaboradores', 'route' => null],
    ]" />

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif
    @if (session('erro'))
        <x-alert type="error">{{ session('erro') }}</x-alert>
    @endif

    <h1 class="mb-2 bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Colaboradores
    </h1>
    <p class="mb-7 text-parchment/40">
        Colaboradores podem criar e editar módulos, campos e itens de catálogo neste sistema junto com você.
    </p>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[1fr_280px]">

        {{-- lista de colaboradores --}}
        <div class="rounded border border-accent/20 bg-ink/60 p-6 backdrop-blur-sm">
            <div class="mb-4 font-heading text-[.75rem] uppercase tracking-[.2em] text-accent/50">
                {{ $colaboradores->count() }} {{ $colaboradores->count() === 1 ? 'colaborador' : 'colaboradores' }}
            </div>

            @if ($colaboradores->isEmpty())
                <p class="py-6 text-center text-[.9rem] italic text-parchment/30">
                    Ninguém colabora nesse sistema ainda. Compartilhe o código ao lado com outro criador.
                </p>
            @else
                <ul class="flex flex-col divide-y divide-white/5">
                    @foreach ($colaboradores as $colaborador)
                        <li class="flex items-center justify-between py-3">
                            <span class="text-parchment/80">{{ $colaborador->user->name ?? 'Desconhecido' }}</span>
                            <form method="POST" action="{{ route('criador.sistemas.colaboradores.remover', [$sistema, $colaborador]) }}"
                                  onsubmit="return confirm('Remover {{ addslashes($colaborador->user->name ?? '') }} como colaborador?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                    class="rounded border border-ember/40 px-3 py-1.5 font-heading text-[.62rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10">
                                    Remover
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- código de convite --}}
        <div class="flex flex-col gap-5">
            <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
                <div class="mb-3 font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                    Código de Colaboração
                </div>
                <p class="mb-3 text-[.8rem] text-parchment/40">
                    Compartilhe esse código com outro criador. Ele usa a tela "Meus Sistemas" para entrar como colaborador.
                </p>
                <div class="rounded border border-accent/30 bg-white/[.04] px-4 py-3 text-center font-heading text-lg tracking-[.3em] text-accent">
                    {{ $sistema->codigo_colaboracao }}
                </div>
            </div>

            <a href="{{ route('criador.sistemas.edit', $sistema) }}"
               class="block rounded border border-white/15 px-4 py-2 text-center font-heading text-[.68rem] uppercase tracking-wider text-parchment/50 no-underline transition-colors hover:text-parchment">
                ← Voltar ao Sistema
            </a>
        </div>
    </div>

</x-layouts.app>
