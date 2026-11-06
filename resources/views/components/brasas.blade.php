@props(['count' => 24, 'colors' => ['#C9A84C', '#E8C97A', '#C0441A']])

{{--
    x-data cria um array de "brasas" com valores aleatórios uma vez, quando o componente monta.
    x-for percorre esse array e desenha uma <div> pra cada uma — equivalente ao loop
    "for (let i = 0; i < N; i++) { ...createElement... }" da versão em JS puro,
    só que declarativo e sem manipular o DOM na mão.
--}}
<div
    class="brasas-overlay pointer-events-none fixed inset-0 z-[1] overflow-hidden"
    x-data="{
        sparks: Array.from({ length: {{ (int) $count }} }, () => ({
            left:  Math.random() * 100,
            size:  (0.8 + Math.random() * 2).toFixed(1),
            dur:   (6 + Math.random() * 10).toFixed(1),
            delay: (Math.random() * 12).toFixed(1),
            dx:    Math.round((Math.random() - 0.5) * 120),
            color: {{ Js::from($colors) }}[Math.floor(Math.random() * {{ count($colors) }})],
        }))
    }"
>
    <template x-for="(s, i) in sparks" :key="i">
        <div
            class="absolute -bottom-1.5 animate-rise rounded-full"
            :style="`left:${s.left}%; width:${s.size}px; height:${s.size}px; background:${s.color}; --dx:${s.dx}px; animation-duration:${s.dur}s; animation-delay:${s.delay}s;`"
        ></div>
    </template>
</div>