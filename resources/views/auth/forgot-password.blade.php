<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    @include('partials.alto-contraste-estilo')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Senha — RPG D20</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel+Decorative:wght@700&family=Cinzel:wght@400;600&family=Crimson+Pro:ital,wght@0,300;0,400;1,300&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root { --gold:#C9A84C; --gold-lt:#E8C97A; --ember:#C0441A; --ink:#0A0A0F; --parchment:#F2E8D5; }
        html, body { height:100%; background:var(--ink); color:var(--parchment); font-family:'Crimson Pro',Georgia,serif; }
        .bg { position:fixed; inset:0; z-index:0;
            background:
                radial-gradient(ellipse 65% 50% at 50% -5%, rgba(192,68,26,.18) 0%,transparent 65%),
                radial-gradient(ellipse 40% 35% at 90% 90%, rgba(201,168,76,.06) 0%,transparent 55%),
                var(--ink); }
        .bg::after { content:''; position:absolute; inset:0; background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='400' height='400'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.75' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='400' height='400' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E"); opacity:.5; pointer-events:none; }
        .sparks { position:fixed; inset:0; z-index:1; pointer-events:none; overflow:hidden; }
        .spark { position:absolute; bottom:-6px; border-radius:50%; background:var(--gold); animation:rise linear infinite; opacity:0; }
        @keyframes rise { 0%{transform:translateY(0) translateX(0) scale(1);opacity:0} 10%{opacity:.8} 80%{opacity:.25} 100%{transform:translateY(-100vh) translateX(var(--dx)) scale(.3);opacity:0} }

        .page { position:relative; z-index:2; min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:2rem 1.5rem; }

        .logo { text-align:center; margin-bottom:1.8rem; animation:fade-down .7s ease both; }
        .logo svg { width:48px; height:48px; animation:pulse-glow 3s ease-in-out infinite; }
        @keyframes pulse-glow { 0%,100%{filter:drop-shadow(0 0 8px rgba(201,168,76,.5))} 50%{filter:drop-shadow(0 0 22px rgba(201,168,76,.9))} }
        .logo-title { font-family:'Cinzel Decorative',serif; font-size:1.4rem; background:linear-gradient(160deg,var(--gold-lt),var(--gold),#8B6914); -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text; margin-top:.5rem; }
        .logo-sub { font-family:'Cinzel',serif; font-size:.65rem; letter-spacing:.3em; text-transform:uppercase; color:rgba(201,168,76,.45); margin-top:.3rem; }

        .card { width:100%; max-width:420px; background:rgba(10,10,15,.78); backdrop-filter:blur(14px); border:1px solid rgba(201,168,76,.18); border-radius:4px; padding:2.4rem 2.2rem; animation:fade-up .8s .1s ease both; position:relative; }
        .card::before, .card::after { content:''; position:absolute; width:18px; height:18px; border-color:var(--gold); border-style:solid; opacity:.4; }
        .card::before { top:10px; left:10px; border-width:1px 0 0 1px; }
        .card::after  { bottom:10px; right:10px; border-width:0 1px 1px 0; }

        /* ícone central */
        .card-icon { width:64px; height:64px; border-radius:50%; background:rgba(192,68,26,.1); border:1px solid rgba(192,68,26,.25); display:flex; align-items:center; justify-content:center; margin:0 auto 1.4rem; animation:pulse-glow 3s ease-in-out infinite; }
        .card-icon svg { width:30px; height:30px; }

        .card-title { font-family:'Cinzel',serif; font-size:1.05rem; letter-spacing:.15em; text-transform:uppercase; color:var(--gold-lt); text-align:center; margin-bottom:.4rem; }
        .card-subtitle { font-size:.92rem; color:rgba(242,232,213,.4); text-align:center; font-style:italic; line-height:1.6; margin-bottom:1.8rem; }

        .field { margin-bottom:1.4rem; }
        label { display:block; font-family:'Cinzel',serif; font-size:.68rem; letter-spacing:.2em; text-transform:uppercase; color:rgba(201,168,76,.6); margin-bottom:.5rem; }
        input[type="email"] { width:100%; padding:.75rem 1rem; background:rgba(255,255,255,.04); border:1px solid rgba(201,168,76,.2); border-radius:3px; color:var(--parchment); font-family:'Crimson Pro',serif; font-size:1rem; outline:none; transition:border-color .25s, box-shadow .25s; }
        input:focus { border-color:rgba(201,168,76,.55); box-shadow:0 0 0 3px rgba(201,168,76,.08); }
        input::placeholder { color:rgba(242,232,213,.22); }

        .btn { width:100%; padding:.85rem; background:linear-gradient(135deg,#8B4A10,var(--ember),#8B4A10); border:1px solid rgba(192,68,26,.5); border-radius:3px; color:var(--parchment); font-family:'Cinzel',serif; font-size:.8rem; letter-spacing:.2em; text-transform:uppercase; cursor:pointer; transition:filter .25s, box-shadow .25s; }
        .btn:hover { filter:brightness(1.15); box-shadow:0 0 24px rgba(192,68,26,.4); }

        /* estado de sucesso */
        .success-state { display:none; text-align:center; }
        .success-state.visible { display:block; animation:fade-up .5s ease both; }
        .success-icon { width:64px; height:64px; border-radius:50%; background:rgba(5,150,105,.12); border:1px solid rgba(5,150,105,.3); display:flex; align-items:center; justify-content:center; margin:0 auto 1.2rem; }
        .success-icon svg { width:28px; height:28px; }
        .success-title { font-family:'Cinzel',serif; font-size:1rem; letter-spacing:.12em; color:#6EE7B7; margin-bottom:.6rem; }
        .success-text { font-size:.95rem; color:rgba(242,232,213,.5); line-height:1.7; }

        /* steps visuais */
        .steps { display:flex; align-items:center; gap:0; margin-bottom:1.8rem; }
        .step-item { display:flex; flex-direction:column; align-items:center; gap:.4rem; flex:1; }
        .step-circle { width:28px; height:28px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-family:'Cinzel',serif; font-size:.75rem; transition:all .3s; }
        .step-active .step-circle { background:var(--ember); color:var(--parchment); box-shadow:0 0 12px rgba(192,68,26,.4); }
        .step-done .step-circle { background:rgba(5,150,105,.2); border:1px solid rgba(5,150,105,.4); color:#6EE7B7; }
        .step-pending .step-circle { background:rgba(255,255,255,.05); border:1px solid rgba(255,255,255,.1); color:rgba(242,232,213,.3); }
        .step-label { font-family:'Cinzel',serif; font-size:.58rem; letter-spacing:.12em; text-transform:uppercase; }
        .step-active .step-label { color:var(--gold); }
        .step-done .step-label { color:rgba(110,231,183,.7); }
        .step-pending .step-label { color:rgba(242,232,213,.25); }
        .step-line { flex:1; height:1px; background:rgba(255,255,255,.08); margin-bottom:1.2rem; align-self:flex-start; margin-top:14px; }

        .links { text-align:center; margin-top:1.2rem; font-size:.88rem; color:rgba(242,232,213,.35); }
        .links a { color:var(--gold); text-decoration:none; border-bottom:1px solid rgba(201,168,76,.25); transition:color .2s; }
        .links a:hover { color:var(--gold-lt); }

        .error-msg { background:rgba(192,68,26,.15); border:1px solid rgba(192,68,26,.3); border-radius:3px; padding:.65rem .9rem; font-size:.88rem; color:#F4A07A; margin-bottom:1.2rem; }
        .status-msg { background:rgba(5,150,105,.1); border:1px solid rgba(5,150,105,.25); border-radius:3px; padding:.65rem .9rem; font-size:.88rem; color:#6EE7B7; margin-bottom:1.2rem; }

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
        <svg viewBox="0 0 64 64" fill="none">
            <polygon points="32,4 60,52 4,52" stroke="#C9A84C" stroke-width="1.5" fill="rgba(201,168,76,.06)"/>
            <polygon points="32,16 50,46 14,46" stroke="#C9A84C" stroke-width=".8" fill="none" opacity=".5"/>
            <circle cx="32" cy="34" r="5" stroke="#C9A84C" stroke-width="1.2" fill="rgba(201,168,76,.15)"/>
            <line x1="32" y1="4" x2="32" y2="14" stroke="#C9A84C" stroke-width="1.2" opacity=".7"/>
        </svg>
        <div class="logo-title">Forjado em D20</div>
        <div class="logo-sub">Sistema de RPG Universal</div>
    </div>

    <div class="card">

        {{-- steps --}}
        <div class="steps">
            <div class="step-item step-active" id="step1">
                <div class="step-circle">1</div>
                <div class="step-label">E-mail</div>
            </div>
            <div class="step-line"></div>
            <div class="step-item step-pending" id="step2">
                <div class="step-circle">2</div>
                <div class="step-label">Código</div>
            </div>
            <div class="step-line"></div>
            <div class="step-item step-pending" id="step3">
                <div class="step-circle">3</div>
                <div class="step-label">Nova Senha</div>
            </div>
        </div>

        {{-- ícone --}}
        <div class="card-icon">
            <svg viewBox="0 0 30 30" fill="none" stroke="#C0441A" stroke-width="1.5">
                <rect x="7" y="13" width="16" height="13" rx="2"/>
                <path d="M10 13V9a5 5 0 0110 0v4"/>
                <circle cx="15" cy="19" r="2" fill="#C0441A" stroke="none"/>
                <line x1="15" y1="21" x2="15" y2="23" stroke="#C0441A" stroke-width="1.5" stroke-linecap="round"/>
            </svg>
        </div>

        <h2 class="card-title">Recuperar Acesso</h2>
        <p class="card-subtitle">Informe seu e-mail e enviaremos o<br>pergaminho de recuperação</p>

        @if (session('status'))
            <div class="status-msg">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="error-msg">{{ $errors->first() }}</div>
        @endif

        {{-- formulário --}}
        <div id="form-state">
            <form method="POST" action="{{ route('password.email') }}">
                @csrf
                <div class="field">
                    <label for="email">Seu E-mail</label>
                    <input type="email" id="email" name="email"
                           value="{{ old('email') }}"
                           placeholder="seu@email.com"
                           required autofocus autocomplete="username">
                </div>
                <button type="submit" class="btn">Enviar Pergaminho de Recuperação</button>
            </form>
        </div>

        {{-- estado de sucesso (aparece após envio) --}}
        @if (session('status'))
        <div class="success-state visible" id="success-state">
            <div class="success-icon">
                <svg viewBox="0 0 28 28" fill="none" stroke="#6EE7B7" stroke-width="1.8">
                    <path d="M4 14l7 7L24 7" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
            <div class="success-title">Pergaminho Enviado!</div>
            <p class="success-text">
                Verifique sua caixa de entrada. O link de recuperação expira em 60 minutos.
            </p>
        </div>
        @endif

        <div class="links">
            Lembrou a senha? <a href="{{ route('login') }}">Voltar ao login</a>
        </div>
    </div>

    <p class="back-link"><a href="{{ url('/') }}">← Voltar ao início</a></p>
</main>

<script>
(function(){
    const c=document.getElementById('sparks');
    for(let i=0;i<18;i++){
        const el=document.createElement('div');el.className='spark';
        el.style.cssText=`left:${Math.random()*100}%;width:${.8+Math.random()*1.8}px;height:${.8+Math.random()*1.8}px;--dx:${(Math.random()-.5)*90}px;animation-duration:${7+Math.random()*9}s;animation-delay:${Math.random()*11}s`;
        el.style.background=Math.random()>.5?'#C9A84C':'#C0441A';
        c.appendChild(el);
    }
})();
</script>
</body>
</html>
