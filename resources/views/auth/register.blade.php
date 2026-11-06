<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    @include('partials.alto-contraste-estilo')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Criar Conta — RPG D20</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel+Decorative:wght@700&family=Cinzel:wght@400;600&family=Crimson+Pro:ital,wght@0,300;0,400;1,300&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --gold: #C9A84C; --gold-lt: #E8C97A; --ember: #C0441A;
            --ink: #0A0A0F; --parchment: #F2E8D5;
        }
        html, body { height: 100%; background: var(--ink); color: var(--parchment); font-family: 'Crimson Pro', Georgia, serif; }
        .bg {
            position: fixed; inset: 0; z-index: 0;
            background:
                radial-gradient(ellipse 70% 55% at 50% -5%,  rgba(192,68,26,.2)  0%, transparent 65%),
                radial-gradient(ellipse 45% 40% at 90% 90%,  rgba(201,168,76,.07) 0%, transparent 55%),
                radial-gradient(ellipse 40% 35% at 5%  60%,  rgba(192,68,26,.06) 0%, transparent 50%),
                var(--ink);
        }
        .bg::after { content:''; position:absolute; inset:0; background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='400' height='400'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.75' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='400' height='400' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E"); opacity:.5; pointer-events:none; }
        .sparks { position:fixed; inset:0; z-index:1; pointer-events:none; overflow:hidden; }
        .spark { position:absolute; bottom:-6px; border-radius:50%; background:var(--gold); animation:rise linear infinite; opacity:0; }
        @keyframes rise { 0%{transform:translateY(0) translateX(0) scale(1);opacity:0} 10%{opacity:.9} 80%{opacity:.3} 100%{transform:translateY(-100vh) translateX(var(--dx)) scale(.3);opacity:0} }

        .page { position:relative; z-index:2; min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2rem 1.5rem; }

        /* logo */
        .logo { text-align:center; margin-bottom:1.8rem; animation:fade-down .7s ease both; }
        .logo svg { width:48px; height:48px; animation:pulse-glow 3s ease-in-out infinite; }
        @keyframes pulse-glow { 0%,100%{filter:drop-shadow(0 0 8px rgba(201,168,76,.5))} 50%{filter:drop-shadow(0 0 22px rgba(201,168,76,.9))} }
        .logo-title { font-family:'Cinzel Decorative',serif; font-size:1.4rem; background:linear-gradient(160deg,var(--gold-lt),var(--gold),#8B6914); -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text; margin-top:.5rem; }
        .logo-sub { font-family:'Cinzel',serif; font-size:.65rem; letter-spacing:.3em; text-transform:uppercase; color:rgba(201,168,76,.45); margin-top:.3rem; }

        /* card */
        .card { width:100%; max-width:460px; background:rgba(10,10,15,.78); backdrop-filter:blur(14px); border:1px solid rgba(201,168,76,.18); border-radius:4px; padding:2.2rem 2.2rem; animation:fade-up .8s .1s ease both; position:relative; }
        .card::before, .card::after { content:''; position:absolute; width:18px; height:18px; border-color:var(--gold); border-style:solid; opacity:.4; }
        .card::before { top:10px; left:10px; border-width:1px 0 0 1px; }
        .card::after  { bottom:10px; right:10px; border-width:0 1px 1px 0; }

        .card-title { font-family:'Cinzel',serif; font-size:1.05rem; letter-spacing:.15em; text-transform:uppercase; color:var(--gold-lt); text-align:center; margin-bottom:.4rem; }
        .card-subtitle { font-size:.9rem; color:rgba(242,232,213,.35); text-align:center; font-style:italic; margin-bottom:1.8rem; }

        /* divisor ornamental */
        .ornament { display:flex; align-items:center; gap:10px; margin-bottom:1.8rem; }
        .ornament span { flex:1; height:1px; background:linear-gradient(90deg,transparent,rgba(201,168,76,.2),transparent); }

        /* campos */
        .row-2 { display:grid; grid-template-columns:1fr 1fr; gap:1rem; }
        @media(max-width:480px) { .row-2 { grid-template-columns:1fr; } }
        .field { margin-bottom:1.2rem; }
        .field:last-of-type { margin-bottom:0; }
        label { display:block; font-family:'Cinzel',serif; font-size:.68rem; letter-spacing:.2em; text-transform:uppercase; color:rgba(201,168,76,.6); margin-bottom:.5rem; }
        input[type="text"], input[type="email"], input[type="password"] {
            width:100%; padding:.75rem 1rem;
            background:rgba(255,255,255,.04); border:1px solid rgba(201,168,76,.2);
            border-radius:3px; color:var(--parchment); font-family:'Crimson Pro',serif; font-size:1rem;
            outline:none; transition:border-color .25s, box-shadow .25s;
        }
        input:focus { border-color:rgba(201,168,76,.55); box-shadow:0 0 0 3px rgba(201,168,76,.08); }
        input::placeholder { color:rgba(242,232,213,.22); }
        .field-hint { font-size:.78rem; color:rgba(242,232,213,.3); margin-top:.4rem; font-style:italic; }

        /* força da senha */
        .strength-bar { display:flex; gap:4px; margin-top:.5rem; }
        .strength-seg { flex:1; height:3px; border-radius:99px; background:rgba(255,255,255,.08); transition:background .3s; }
        .strength-label { font-size:.72rem; color:rgba(242,232,213,.35); margin-top:.35rem; font-style:italic; }

        /* papéis */
        .roles { display:grid; grid-template-columns:repeat(3,1fr); gap:.7rem; margin-bottom:1.4rem; }
        .role-opt { position:relative; }
        .role-opt input[type="radio"] { position:absolute; opacity:0; width:0; height:0; }
        .role-label {
            display:flex; flex-direction:column; align-items:center; gap:.4rem;
            padding:.8rem .5rem; border:1px solid rgba(201,168,76,.15); border-radius:4px;
            cursor:pointer; transition:border-color .25s, background .25s;
            background:rgba(255,255,255,.02);
        }
        .role-opt input:checked + .role-label { border-color:rgba(201,168,76,.5); background:rgba(201,168,76,.07); }
        .role-icon { font-size:1.4rem; }
        .role-name { font-family:'Cinzel',serif; font-size:.65rem; letter-spacing:.15em; text-transform:uppercase; color:rgba(242,232,213,.6); }
        .role-opt input:checked + .role-label .role-name { color:var(--gold-lt); }

        /* termos */
        .terms-row { display:flex; align-items:flex-start; gap:.7rem; margin-bottom:1.4rem; }
        .terms-row input[type="checkbox"] { width:16px; height:16px; accent-color:var(--gold); flex-shrink:0; margin-top:3px; cursor:pointer; }
        .terms-row span { font-size:.88rem; color:rgba(242,232,213,.4); line-height:1.5; }
        .terms-row a { color:var(--gold); text-decoration:none; border-bottom:1px solid rgba(201,168,76,.3); }

        .btn { width:100%; padding:.85rem; background:linear-gradient(135deg,#8B4A10,var(--ember),#8B4A10); border:1px solid rgba(192,68,26,.5); border-radius:3px; color:var(--parchment); font-family:'Cinzel',serif; font-size:.8rem; letter-spacing:.2em; text-transform:uppercase; cursor:pointer; transition:filter .25s, box-shadow .25s; margin-top:1.4rem; }
        .btn:hover { filter:brightness(1.15); box-shadow:0 0 24px rgba(192,68,26,.4); }

        .links { text-align:center; margin-top:1.2rem; font-size:.88rem; color:rgba(242,232,213,.35); }
        .links a { color:var(--gold); text-decoration:none; border-bottom:1px solid rgba(201,168,76,.25); transition:color .2s; }
        .links a:hover { color:var(--gold-lt); }

        .error-msg { background:rgba(192,68,26,.15); border:1px solid rgba(192,68,26,.3); border-radius:3px; padding:.65rem .9rem; font-size:.88rem; color:#F4A07A; margin-bottom:1.2rem; }
        .error-field { font-size:.8rem; color:#F4A07A; margin-top:.35rem; }

        .back-link { margin-top:1.6rem; font-size:.82rem; color:rgba(242,232,213,.3); animation:fade-up .8s .3s ease both; }
        .back-link a { color:rgba(201,168,76,.6); text-decoration:none; border-bottom:1px solid rgba(201,168,76,.2); transition:color .2s; }
        .back-link a:hover { color:var(--gold); }

        @keyframes fade-down { from{opacity:0;transform:translateY(-16px)} to{opacity:1;transform:translateY(0)} }
        @keyframes fade-up   { from{opacity:0;transform:translateY(16px)}  to{opacity:1;transform:translateY(0)} }
    </style>
</head>
<body>
@include('partials.alto-contraste-botao')
<div class="bg"></div>
<div class="sparks" id="sparks"></div>

<main class="page">
    <div class="logo">
        <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
            <polygon points="32,4 60,52 4,52" stroke="#C9A84C" stroke-width="1.5" fill="rgba(201,168,76,.06)"/>
            <polygon points="32,16 50,46 14,46" stroke="#C9A84C" stroke-width=".8" fill="none" opacity=".5"/>
            <circle cx="32" cy="34" r="5" stroke="#C9A84C" stroke-width="1.2" fill="rgba(201,168,76,.15)"/>
            <line x1="32" y1="4"  x2="32" y2="14" stroke="#C9A84C" stroke-width="1.2" opacity=".7"/>
        </svg>
        <div class="logo-title">Forjado em D20</div>
        <div class="logo-sub">Sistema de RPG Universal</div>
    </div>

    <div class="card">
        <h2 class="card-title">Criar sua Conta</h2>

            <div class="ornament">
                <span></span>
                <svg width="10" height="10" viewBox="0 0 10 10"><polygon points="5,0 10,5 5,10 0,5" fill="#C9A84C" opacity=".4"/></svg>
                <span></span>
            </div>

            <form method="POST" action="{{ route('register') }}">
                @csrf

            {{-- nome --}}
            <div class="field">
                <label for="name">Nome de Aventureiro</label>
                <input type="text" id="name" name="name"
                       value="{{ old('name') }}"
                       placeholder="Como você quer ser chamado?"
                       required autofocus autocomplete="name">
                @error('name') <div class="error-field">{{ $message }}</div> @enderror
            </div>

            {{-- email --}}
            <div class="field">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email"
                       value="{{ old('email') }}"
                       placeholder="seu@email.com"
                       required autocomplete="username">
                @error('email') <div class="error-field">{{ $message }}</div> @enderror
            </div>

            {{-- senhas --}}
            <div class="row-2">
                <div class="field">
                    <label for="password">Senha</label>
                    <input type="password" id="password" name="password"
                           placeholder="Min. 8 caracteres"
                           required autocomplete="new-password"
                           oninput="checkStrength(this.value)">
                    <div class="strength-bar">
                        <div class="strength-seg" id="s1"></div>
                        <div class="strength-seg" id="s2"></div>
                        <div class="strength-seg" id="s3"></div>
                        <div class="strength-seg" id="s4"></div>
                    </div>
                    <div class="strength-label" id="strength-label">—</div>
                    @error('password') <div class="error-field">{{ $message }}</div> @enderror
                </div>
                <div class="field">
                    <label for="password_confirmation">Confirmar Senha</label>
                    <input type="password" id="password_confirmation"
                           name="password_confirmation"
                           placeholder="Repita a senha"
                           required autocomplete="new-password">
                </div>
            </div>

            {{-- termos --}}
            <div class="terms-row">
                <input type="checkbox" id="terms" name="terms" required>
                <span>Concordo com os <a href="#">termos de uso</a> e embarco nessa aventura</span>
            </div>

            <button type="submit" class="btn">Forjar minha Conta</button>
        </form>

        <div class="links">
            Já tem uma conta? <a href="{{ route('login') }}">Entrar na taverna</a>
        </div>
    </div>

    <p class="back-link"><a href="{{ url('/') }}">← Voltar ao início</a></p>
</main>

<script>
(function(){
    const c=document.getElementById('sparks');
    for(let i=0;i<22;i++){
        const el=document.createElement('div');el.className='spark';
        el.style.cssText=`left:${Math.random()*100}%;width:${.8+Math.random()*2}px;height:${.8+Math.random()*2}px;--dx:${(Math.random()-.5)*100}px;animation-duration:${6+Math.random()*10}s;animation-delay:${Math.random()*12}s`;
        el.style.background=Math.random()>.5?'#C9A84C':'#C0441A';
        c.appendChild(el);
    }
})();

function checkStrength(v) {
    const segs  = [document.getElementById('s1'),document.getElementById('s2'),document.getElementById('s3'),document.getElementById('s4')];
    const label = document.getElementById('strength-label');
    let score = 0;
    if (v.length >= 8)  score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    const colors = ['#C0441A','#D97706','#C9A84C','#059669'];
    const labels = ['Fraca','Razoável','Boa','Forte'];
    segs.forEach((s,i) => s.style.background = i < score ? colors[score-1] : 'rgba(255,255,255,.08)');
    label.textContent = v.length ? labels[score-1] ?? '—' : '—';
    label.style.color = v.length ? colors[score-1] : 'rgba(242,232,213,.3)';
}
</script>
</body>
</html>
