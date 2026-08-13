<x-layouts.app title="Painel do Criador — RPG D20" perfil="criador">

    <x-slot:nav>
        @include('criador.nav')
    </x-slot:nav>

    @if (session('success'))
        <x-alert type="success">{{ session('success') }}</x-alert>
    @endif

    {{-- cabeçalho --}}
    <div class="mb-9 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="bg-gradient-to-br from-[rgb(var(--accent-light))] to-accent bg-clip-text font-heading text-2xl tracking-wide text-transparent">
                Forjador de Mundos
            </h1>
            <p class="mt-1 italic text-parchment/40">O que você cria hoje?</p>
        </div>
        <div class="flex flex-wrap gap-2.5">
            {{-- ainda sem tela de explorar a comunidade / criar sistema -- placeholders --}}
            <x-btn-outline href="{{ route('criador.sistemas.explorar') }}">Explorar Comunidade</x-btn-outline>
            <x-btn-primary href="{{ route('criador.sistemas.create') }}">+ Novo Sistema</x-btn-primary>
        </div>
    </div>

    {{-- stats --}}
    <div class="mb-9 grid grid-cols-[repeat(auto-fit,minmax(150px,1fr))] gap-4">
        <x-stat-card :value="$totalSistemas" label="Sistemas Criados" />
        <x-stat-card :value="$totalModulos" label="Módulos Definidos" />
        <x-stat-card :value="$totalItens" label="Itens no Catálogo" />
        <x-stat-card :value="$totalUsosComunidade" label="Usos pela Comunidade" />
    </div>

    {{-- meus sistemas --}}
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.25em] text-accent/50">
        Meus Sistemas
        <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
    </div>

    <div class="mb-9 grid grid-cols-[repeat(auto-fill,minmax(240px,1fr))] gap-4">
        @foreach ($sistemas as $sistema)
            <a href="{{ route('criador.sistemas.edit', $sistema) }}"
               class="group relative overflow-hidden rounded border border-accent/15 bg-ink/70 p-5 no-underline transition-all hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-[0_10px_36px_rgb(var(--accent)/0.12)]">
                <span class="pointer-events-none absolute left-1.5 top-1.5 h-3 w-3 border-l border-t border-accent/25 opacity-0 transition-opacity group-hover:opacity-100"></span>
                <span class="pointer-events-none absolute bottom-1.5 right-1.5 h-3 w-3 border-b border-r border-accent/25 opacity-0 transition-opacity group-hover:opacity-100"></span>

                <div class="mb-3 flex items-center gap-3">
                    <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded border border-accent/25 bg-accent/10">
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" stroke="#6B9FD4" stroke-width="1.4">
                            <rect x="2" y="4" width="16" height="12" rx="1"/><path d="M2 8h16"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="truncate font-heading text-[.95rem] text-parchment">{{ $sistema->nome }}</div>
                        <div class="truncate text-[.78rem] italic text-parchment/35">
                            {{ $sistema->sistemaBase?->nome ? "Baseado em: {$sistema->sistemaBase->nome}" : 'Sistema original' }}
                        </div>
                    </div>
                </div>

                @if ($sistema->modulos->isNotEmpty())
                    <div class="mb-3 flex flex-wrap gap-1.5">
                        @foreach ($sistema->modulos->take(5) as $modulo)
                            <span class="rounded-full border border-accent/20 bg-accent/10 px-2.5 py-0.5 font-heading text-[.56rem] uppercase tracking-wider text-accent/80">
                                {{ $modulo->nome }}
                            </span>
                        @endforeach
                    </div>
                @endif

                <div class="flex items-center justify-between text-[.8rem] text-parchment/35">
                    <span>{{ $sistema->conteudos_count }} {{ Str::plural('item', $sistema->conteudos_count) }} · {{ $sistema->modulos_count }} {{ Str::plural('módulo', $sistema->modulos_count) }}</span>
                    <span @class([
                        'rounded-full border px-2.5 py-0.5 font-heading text-[.58rem] uppercase tracking-wider',
                        'border-emerald-600/25 bg-emerald-600/10 text-emerald-300' => $sistema->publico,
                        'border-accent/20 bg-accent/[.06] text-accent/70' => ! $sistema->publico,
                    ])>
                        {{ $sistema->publico ? 'Público' : 'Privado' }}
                    </span>
                </div>
            </a>
        @endforeach

        {{-- card de "novo sistema" -- placeholder, sem create() ainda --}}
        <a href="{{ route('criador.sistemas.create') }}"
           class="flex min-h-[140px] flex-col items-center justify-center gap-2 rounded border border-dashed border-accent/20 text-accent/30 no-underline transition-colors hover:border-accent/40 hover:text-accent/50">
            <span class="text-3xl leading-none">+</span>
            <span class="font-heading text-[.75rem] uppercase tracking-wider">Novo Sistema</span>
        </a>
    </div>

    {{-- módulos recentes --}}
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.25em] text-accent/50">
        Módulos Recentes
        <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
    </div>

    <div class="mb-9 flex flex-col gap-2.5">
        @forelse ($modulosRecentes as $modulo)
            <div class="flex items-center gap-4 rounded border border-accent/15 bg-ink/65 px-5 py-3.5 transition-colors hover:border-accent/30">
                <span class="h-2 w-2 flex-shrink-0 rounded-full bg-accent shadow-[0_0_8px_rgb(var(--accent)/0.5)]"></span>
                <div class="min-w-0 flex-1">
                    <div class="truncate font-heading text-[.88rem] text-parchment">
                        {{ $modulo->nome }} — {{ $modulo->sistema->nome }}
                    </div>
                    <div class="text-[.8rem] text-parchment/35">
                        Editado {{ $modulo->updated_at->diffForHumans() }} · {{ $modulo->campos_count }} {{ Str::plural('campo', $modulo->campos_count) }} definido{{ $modulo->campos_count != 1 ? 's' : '' }}
                    </div>
                </div>
                <div class="flex-shrink-0 font-heading text-[.65rem] uppercase tracking-wider text-accent/70">
                    {{ $modulo->conteudos_count }} {{ Str::plural('item', $modulo->conteudos_count) }}
                </div>
                <a href="{{ route('criador.sistemas.modulos.edit', [$modulo->sistema, $modulo]) }}" class="flex-shrink-0 rounded border border-accent/40 px-3 py-1 font-heading text-[.6rem] uppercase tracking-wider text-accent no-underline transition-colors hover:bg-accent/10">
                    Editar
                </a>
            </div>
        @empty
            <div class="rounded border border-dashed border-parchment/10 p-6 text-center italic text-parchment/30">
                Nenhum módulo criado ainda. Crie um sistema pra começar a definir classes, raças, itens...
            </div>
        @endforelse
    </div>

    {{-- comunidade --}}
    <div class="mb-4 flex items-center gap-3 font-heading text-[.75rem] uppercase tracking-[.25em] text-accent/50">
        Comunidade
        <span class="h-px flex-1 bg-gradient-to-r from-accent/20 to-transparent"></span>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <a href="{{ route('criador.sistemas.explorar') }}" class="flex items-center gap-3.5 rounded border border-accent/15 bg-ink/65 p-4 no-underline transition-colors hover:border-accent/30">
            <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded bg-accent/10">
                <svg class="h-[18px] w-[18px]" viewBox="0 0 18 18" fill="none" stroke="#6B9FD4" stroke-width="1.4"><path d="M9 2l2 5h5l-4 3 1.5 5L9 12l-4.5 3L6 10 2 7h5z"/></svg>
            </div>
            <div>
                <div class="font-heading text-[.88rem] text-parchment">Sistemas em Destaque</div>
                <div class="text-[.8rem] text-parchment/40">Veja o que a comunidade criou</div>
            </div>
        </a>
        <a href="#" class="flex items-center gap-3.5 rounded border border-accent/15 bg-ink/65 p-4 no-underline transition-colors hover:border-accent/30">
            <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded bg-accent/10">
                <svg class="h-[18px] w-[18px]" viewBox="0 0 18 18" fill="none" stroke="#6B9FD4" stroke-width="1.4"><path d="M3 9h12M9 3v12"/></svg>
            </div>
            <div>
                <div class="font-heading text-[.88rem] text-parchment">Contribuir com Item</div>
                <div class="text-[.8rem] text-parchment/40">Adicione ao catálogo público</div>
            </div>
        </a>
        <a href="#" class="flex items-center gap-3.5 rounded border border-accent/15 bg-ink/65 p-4 no-underline transition-colors hover:border-accent/30">
            <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded bg-accent/10">
                <svg class="h-[18px] w-[18px]" viewBox="0 0 18 18" fill="none" stroke="#6B9FD4" stroke-width="1.4"><path d="M4 9a5 5 0 0110 0"/><path d="M2 12h14M6 15h6"/></svg>
            </div>
            <div>
                <div class="font-heading text-[.88rem] text-parchment">Itens Salvos</div>
                <div class="text-[.8rem] text-parchment/40">Conteúdo da comunidade que você usa</div>
            </div>
        </a>
        <a href="#" class="flex items-center gap-3.5 rounded border border-accent/15 bg-ink/65 p-4 no-underline transition-colors hover:border-accent/30">
            <div class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded bg-accent/10">
                <svg class="h-[18px] w-[18px]" viewBox="0 0 18 18" fill="none" stroke="#6B9FD4" stroke-width="1.4"><circle cx="9" cy="9" r="6"/><path d="M9 6v4M9 13h.01"/></svg>
            </div>
            <div>
                <div class="font-heading text-[.88rem] text-parchment">Suas Estatísticas</div>
                <div class="text-[.8rem] text-parchment/40">{{ $totalUsosComunidade }} {{ Str::plural('uso', $totalUsosComunidade) }} dos seus sistemas</div>
            </div>
        </a>
    </div>

</x-layouts.app>
