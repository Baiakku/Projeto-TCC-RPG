{{--
    Não recebe prop de cor: lê --accent / --accent-dark / --accent-fg, que o
    <x-layouts.app accent="..."> já deixou definidas no elemento <html>. Assim o mesmo
    botão funciona em qualquer painel (mestre/jogador/criador) sem precisar repetir a
    cor em cada tela que usa o botão.
--}}
<a
    {{ $attributes->merge(['class' =>
        'inline-block rounded border border-accent/50 px-5 py-2.5 font-heading text-[.7rem] '.
        'uppercase tracking-[.15em] no-underline transition-all hover:brightness-110 '.
        'hover:shadow-[0_0_20px_rgb(var(--accent)/0.4)] text-[rgb(var(--accent-fg))] '.
        'bg-gradient-to-br from-accent-dark via-accent to-accent-dark'
    ]) }}
>
    {{ $slot }}
</a>