@props(['title' => 'Confirmar', 'confirmLabel' => 'Confirmar'])

{{--
    x-data guarda o estado: se está aberto, para onde o form vai submeter (action) e o
    nome do item (pra exibir na mensagem). O evento "confirm-delete" pode ser disparado
    de QUALQUER botão da página (mesmo vindo de dentro de um @foreach) via:

        @click="$dispatch('confirm-delete', { action: '...', nome: '...' })"

    ".window" no listener (@confirm-delete.window) faz o Alpine escutar esse evento em
    qualquer lugar da página, não só dentro deste componente — por isso um card
    dentro de um @foreach consegue "chamar" este modal que fica fora do loop.
--}}
<div
    x-data="{ open: false, action: '', nome: '' }"
    @confirm-delete.window="open = true; action = $event.detail.action; nome = $event.detail.nome ?? ''"
    x-show="open"
    x-cloak
    x-transition.opacity
    @keydown.escape.window="open = false"
    class="fixed inset-0 z-[100] flex items-center justify-center bg-black/75 p-4"
    style="display: none;"
>
    <div
        @click.outside="open = false"
        x-transition
        class="w-full max-w-sm rounded border border-accent/30 bg-[#14141c] p-7 shadow-2xl"
    >
        <div class="mb-3 font-heading text-base text-gold-light">{{ $title }}</div>

        <p class="mb-6 text-[.95rem] leading-relaxed text-parchment/60">
            {{ $slot }}
        </p>

        <form :action="action" method="POST" class="flex justify-end gap-3">
            @csrf
            @method('DELETE')
            <button type="button" @click="open = false"
                class="rounded border border-white/15 px-4 py-2 font-heading text-[.66rem] uppercase tracking-wider text-parchment/50 transition-colors hover:text-parchment">
                Cancelar
            </button>
            <button type="submit"
                class="rounded border border-ember/50 bg-gradient-to-br from-ember-dark via-ember to-ember-dark px-4 py-2 font-heading text-[.66rem] uppercase tracking-wider text-parchment transition-all hover:brightness-110">
                {{ $confirmLabel }}
            </button>
        </form>
    </div>
</div>