<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    @include('partials.alto-contraste-estilo')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RPG D20 — Escolha seu Caminho</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel+Decorative:wght@700;900&family=Cinzel:wght@400;600&family=Crimson+Pro:ital,wght@0,300;0,400;1,300&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --gold:    #C9A84C;
            --gold-lt: #E8C97A;
            --ember:   #C0441A;
            --ink:     #0A0A0F;
            --parchment: #F2E8D5;
            --mist:    rgba(201,168,76,.08);
        }

        html, body {
            height: 100%;
            background: var(--ink);
            color: var(--parchment);
            font-family: 'Crimson Pro', Georgia, serif;
            overflow-x: hidden;
        }

        /* ── fundo ── */
        .bg {
            position: fixed; inset: 0; z-index: 0;
            background:
                radial-gradient(ellipse 80% 60% at 50% -10%, rgba(192,68,26,.22) 0%, transparent 70%),
                radial-gradient(ellipse 60% 50% at 80% 80%,  rgba(201,168,76,.08) 0%, transparent 60%),
                radial-gradient(ellipse 50% 40% at 10% 70%,  rgba(192,68,26,.07) 0%, transparent 55%),
                var(--ink);
        }
        .bg::after {
            content: '';
            position: absolute; inset: 0;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='400' height='400'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.75' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='400' height='400' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E");
            opacity: .6; pointer-events: none;
        }

        /* ── partículas (brasas) ── */
        .brasas { position: fixed; inset: 0; z-index: 1; pointer-events: none; overflow: hidden; }
        .brasa {
            position: absolute; bottom: -6px;
            width: 2px; height: 2px; border-radius: 50%;
            background: var(--gold);
            animation: rise linear infinite;
            opacity: 0;
        }
        @keyframes rise {
            0%   { transform: translateY(0)   translateX(0)   scale(1);   opacity: 0; }
            10%  { opacity: .9; }
            80%  { opacity: .4; }
            100% { transform: translateY(-100vh) translateX(var(--dx)) scale(.3); opacity: 0; }
        }

        /* ── layout ── */
        .page {
            position: relative; z-index: 2;
            min-height: 100vh;
            display: flex; flex-direction: column;
            align-items: center; justify-content: center;
            padding: 3rem 1.5rem;
            gap: 0;
        }

        /* ── cabeçalho ── */
        .header { text-align: center; margin-bottom: 3.5rem; }

        .logo-rune {
            display: inline-block;
            width: 64px; height: 64px; margin-bottom: 1.2rem;
            animation: pulse-glow 3s ease-in-out infinite;
        }
        @keyframes pulse-glow {
            0%, 100% { filter: drop-shadow(0 0 8px rgba(201,168,76,.5)); }
            50%       { filter: drop-shadow(0 0 22px rgba(201,168,76,.9)); }
        }

        .title {
            font-family: 'Cinzel Decorative', serif;
            font-size: clamp(2rem, 6vw, 3.8rem);
            font-weight: 900;
            letter-spacing: .05em;
            line-height: 1.1;
            background: linear-gradient(160deg, var(--gold-lt) 0%, var(--gold) 50%, #8B6914 100%);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
            animation: fade-down .8s ease both;
        }
        .subtitle {
            font-family: 'Cinzel', serif;
            font-size: clamp(.75rem, 2vw, .95rem);
            letter-spacing: .35em;
            text-transform: uppercase;
            color: rgba(201,168,76,.55);
            margin-top: .6rem;
            animation: fade-down .8s .15s ease both;
        }
        .divider-ornament {
            display: flex; align-items: center; gap: 12px;
            margin: 1.4rem auto 0; width: fit-content;
            animation: fade-down .8s .25s ease both;
        }
        .divider-ornament span { width: 60px; height: 1px; background: linear-gradient(90deg, transparent, var(--gold), transparent); }

        /* ── prompt ── */
        .prompt {
            font-size: clamp(1rem, 2.5vw, 1.25rem);
            font-style: italic;
            color: rgba(242,232,213,.6);
            text-align: center;
            margin-bottom: 2.8rem;
            animation: fade-down .8s .35s ease both;
        }

        /* ── cards ── */
        .cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1.5rem;
            width: 100%;
            max-width: 960px;
            animation: fade-up .9s .45s ease both;
        }
        @media (max-width: 700px) {
            .cards { grid-template-columns: 1fr; max-width: 380px; }
        }

        .card {
            position: relative;
            border: 1px solid rgba(201,168,76,.18);
            border-radius: 4px;
            padding: 2.4rem 1.8rem 2rem;
            background: rgba(10,10,15,.7);
            backdrop-filter: blur(8px);
            cursor: pointer;
            text-decoration: none;
            overflow: hidden;
            transition: transform .35s cubic-bezier(.22,1,.36,1),
                        border-color .35s ease,
                        box-shadow .35s ease;
            display: flex; flex-direction: column; align-items: center; gap: 1rem;
        }

        /* cantos decorativos */
        .card::before, .card::after {
            content: '';
            position: absolute;
            width: 14px; height: 14px;
            border-color: var(--gold);
            border-style: solid;
            opacity: .5;
            transition: opacity .35s, width .35s, height .35s;
        }
        .card::before { top: 8px; left: 8px; border-width: 1px 0 0 1px; }
        .card::after  { bottom: 8px; right: 8px; border-width: 0 1px 1px 0; }

        .card:hover {
            transform: translateY(-6px);
            border-color: rgba(201,168,76,.55);
            box-shadow: 0 20px 60px rgba(0,0,0,.5), 0 0 40px var(--card-glow);
        }
        .card:hover::before, .card:hover::after {
            opacity: 1; width: 22px; height: 22px;
        }

        /* brilho interno ao hover */
        .card-shine {
            position: absolute; inset: 0; pointer-events: none;
            background: radial-gradient(ellipse 60% 50% at 50% 0%, var(--card-glow-top), transparent 70%);
            opacity: 0; transition: opacity .4s;
        }
        .card:hover .card-shine { opacity: 1; }

        /* ícone */
        .card-icon {
            width: 72px; height: 72px;
            display: flex; align-items: center; justify-content: center;
            border-radius: 50%;
            background: var(--card-ring);
            border: 1px solid var(--card-border);
            box-shadow: 0 0 20px var(--card-glow);
            transition: box-shadow .35s;
        }
        .card:hover .card-icon { box-shadow: 0 0 35px var(--card-glow); }
        .card-icon svg { width: 36px; height: 36px; }

        .card-name {
            font-family: 'Cinzel', serif;
            font-size: 1.25rem;
            font-weight: 600;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: var(--gold-lt);
        }
        .card-desc {
            font-size: .95rem;
            line-height: 1.7;
            color: rgba(242,232,213,.55);
            text-align: center;
        }
        .card-cta {
            margin-top: .5rem;
            font-family: 'Cinzel', serif;
            font-size: .72rem;
            letter-spacing: .22em;
            text-transform: uppercase;
            color: var(--gold);
            opacity: 0;
            transform: translateY(6px);
            transition: opacity .3s, transform .3s;
        }
        .card:hover .card-cta { opacity: 1; transform: translateY(0); }

        /* ── variantes de cada card ── */
        .card-mestre {
            --card-glow:     rgba(192,68,26,.35);
            --card-glow-top: rgba(192,68,26,.15);
            --card-ring:     rgba(192,68,26,.12);
            --card-border:   rgba(192,68,26,.3);
        }
        .card-jogador {
            --card-glow:     rgba(201,168,76,.3);
            --card-glow-top: rgba(201,168,76,.1);
            --card-ring:     rgba(201,168,76,.1);
            --card-border:   rgba(201,168,76,.28);
        }
        .card-criador {
            --card-glow:     rgba(80,120,180,.3);
            --card-glow-top: rgba(80,120,180,.1);
            --card-ring:     rgba(80,120,180,.1);
            --card-border:   rgba(80,120,180,.28);
        }

        /* ── login link ── */
        .footer-link {
            margin-top: 3rem;
            font-size: .85rem;
            color: rgba(242,232,213,.35);
            letter-spacing: .05em;
            animation: fade-up .8s .7s ease both;
        }
        .footer-link a {
            color: var(--gold);
            text-decoration: none;
            border-bottom: 1px solid rgba(201,168,76,.3);
            transition: color .2s, border-color .2s;
        }
        .footer-link a:hover { color: var(--gold-lt); border-color: var(--gold-lt); }

        /* ── animações ── */
        @keyframes fade-down {
            from { opacity: 0; transform: translateY(-18px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @keyframes fade-up {
            from { opacity: 0; transform: translateY(18px); }
            to   { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
@include('partials.alto-contraste-botao')

<div class="bg"></div>

<!-- brasas -->
<div class="brasas" id="brasas"></div>

<main class="page">

    <!-- cabeçalho -->
    <header class="header">
        <!-- runa SVG -->
        <svg class="logo-rune" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
            <polygon points="32,4 60,52 4,52" stroke="#C9A84C" stroke-width="1.5" fill="rgba(201,168,76,.06)"/>
            <polygon points="32,16 50,46 14,46" stroke="#C9A84C" stroke-width=".8" fill="none" opacity=".5"/>
            <circle cx="32" cy="34" r="5" stroke="#C9A84C" stroke-width="1.2" fill="rgba(201,168,76,.15)"/>
            <line x1="32" y1="4"  x2="32" y2="14" stroke="#C9A84C" stroke-width="1.2" opacity=".7"/>
            <line x1="32" y1="29" x2="32" y2="39" stroke="#C9A84C" stroke-width="1" opacity=".5"/>
        </svg>

        <h1 class="title">Forjado em D20</h1>
        <p class="subtitle">Sistema de RPG Universal</p>

        <div class="divider-ornament">
            <span></span>
            <svg width="12" height="12" viewBox="0 0 12 12"><polygon points="6,0 12,6 6,12 0,6" fill="#C9A84C" opacity=".6"/></svg>
            <span></span>
        </div>
    </header>

    <p class="prompt">Quem és tu nessa aventura?</p>

    <!-- cards -->
    <div class="cards">

        {{-- MESTRE --}}
        <a href="{{ route('mestre.painel') }}" class="card card-mestre">
            <div class="card-shine"></div>
            <div class="card-icon">
                <!-- ícone: coroa / mapa -->
                <svg viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M6 26 L6 12 L12 18 L18 8 L24 18 L30 12 L30 26 Z" stroke="#C0441A" stroke-width="1.5" stroke-linejoin="round" fill="rgba(192,68,26,.15)"/>
                    <line x1="6" y1="28" x2="30" y2="28" stroke="#C0441A" stroke-width="1.5" stroke-linecap="round"/>
                    <circle cx="18" cy="8" r="2" fill="#C0441A" opacity=".8"/>
                    <circle cx="6"  cy="12" r="2" fill="#C0441A" opacity=".8"/>
                    <circle cx="30" cy="12" r="2" fill="#C0441A" opacity=".8"/>
                </svg>
            </div>
            <span class="card-name">Mestre</span>
            <p class="card-desc">Narra a história, gerencia campanhas, controla criaturas e conduz os jogadores pelo mundo.</p>
            <span class="card-cta">Entrar como Mestre →</span>
        </a>

        {{-- JOGADOR --}}
        <a href="{{ route('jogador.painel') }}" class="card card-jogador">
            <div class="card-shine"></div>
            <div class="card-icon">
                <!-- ícone: escudo / espada -->
                <svg viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M18 4 L30 9 L30 20 C30 27 18 32 18 32 C18 32 6 27 6 20 L6 9 Z" stroke="#C9A84C" stroke-width="1.5" stroke-linejoin="round" fill="rgba(201,168,76,.1)"/>
                    <path d="M13 18 L17 22 L23 14" stroke="#C9A84C" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
            <span class="card-name">Jogador</span>
            <p class="card-desc">Cria e gerencia seu personagem, entra em campanhas e vive a aventura na mesa virtual.</p>
            <span class="card-cta">Entrar como Jogador →</span>
        </a>

        {{-- CRIADOR --}}
        <a href="{{ route('criador.painel') }}" class="card card-criador">
            <div class="card-shine"></div>
            <div class="card-icon">
                <!-- ícone: pena / livro -->
                <svg viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M28 4 C28 4 20 10 14 22 L12 32 L22 26 C30 18 32 8 28 4 Z" stroke="#6B9FD4" stroke-width="1.5" stroke-linejoin="round" fill="rgba(80,120,180,.12)"/>
                    <path d="M14 22 C14 22 18 20 22 16" stroke="#6B9FD4" stroke-width="1" stroke-linecap="round" opacity=".6"/>
                    <circle cx="28" cy="4" r="1.5" fill="#6B9FD4" opacity=".9"/>
                </svg>
            </div>
            <span class="card-name">Criador</span>
            <p class="card-desc">Forja sistemas D20, cria classes, raças e magias. Compartilhe seu universo com a comunidade.</p>
            <span class="card-cta">Entrar como Criador →</span>
        </a>

    </div>

    <!-- rodapé -->
    <p class="footer-link">
        Já tem uma conta? <a href="{{ route('login') }}">Entrar</a>
        &nbsp;·&nbsp;
        Primeira vez? <a href="{{ route('register') }}">Criar conta</a>
    </p>

</main>

<script>
// brasas flutuantes
(function () {
    const container = document.getElementById('brasas');
    const N = 28;
    for (let i = 0; i < N; i++) {
        const el = document.createElement('div');
        el.className = 'brasa';
        const left = Math.random() * 100;
        const dur  = 6 + Math.random() * 10;
        const del  = Math.random() * 12;
        const dx   = (Math.random() - .5) * 120;
        const size = .8 + Math.random() * 2;
        el.style.cssText = `
            left: ${left}%;
            width: ${size}px; height: ${size}px;
            --dx: ${dx}px;
            animation-duration: ${dur}s;
            animation-delay: ${del}s;
        `;
        // cores variadas entre dourado e vermelho
        el.style.background = Math.random() > .5
            ? '#C9A84C'
            : Math.random() > .5 ? '#E8C97A' : '#C0441A';
        container.appendChild(el);
    }
})();
</script>

</body>
</html>
