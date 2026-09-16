<x-layouts.app title="Editar Campanha — RPG D20" perfil="mestre">

    <x-slot:nav>
        @include('mestre.nav')
    </x-slot:nav>

    <x-breadcrumb :items="[
        ['label' => 'Painel',    'route' => 'mestre.painel'],
        ['label' => 'Campanhas', 'route' => 'mestre.campanhas.index'],
        ['label' => $campanha->nome, 'route' => 'mestre.campanhas.show', 'params' => $campanha],
        ['label' => 'Editar',    'route' => null],
    ]" />

    <h1 class="mb-7 bg-gradient-to-br from-gold-light to-gold bg-clip-text font-heading text-2xl tracking-wide text-transparent">
        Editar Campanha
    </h1>

    @if ($errors->any())
        <x-alert type="error">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $erro)
                    <li>{{ $erro }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    <form
        method="POST" action="{{ route('mestre.campanhas.update', $campanha) }}"
        x-data="{
            nome: {{ Js::from(old('nome', $campanha->nome)) }},
            descricao: {{ Js::from(old('descricao', $campanha->descricao ?? '')) }}
        }"
        class="grid grid-cols-1 gap-6 lg:grid-cols-[1fr_280px]"
    >
        @csrf
        @method('PUT')

        {{-- coluna principal --}}
        <div class="relative overflow-hidden rounded border border-accent/20 bg-ink/60 p-8 backdrop-blur-sm">
            <span class="pointer-events-none absolute left-2 top-2 h-3.5 w-3.5 border-l border-t border-gold/40"></span>
            <span class="pointer-events-none absolute bottom-2 right-2 h-3.5 w-3.5 border-b border-r border-gold/40"></span>

            <div class="flex flex-col gap-6">
                <div>
                    <label for="nome" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Nome da Campanha
                    </label>
                    <input
                        type="text" id="nome" name="nome" x-model="nome" maxlength="150"
                        class="w-full rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10 @error('nome') border-red-500/60 @enderror"
                    >
                    <div class="mt-1 flex justify-between text-[.75rem]">
                        @error('nome') <span class="text-red-400">{{ $message }}</span> @else <span></span> @enderror
                        <span x-text="`${nome.length} / 150`" :class="nome.length > 140 ? 'text-ember' : 'text-parchment/25'"></span>
                    </div>
                </div>

                {{--
                    Sistema não é editável após a criação (mudaria as regras por trás de
                    fichas já vinculadas a essa campanha). Mostramos só como leitura e
                    reenviamos o mesmo valor via input escondido, pra passar na validação
                    "sistema_id required" do controller sem dar chance de trocar.
                --}}
                <div>
                    <label class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Sistema de RPG
                    </label>
                    <div class="flex items-center gap-2 rounded border border-white/10 bg-white/[.02] px-3.5 py-2.5 text-parchment/50">
                        <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="4" width="12" height="9" rx="1"/><path d="M2 7h12"/></svg>
                        {{ $campanha->sistema->nome }}
                        <span class="ml-auto text-[.75rem] italic text-parchment/25">não editável</span>
                    </div>
                    <input type="hidden" name="sistema_id" value="{{ $campanha->sistema_id }}">
                </div>

                <div>
                    <label for="descricao" class="mb-1.5 block font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">
                        Descrição <span class="normal-case tracking-normal text-parchment/25">(opcional)</span>
                    </label>
                    <textarea
                        id="descricao" name="descricao" x-model="descricao" maxlength="2000" rows="5"
                        class="w-full resize-none rounded border border-accent/25 bg-white/[.04] px-3.5 py-2.5 text-parchment focus:border-accent/50 focus:outline-none focus:ring-2 focus:ring-accent/10 @error('descricao') border-red-500/60 @enderror"
                    ></textarea>
                    <div class="mt-1 flex justify-between text-[.75rem]">
                        @error('descricao') <span class="text-red-400">{{ $message }}</span> @else <span></span> @enderror
                        <span x-text="`${descricao.length} / 2000`" :class="descricao.length > 1900 ? 'text-ember' : 'text-parchment/25'"></span>
                    </div>
                </div>

                <div class="mt-2 flex items-center gap-3">
                    <button type="submit"
                        class="rounded border border-accent/50 bg-gradient-to-br from-accent-dark via-accent to-accent-dark px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-[rgb(var(--accent-fg))] transition-all hover:brightness-110 hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)]">
                        Salvar Alterações
                    </button>
                    <a href="{{ route('mestre.campanhas.show', $campanha) }}"
                       class="rounded border border-white/15 px-6 py-2.5 font-heading text-[.7rem] uppercase tracking-[.15em] text-parchment/50 no-underline transition-colors hover:text-parchment">
                        Cancelar
                    </a>
                </div>
            </div>
        </div>

        {{-- coluna lateral --}}
        <div class="flex flex-col gap-5">

            {{-- status --}}
            <div class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm">
                <div class="mb-3 font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Status</div>
                {{--
                    Tailwind não permite montar nomes de classe dinamicamente
                    (ex: "has-[:checked]:border-{{ $cor }}-500" nunca funcionaria --
                    mesmo motivo do <x-role-card>). Como são só 3 opções fixas,
                    cada uma é escrita por extenso com sua própria cor.

                    has-[:checked]: é um variant do Tailwind que aplica o estilo
                    quando o elemento CONTÉM um filho :checked -- então a cor muda
                    sozinha ao clicar no rádio, sem Alpine/JS nenhum.
                --}}
                <div class="flex flex-col gap-2 font-heading text-[.72rem] uppercase tracking-[.12em]">
                    <label class="flex cursor-pointer items-center gap-3 rounded border border-emerald-600/15 px-3.5 py-2.5 text-parchment/45 transition-all has-[:checked]:border-emerald-600/35 has-[:checked]:bg-emerald-600/[.08] has-[:checked]:text-emerald-300">
                        <input type="radio" name="status" value="ativa" class="sr-only"
                               {{ old('status', $campanha->status) === 'ativa' ? 'checked' : '' }}>
                        <span class="h-2 w-2 flex-shrink-0 rounded-full bg-emerald-300"></span>
                        Ativa
                    </label>

                    <label class="flex cursor-pointer items-center gap-3 rounded border border-gold/15 px-3.5 py-2.5 text-parchment/45 transition-all has-[:checked]:border-gold/30 has-[:checked]:bg-gold/[.08] has-[:checked]:text-gold">
                        <input type="radio" name="status" value="pausada" class="sr-only"
                               {{ old('status', $campanha->status) === 'pausada' ? 'checked' : '' }}>
                        <span class="h-2 w-2 flex-shrink-0 rounded-full bg-gold"></span>
                        Pausada
                    </label>

                    <label class="flex cursor-pointer items-center gap-3 rounded border border-white/10 px-3.5 py-2.5 text-parchment/45 transition-all has-[:checked]:border-white/20 has-[:checked]:bg-white/[.05] has-[:checked]:text-parchment/70">
                        <input type="radio" name="status" value="encerrada" class="sr-only"
                               {{ old('status', $campanha->status) === 'encerrada' ? 'checked' : '' }}>
                        <span class="h-2 w-2 flex-shrink-0 rounded-full bg-parchment/30"></span>
                        Encerrada
                    </label>
                </div>
                @error('status')
                    <div class="mt-2 text-[.75rem] normal-case tracking-normal text-red-400">{{ $message }}</div>
                @enderror
            </div>

            {{-- código de convite --}}
            <div
                x-data="{ copiado: false }"
                class="rounded border border-accent/20 bg-ink/60 p-5 backdrop-blur-sm"
            >
                <div class="mb-2 font-heading text-[.7rem] uppercase tracking-wider text-parchment/50">Código de Convite</div>
                <div class="flex items-center gap-2">
                    <code class="flex-1 rounded border border-white/10 bg-white/[.03] px-3 py-2 font-heading tracking-[.2em] text-gold-light">
                        {{ $campanha->codigo }}
                    </code>
                    <button
                        type="button"
                        @click="window.copiarParaClipboard('{{ $campanha->codigo }}').then(() => { copiado = true; setTimeout(() => copiado = false, 1500) })"
                        class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded border border-white/10 text-parchment/50 transition-colors hover:text-parchment"
                        title="Copiar código"
                    >
                        <svg x-show="!copiado" class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="5" y="5" width="9" height="9" rx="1"/><path d="M3 11V3a1 1 0 011-1h8"/></svg>
                        <svg x-show="copiado" x-cloak class="h-4 w-4 text-emerald-400" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 8l3.5 3.5L13 5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                </div>
            </div>

            {{-- zona de perigo --}}
            <div class="rounded border border-ember/25 bg-ember/[.04] p-5">
                <div class="mb-1 font-heading text-[.7rem] uppercase tracking-wider text-ember/80">Zona de Perigo</div>
                <p class="mb-3 text-[.8rem] text-parchment/40">
                    Excluir remove permanentemente todos os dados desta campanha.
                </p>
                <button
                    type="button"
                    @click.prevent="$dispatch('confirm-delete', {
                        action: '{{ route('mestre.campanhas.destroy', $campanha) }}',
                        nome: '{{ addslashes($campanha->nome) }}'
                    })"
                    class="w-full rounded border border-ember/40 px-4 py-2 font-heading text-[.7rem] uppercase tracking-wider text-ember transition-colors hover:bg-ember/10"
                >
                    Excluir Campanha
                </button>
            </div>
        </div>
    </form>

    <x-modal-confirm title="Excluir Campanha" confirm-label="Sim, excluir">
        Tem certeza que deseja excluir <strong class="text-parchment" x-text="nome"></strong>?
        Esta ação removerá permanentemente todos os dados da campanha.
    </x-modal-confirm>

</x-layouts.app>