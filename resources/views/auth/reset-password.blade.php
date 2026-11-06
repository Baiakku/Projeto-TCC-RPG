<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    @include('partials.alto-contraste-estilo')
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nova Senha — RPG D20</title>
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

        .steps { display:flex; align-items:center; gap:0; margin-bottom:1.8rem; }
        .step-item { display:flex; flex-direction:column; align-items:center; gap:.4rem; flex:1; }
        .step-circle { width:28px; height:28px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-family:'Cinzel',serif; font-size:.75rem; }
        .step-active .step-circle { background:var(--ember); color:var(--parchment); box-shadow:0 0 12px rgba(192,68,26,.4); }
        .step-done .step-circle { background:rgba(5,150,105,.2); border:1px solid rgba(5,150,105,.4); color:#6EE7B7; }
        .step-pending .step-circle { background:rgba(255,255,255,.05); border:1px solid rgba(255,255,255,.1); color:rgba(242,232,213,.3); }
        .step-label { font-family:'Cinzel',serif; font-size:.58rem; letter-spacing:.12em; text-transform:uppercase; }
        .step-active .step-label { color:var(--gold); }
        .step-done .step-label   { color:rgba(110,231,183,.7); }
        .step-pending .step-label { color:rgba(242,232,213,.25); }
        .step-line { flex:1; height:1px; background:rgba(255,255,255,.08); margin-bottom:1.2rem; align-self:flex-start; margin-top:14px; }
        .step-line-done { background:rgba(5,150,105,.3); }

        .card-icon { width:64px; height:64px; border-radius:50%; background:rgba(5,150,105,.1); border:1px solid rgba(5,150,105,.25); display:flex; align-items:center; justify-content:center; margin:0 auto 1.4rem; }
        .card-icon svg { width:30px; height:30px; }
        .card-title { font-family:'Cinzel',serif; font-size:1.05rem; letter-spacing:.15em; text-transform:uppercase; color:var(--gold-lt); text-align:center; margin-bottom:.4rem; }
        .card-subtitle { font-size:.92rem; color:rgba(242,232,213,.4); text-align:center; font-style:italic; line-height:1.6; margin-bottom:1.8rem; }

        .field { margin-bottom:1.3rem; }
        label { display:block; font-family:'Cinzel',serif; font-size:.68rem; letter-spacing:.2em; text-transform:uppercase; color:rgba(201,168,76,.6); margin-bottom:.5rem; }
        input[type="email"], input[type="password"] { width:100%; padding:.75rem 1rem; background:rgba(255,255,255,.04); border:1px solid rgba(201,168,76,.2); border-radius:3px; color:var(--parchment); font-family:'Crimson Pro',serif; font-size:1rem; outline:none; transition:border-color .25s, box-shadow .25s; }
        input:focus { border-color:rgba(201,168,76,.55); box-shadow:0 0 0 3px rgba(201,168,76,.08); }
        input::placeholder { color:rgba(242,232,213,.22); }

        .strength-bar { display:flex; gap:4px; margin-top:.5rem; }
        .strength-seg { flex:1; height:3px; border-radius:99px; background:rgba(255,255,255,.08); transition:background .3s; }
        .strength-label { font-size:.72rem; color:rgba(242,232,213,.35); margin-top:.35rem; font-style:italic; }

        .btn { width:100%; padding:.85rem; background:linear-gradient(135deg,#8B4A10,var(--ember),#8B4A10); border:1px solid rgba(192,68,26,.5); border-radius:3px; color:var(--parchment); font-family:'Cinzel',serif; font-size:.8rem; letter-spacing:.2em; text-transform:uppercase; cursor:pointer; transition:filter .25s, box-shadow .25s; margin-top:.4rem; }
        .btn:hover { filter:brightness(1.15); box-shadow:0 0 24px rgba(192,68,26,.4); }

        .error-msg { background:rgba(192,68,26,.15); border:1px solid rgba(192,68,26,.3); border-radius:3px; padding:.65rem .9rem; font-size:.88rem; color:#F4A07A; margin-bottom:1.2rem; }
        .error-field { font-size:.8rem; color:#F4A07A; margin-top:.35rem; }
        .links { text-align:center; margin-top:1.2rem; font-size:.88rem; color:rgba(242,232,213,.35); }
        .links a { color:var(--gold); text-decoration:none; border-bottom:1px solid rgba(201,168,76,.25); transition:color .2s; }
        .links a:hover { color:var(--gold-lt); }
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
        {{-- steps: 1 e 2 concluídos, 3 ativo --}}
        <div class="steps">
            <div class="step-item step-done">
                <div class="step-circle">✓</div>
                <div class="step-label">E-mail</div>
            </div>
            <div class="step-line step-line-done"></div>
            <div class="step-item step-done">
                <div class="step-circle">✓</div>
                <div class="step-label">Código</div>
            </div>
            <div class="step-line step-line-done"></div>
            <div class="step-item step-active">
                <div class="step-circle">3</div>
                <div class="step-label">Nova Senha</div>
            </div>
        </div>

        <div class="card-icon">
            <svg viewBox="0 0 30 30" fill="none" stroke="#6EE7B7" stroke-width="1.5">
                <path d="M10 13V9a5 5 0 0110 0v4"/>
                <rect x="7" y="13" width="16" height="13" rx="2"/>
                <path d="M13 20l2 2 4-4" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>

        <h2 class="card-title">Forjar Nova Senha</h2>
        <p class="card-subtitle">Escolha uma senha forte para<br>proteger sua aventura</p>

        @if ($errors->any())
            <div class="error-msg">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('password.store') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            <div class="field">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email"
                       value="{{ old('email', $request->email) }}"
                       placeholder="seu@email.com" required autocomplete="username">
                @error('email') <div class="error-field">{{ $message }}</div> @enderror
            </div>

            <div class="field">
                <label for="password">Nova Senha</label>
                <input type="password" id="password" name="password"
                       placeholder="Mín. 8 caracteres"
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
                <label for="password_confirmation">Confirmar Nova Senha</label>
                <input type="password" id="password_confirmation"
                       name="password_confirmation"
                       placeholder="Repita a senha"
                       required autocomplete="new-password">
            </div>

            <button type="submit" class="btn">Salvar Nova Senha</button>
        </form>

        <div class="links">
            <a href="{{ route('login') }}">← Voltar ao login</a>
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
function checkStrength(v) {
    const segs=[document.getElementById('s1'),document.getElementById('s2'),document.getElementById('s3'),document.getElementById('s4')];
    const label=document.getElementById('strength-label');
    let score=0;
    if(v.length>=8) score++;
    if(/[A-Z]/.test(v)) score++;
    if(/[0-9]/.test(v)) score++;
    if(/[^A-Za-z0-9]/.test(v)) score++;
    const colors=['#C0441A','#D97706','#C9A84C','#059669'];
    const labels=['Fraca','Razoável','Boa','Forte'];
    segs.forEach((s,i)=>s.style.background=i<score?colors[score-1]:'rgba(255,255,255,.08)');
    label.textContent=v.length?labels[score-1]??'—':'—';
    label.style.color=v.length?colors[score-1]:'rgba(242,232,213,.3)';
}
</script>
</body>
</html>
