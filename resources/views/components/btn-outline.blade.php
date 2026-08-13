{{--
    Variante "vazada" do botão de destaque: borda + texto na cor do accent, sem
    preenchimento. Mesmo princípio do <x-btn-primary> -- lê --accent do <html>,
    então funciona igual em qualquer perfil sem receber cor por prop.
--}}
<a
    {{ $attributes->merge(['class' =>
        'inline-block rounded border border-accent/40 px-5 py-2.5 font-heading text-[.68rem] '.
        'uppercase tracking-[.13em] text-accent no-underline transition-colors '.
        'hover:border-accent/70 hover:bg-accent/10'
    ]) }}
>
    {{ $slot }}
</a>
