<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel do Jogador — RPG D20</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel+Decorative:wght@700&family=Cinzel:wght@400;600&family=Crimson+Pro:ital,wght@0,300;0,400;1,300&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{--gold:#C9A84C;--gold-lt:#E8C97A;--ink:#0A0A0F;--parchment:#F2E8D5;--accent:#C9A84C;}
        html,body{height:100%;background:var(--ink);color:var(--parchment);font-family:'Crimson Pro',Georgia,serif;}
        .bg{position:fixed;inset:0;z-index:0;background:
            radial-gradient(ellipse 60% 50% at 0% 0%,   rgba(201,168,76,.12) 0%,transparent 60%),
            radial-gradient(ellipse 50% 40% at 100% 80%, rgba(201,168,76,.07) 0%,transparent 55%),var(--ink);}
        .bg::after{content:'';position:absolute;inset:0;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='400' height='400'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.75' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='400' height='400' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E");opacity:.5;pointer-events:none;}
        .sparks{position:fixed;inset:0;z-index:1;pointer-events:none;overflow:hidden;}
        .spark{position:absolute;bottom:-6px;border-radius:50%;background:var(--gold);animation:rise linear infinite;opacity:0;}
        @keyframes rise{0%{transform:translateY(0) translateX(0) scale(1);opacity:0}10%{opacity:.7}80%{opacity:.2}100%{transform:translateY(-100vh) translateX(var(--dx)) scale(.3);opacity:0}}
        .shell{position:relative;z-index:2;display:flex;min-height:100vh;}

        .sidebar{width:220px;flex-shrink:0;background:rgba(10,10,15,.85);backdrop-filter:blur(12px);
            border-right:1px solid rgba(201,168,76,.15);display:flex;flex-direction:column;
            padding:1.8rem 0;position:sticky;top:0;height:100vh;}
        .sidebar-logo{padding:0 1.4rem 1.8rem;border-bottom:1px solid rgba(201,168,76,.12);}
        .sidebar-logo svg{width:32px;height:32px;display:block;margin-bottom:.5rem;}
        .sname{font-family:'Cinzel Decorative',serif;font-size:.85rem;
            background:linear-gradient(135deg,var(--gold-lt),var(--gold));
            -webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
        .srole{font-family:'Cinzel',serif;font-size:.58rem;letter-spacing:.25em;
            text-transform:uppercase;color:rgba(201,168,76,.5);margin-top:.2rem;}
        .nav{flex:1;padding:1.2rem 0;}
        .nav-section{font-family:'Cinzel',serif;font-size:.58rem;letter-spacing:.25em;
            text-transform:uppercase;color:rgba(201,168,76,.3);padding:.8rem 1.4rem .3rem;}
        .nav-item{display:flex;align-items:center;gap:.75rem;padding:.65rem 1.4rem;font-size:.95rem;
            color:rgba(242,232,213,.5);text-decoration:none;transition:color .2s,background .2s;
            cursor:pointer;border:none;background:none;width:100%;}
        .nav-item:hover,.nav-item.active{color:var(--parchment);background:rgba(201,168,76,.07);}
        .nav-item.active{border-left:2px solid var(--gold);}
        .nav-item svg{width:16px;height:16px;flex-shrink:0;opacity:.7;}
        .nav-item:hover svg,.nav-item.active svg{opacity:1;}
        .sidebar-footer{padding:1.2rem 1.4rem;border-top:1px solid rgba(201,168,76,.12);}
        .user-chip{display:flex;align-items:center;gap:.75rem;}
        .user-avatar{width:34px;height:34px;border-radius:50%;background:rgba(201,168,76,.12);
            border:1px solid rgba(201,168,76,.3);display:flex;align-items:center;justify-content:center;
            font-family:'Cinzel',serif;font-size:.85rem;color:var(--gold);}
        .user-name{font-size:.9rem;color:rgba(242,232,213,.7);}
        .user-logout{font-size:.75rem;color:rgba(242,232,213,.3);text-decoration:none;
            border-bottom:1px solid rgba(242,232,213,.1);transition:color .2s;}
        .user-logout:hover{color:var(--gold);}

        .main{flex:1;padding:2.4rem 2.8rem;overflow-y:auto;}
        .top-bar{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:2.4rem;gap:1rem;flex-wrap:wrap;}
        .page-title{font-family:'Cinzel',serif;font-size:1.6rem;letter-spacing:.08em;
            background:linear-gradient(135deg,var(--gold-lt),var(--gold));
            -webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
        .page-sub{font-size:.9rem;color:rgba(242,232,213,.4);margin-top:.2rem;font-style:italic;}
        .btn-primary{padding:.6rem 1.4rem;
            background:linear-gradient(135deg,#7A6020,var(--gold),#7A6020);
            border:1px solid rgba(201,168,76,.45);border-radius:3px;
            color:var(--ink);font-family:'Cinzel',serif;font-size:.7rem;
            letter-spacing:.15em;text-transform:uppercase;cursor:pointer;
            transition:filter .25s,box-shadow .25s;text-decoration:none;display:inline-block;font-weight:700;}
        .btn-primary:hover{filter:brightness(1.1);box-shadow:0 0 20px rgba(201,168,76,.3);}

        .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem;margin-bottom:2.2rem;}
        .stat{background:rgba(10,10,15,.7);backdrop-filter:blur(8px);
            border:1px solid rgba(201,168,76,.15);border-radius:4px;padding:1.2rem 1.4rem;position:relative;overflow:hidden;}
        .stat::after{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,transparent,var(--gold),transparent);}
        .stat-value{font-family:'Cinzel Decorative',serif;font-size:2rem;color:var(--gold-lt);line-height:1;}
        .stat-label{font-family:'Cinzel',serif;font-size:.62rem;letter-spacing:.2em;text-transform:uppercase;color:rgba(242,232,213,.4);margin-top:.4rem;}

        .section-title{font-family:'Cinzel',serif;font-size:.75rem;letter-spacing:.25em;
            text-transform:uppercase;color:rgba(201,168,76,.5);
            margin-bottom:1rem;display:flex;align-items:center;gap:.8rem;}
        .section-title::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(201,168,76,.2),transparent);}

        /* personagens */
        .char-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:1rem;margin-bottom:2.2rem;}
        .char-card{background:rgba(10,10,15,.7);border:1px solid rgba(201,168,76,.15);border-radius:4px;
            padding:1.4rem;display:flex;flex-direction:column;align-items:center;gap:.8rem;
            cursor:pointer;text-decoration:none;transition:border-color .25s,transform .25s,box-shadow .25s;position:relative;overflow:hidden;}
        .char-card::before,.char-card::after{content:'';position:absolute;width:12px;height:12px;border-color:var(--gold);border-style:solid;opacity:.3;transition:opacity .25s,width .25s,height .25s;}
        .char-card::before{top:7px;left:7px;border-width:1px 0 0 1px;}
        .char-card::after{bottom:7px;right:7px;border-width:0 1px 1px 0;}
        .char-card:hover{border-color:rgba(201,168,76,.45);transform:translateY(-4px);box-shadow:0 12px 40px rgba(201,168,76,.12);}
        .char-card:hover::before,.char-card:hover::after{opacity:1;width:18px;height:18px;}
        .char-avatar{width:60px;height:60px;border-radius:50%;background:rgba(201,168,76,.1);
            border:1px solid rgba(201,168,76,.3);display:flex;align-items:center;justify-content:center;}
        .char-avatar svg{width:28px;height:28px;}
        .char-name{font-family:'Cinzel',serif;font-size:.95rem;color:var(--parchment);text-align:center;}
        .char-class{font-size:.82rem;color:rgba(242,232,213,.4);text-align:center;}
        .char-level{font-family:'Cinzel',serif;font-size:.65rem;letter-spacing:.15em;
            color:var(--gold);text-transform:uppercase;}
        .char-new{border-style:dashed;background:transparent;}
        .char-new .char-name{color:rgba(242,232,213,.3);}
        .char-new .plus{font-size:2rem;color:rgba(201,168,76,.25);}

        /* campanhas */
        .campaign-list{display:flex;flex-direction:column;gap:.75rem;margin-bottom:2.2rem;}
        .campaign-card{background:rgba(10,10,15,.65);border:1px solid rgba(201,168,76,.12);border-radius:4px;
            padding:1rem 1.4rem;display:flex;align-items:center;gap:1.2rem;
            transition:border-color .25s,box-shadow .25s;cursor:pointer;text-decoration:none;}
        .campaign-card:hover{border-color:rgba(201,168,76,.35);box-shadow:0 4px 20px rgba(201,168,76,.1);}
        .camp-icon{width:40px;height:40px;border-radius:50%;background:rgba(201,168,76,.08);
            border:1px solid rgba(201,168,76,.2);display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .camp-icon svg{width:18px;height:18px;}
        .camp-name{font-family:'Cinzel',serif;font-size:.95rem;color:var(--parchment);}
        .camp-meta{font-size:.83rem;color:rgba(242,232,213,.4);margin-top:.15rem;}
        .camp-role{font-family:'Cinzel',serif;font-size:.6rem;letter-spacing:.15em;
            padding:.2rem .6rem;border-radius:99px;
            background:rgba(201,168,76,.1);border:1px solid rgba(201,168,76,.25);color:var(--gold);}

        @keyframes fade-in{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
        .main>*{animation:fade-in .5s ease both;}
        .main>*:nth-child(1){animation-delay:.05s}.main>*:nth-child(2){animation-delay:.12s}
        .main>*:nth-child(3){animation-delay:.18s}.main>*:nth-child(4){animation-delay:.24s}
        .main>*:nth-child(5){animation-delay:.3s}.main>*:nth-child(6){animation-delay:.36s}
    </style>
</head>
<body>
<div class="bg"></div>
<div class="sparks" id="sparks"></div>
<div class="shell">
    <aside class="sidebar">
        <div class="sidebar-logo">
            <svg viewBox="0 0 64 64" fill="none">
                <polygon points="32,4 60,52 4,52" stroke="#C9A84C" stroke-width="1.5" fill="rgba(201,168,76,.06)"/>
                <circle cx="32" cy="34" r="5" stroke="#C9A84C" stroke-width="1.2" fill="rgba(201,168,76,.15)"/>
            </svg>
            <div class="sname">Forjado em D20</div>
            <div class="srole">🛡 Painel do Jogador</div>
        </div>
        <nav class="nav">
            <div class="nav-section">Geral</div>
            <a href="{{ route('jogador.painel') }}" class="nav-item active">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1" y="1" width="6" height="6" rx="1"/><rect x="9" y="1" width="6" height="6" rx="1"/><rect x="1" y="9" width="6" height="6" rx="1"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
                Painel
            </a>
            <div class="nav-section">Personagens</div>
            <a href="{{ route('jogador.personagens.index') }}" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="8" cy="5" r="3"/><path d="M2 15c0-3.3 2.7-6 6-6s6 2.7 6 6"/></svg>
                Meus Personagens
            </a>
            <a href="{{ route('jogador.personagens.create') }}" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8 2v12M2 8h12"/></svg>
                Novo Personagem
            </a>
            <div class="nav-section">Campanhas</div>
            <a href="#" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 4h12v9a1 1 0 01-1 1H3a1 1 0 01-1-1V4z"/></svg>
                Minhas Campanhas
            </a>
            <div class="nav-section">Outros</div>
            <a href="{{-- route('jogador.notas.index') --}}" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 5h10M3 9h7M3 13h5"/></svg>
                Notas
            </a>
            <div class="nav-section">Tela Inicial</div>
            <a href="{{ route('home') }}" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1" y="1" width="6" height="6" rx="1"/><rect x="9" y="1" width="6" height="6" rx="1"/><rect x="1" y="9" width="6" height="6" rx="1"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
                Escolha de visão
            </a>
        </nav>
        <div class="sidebar-footer">
            <div class="user-chip">
                <div class="user-avatar">{{ substr(auth()->user()->name ?? 'J', 0, 1) }}</div>
                <div>
                    <div class="user-name">{{ auth()->user()->name ?? 'Jogador' }}</div>
                    <a href="{{ route('logout') }}" class="user-logout"
                       onclick="event.preventDefault();document.getElementById('logout-form').submit()">Sair</a>
                </div>
            </div>
            <form id="logout-form" method="POST" action="{{ route('logout') }}" style="display:none">@csrf</form>
        </div>
    </aside>

    <main class="main">
        {{-- Mensagens de feedback --}}
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('erro'))
            <div class="alert alert-error">{{ session('erro') }}</div>
        @endif
        <div class="top-bar">
            <div>
                <h1 class="page-title">Bem-vindo, Aventureiro</h1>
                <p class="page-sub">Qual herói você é hoje?</p>
            </div>
            <a href="{{ route('jogador.personagens.create') }}" class="btn-primary">+ Novo Personagem</a>
        </div>

        <div class="stats">
            <div class="stat">
                <div class="stat-value">{{ $totalPersonagens }}</div>
                <div class="stat-label">Personagens</div>
            </div>
            <div class="stat">
                <div class="stat-value">{{ $totalCampanhas }}</div>
                <div class="stat-label">Campanhas</div>
            </div>
            <div class="stat">
                <div class="stat-value">{{ $totalSessoes }}</div>
                <div class="stat-label">Sessões Jogadas</div>
            </div>
            <div class="stat">
                <div class="stat-value">{{ $totalNotas }}</div>
                <div class="stat-label">Notas</div>
            </div>
        </div>

        <div class="section-title">Meus Personagens</div>
        <div class="char-grid">
            @forelse ($personagens as $personagem)
            <a href="{{ route('jogador.personagens.show', $personagem) }}" class="char-card">
                <div class="char-avatar"><svg viewBox="0 0 28 28" fill="none" stroke="#C9A84C" stroke-width="1.3"><path d="M10 24V16l4-8 4 8v8"/><path d="M6 24h16"/><circle cx="14" cy="6" r="3"/></svg></div>
                    <div class="char-name">{{ $personagem->nome }}</div>
                <div class="char-class">Guerreiro · Elfo</div>
                <div class="char-level">Nível 7</div>
            </a>
            @empty
            <div class="empty-state">
                    Nenhuma personagem ainda.
                    <a href="{{ route('jogador.personagens.create') }}" style="color:var(--gold)">
                        Crie a primeira!
                    </a>
                </div>
                
            @endforelse
            <a href="#" class="char-card">
                <div class="char-avatar"><svg viewBox="0 0 28 28" fill="none" stroke="#C9A84C" stroke-width="1.3"><path d="M10 24V16l4-8 4 8v8"/><path d="M6 24h16"/><circle cx="14" cy="6" r="3"/></svg></div>
                <div class="char-name">Aldric</div>
                <div class="char-class">Guerreiro · Elfo</div>
                <div class="char-level">Nível 7</div>
            </a>
            <a href="#" class="char-card">
                <div class="char-avatar"><svg viewBox="0 0 28 28" fill="none" stroke="#C9A84C" stroke-width="1.3"><path d="M14 4l3 8h8l-6 5 2 8-7-5-7 5 2-8-6-5h8z"/></svg></div>
                <div class="char-name">Sylaveth</div>
                <div class="char-class">Mago · Humano</div>
                <div class="char-level">Nível 5</div>
            </a>
            <a href="#" class="char-card">
                <div class="char-avatar"><svg viewBox="0 0 28 28" fill="none" stroke="#C9A84C" stroke-width="1.3"><path d="M14 4C14 4 6 10 6 17a8 8 0 0016 0c0-7-8-13-8-13z"/></svg></div>
                <div class="char-name">Brenn</div>
                <div class="char-class">Druida · Anão</div>
                <div class="char-level">Nível 3</div>
            </a>
            <a href="#" class="char-card char-new">
                <div class="plus">+</div>
                <div class="char-name">Criar personagem</div>
            </a>
        </div>

        <div class="section-title">Campanhas em Andamento</div>
        <div class="campaign-list">
            @forelse ($campanhas as $campanha)
            <a href="{{-- route('jogador.campanhas.show') --}}" class="campaign-card">
                <div class="camp-icon"><svg viewBox="0 0 18 18" fill="none" stroke="#C9A84C" stroke-width="1.4"><path d="M2 16V8l7-4 7 4v8"/><path d="M7 16v-5h4v5"/></svg></div>
                <div style="flex:1">
                    <div class="char-name">{{ $campanha->nome }}</div>
                    <div class="camp-meta">Mestre: {{ $campanha->mestre->user->nome }} · Sessão {{ $campanha->sessoes_count }} · {{ $campanha->sistema->nome }}</div>
                </div>
                <span class="camp-role">Jogador</span>
            </a>

            @empty
            <div class="empty-state">
                    Nenhuma campanha ainda.
                    <a href="{{ route('jogador.personagens.create') }}" style="color:var(--gold)">
                        Entre na primeira!
                    </a>
                </div>
                
            @endforelse
            <a href="#" class="campaign-card">
                <div class="camp-icon"><svg viewBox="0 0 18 18" fill="none" stroke="#C9A84C" stroke-width="1.4"><path d="M2 16V8l7-4 7 4v8"/><path d="M7 16v-5h4v5"/></svg></div>
                <div style="flex:1">
                    <div class="camp-name">A Maldição de Strahd</div>
                    <div class="camp-meta">Mestre: Rodrigo · Sessão 12 · D&D 5e</div>
                </div>
                <span class="camp-role">Jogador</span>
            </a>
            <a href="#" class="campaign-card">
                <div class="camp-icon"><svg viewBox="0 0 18 18" fill="none" stroke="#C9A84C" stroke-width="1.4"><circle cx="9" cy="9" r="6"/><path d="M9 5v4l3 3"/></svg></div>
                <div style="flex:1">
                    <div class="camp-name">Tormenta — O Retorno</div>
                    <div class="camp-meta">Mestre: Ana · Sessão 3 · Tormenta20</div>
                </div>
                <span class="camp-role">Jogador</span>
            </a>
        </div>
    </main>
</div>
<script>
(function(){
    const c=document.getElementById('sparks');
    for(let i=0;i<16;i++){
        const el=document.createElement('div');el.className='spark';
        el.style.cssText=`left:${Math.random()*100}%;width:${1+Math.random()*1.5}px;height:${1+Math.random()*1.5}px;--dx:${(Math.random()-.5)*80}px;animation-duration:${8+Math.random()*9}s;animation-delay:${Math.random()*10}s`;
        el.style.background=Math.random()>.5?'#C9A84C':'#E8C97A';
        c.appendChild(el);
    }
})();
</script>
</body>
</html>
