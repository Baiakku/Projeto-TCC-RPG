@props(['route' => null, 'routePattern' => null, 'href' => null])

@php
    // Agora aceita duas formas: route="nome.da.rota" (link de verdade, com
    // destaque automático) OU href="#" (placeholder pra funcionalidade ainda
    // não construída -- existe visualmente no menu sem quebrar a página com
    // "rota não encontrada").
    //
    // routePattern funciona com as duas formas -- necessário pra href, já
    // que route() sozinho não dá pra chamar sem os parâmetros da rota (ex:
    // um link calculado na mão tipo route('mestre...mesa', [$campanha, $sessao])).
    if ($routePattern) {
        $isActive = request()->routeIs(...explode(',', $routePattern));
    } elseif ($route) {
        $isActive = request()->routeIs($route);
    } else {
        $isActive = false;
    }

    $url = $route ? route($route) : ($href ?? '#');
@endphp

<a
    href="{{ $url }}"
    @class([
        'flex items-center gap-3 px-5 py-2.5 text-[.95rem] no-underline transition-colors',
        'text-parchment hover:bg-accent/10' => $isActive,
        'border-l-2 border-accent bg-accent/10' => $isActive,
        'text-parchment/50 hover:bg-accent/10 hover:text-parchment' => ! $isActive,
        'border-l-2 border-transparent' => ! $isActive,
    ])
>
    <span class="h-4 w-4 flex-shrink-0 {{ $isActive ? 'opacity-100' : 'opacity-70' }}">
        {{ $icon }}
    </span>
    {{ $slot }}
</a>
