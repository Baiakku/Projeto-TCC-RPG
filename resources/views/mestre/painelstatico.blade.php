<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel do Mestre — RPG D20</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel+Decorative:wght@700&family=Cinzel:wght@400;600&family=Crimson+Pro:ital,wght@0,300;0,400;1,300&display=swap" rel="stylesheet">
    <style>
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        :root{
            --gold:#C9A84C;--gold-lt:#E8C97A;--ember:#C0441A;
            --ink:#0A0A0F;--parchment:#F2E8D5;
            --accent:var(--ember); --accent-glow:rgba(192,68,26,.35);
        }
        html,body{height:100%;background:var(--ink);color:var(--parchment);font-family:'Crimson Pro',Georgia,serif;}
        .bg{
            position:fixed;inset:0;z-index:0;
            background:
                radial-gradient(ellipse 60% 50% at 0% 0%,   rgba(192,68,26,.18) 0%,transparent 60%),
                radial-gradient(ellipse 50% 40% at 100% 80%, rgba(192,68,26,.1)  0%,transparent 55%),
                var(--ink);
        }
        .bg::after{content:'';position:absolute;inset:0;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='400' height='400'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.75' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='400' height='400' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E");opacity:.5;pointer-events:none;}
        .sparks{position:fixed;inset:0;z-index:1;pointer-events:none;overflow:hidden;}
        .spark{position:absolute;bottom:-6px;border-radius:50%;background:var(--ember);animation:rise linear infinite;opacity:0;}
        @keyframes rise{0%{transform:translateY(0) translateX(0) scale(1);opacity:0}10%{opacity:.8}80%{opacity:.3}100%{transform:translateY(-100vh) translateX(var(--dx)) scale(.3);opacity:0}}

        /* ── layout ── */
        .shell{position:relative;z-index:2;display:flex;min-height:100vh;}

        /* sidebar */
        .sidebar{
            width:220px;flex-shrink:0;
            background:rgba(10,10,15,.85);backdrop-filter:blur(12px);
            border-right:1px solid rgba(192,68,26,.2);
            display:flex;flex-direction:column;padding:1.8rem 0;
            position:sticky;top:0;height:100vh;
        }
        .sidebar-logo{padding:0 1.4rem 1.8rem;border-bottom:1px solid rgba(192,68,26,.15);}
        .sidebar-logo svg{width:32px;height:32px;display:block;margin-bottom:.5rem;}
        .sidebar-logo .sname{font-family:'Cinzel Decorative',serif;font-size:.85rem;
            background:linear-gradient(135deg,var(--gold-lt),var(--gold));
            -webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
        .sidebar-logo .srole{font-family:'Cinzel',serif;font-size:.58rem;letter-spacing:.25em;
            text-transform:uppercase;color:rgba(192,68,26,.7);margin-top:.2rem;}

        .nav{flex:1;padding:1.2rem 0;}
        .nav-section{font-family:'Cinzel',serif;font-size:.58rem;letter-spacing:.25em;
            text-transform:uppercase;color:rgba(201,168,76,.35);
            padding:.8rem 1.4rem .3rem;}
        .nav-item{
            display:flex;align-items:center;gap:.75rem;
            padding:.65rem 1.4rem; font-size:.95rem;
            color:rgba(242,232,213,.5);text-decoration:none;
            transition:color .2s,background .2s;cursor:pointer;border:none;background:none;width:100%;
        }
        .nav-item:hover,.nav-item.active{color:var(--parchment);background:rgba(192,68,26,.1);}
        .nav-item.active{border-left:2px solid var(--ember);}
        .nav-item svg{width:16px;height:16px;flex-shrink:0;opacity:.7;}
        .nav-item:hover svg,.nav-item.active svg{opacity:1;}

        .sidebar-footer{padding:1.2rem 1.4rem;border-top:1px solid rgba(192,68,26,.15);}
        .user-chip{display:flex;align-items:center;gap:.75rem;}
        .user-avatar{width:34px;height:34px;border-radius:50%;background:rgba(192,68,26,.2);
            border:1px solid rgba(192,68,26,.35);display:flex;align-items:center;justify-content:center;
            font-family:'Cinzel',serif;font-size:.85rem;color:var(--ember);}
        .user-name{font-size:.9rem;color:rgba(242,232,213,.7);}
        .user-logout{font-size:.75rem;color:rgba(242,232,213,.3);text-decoration:none;
            border-bottom:1px solid rgba(242,232,213,.1);transition:color .2s;}
        .user-logout:hover{color:var(--gold);}

        /* main */
        .main{flex:1;padding:2.4rem 2.8rem;overflow-y:auto;}

        .top-bar{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:2.4rem;gap:1rem;flex-wrap:wrap;}
        .page-title{font-family:'Cinzel',serif;font-size:1.6rem;letter-spacing:.08em;
            background:linear-gradient(135deg,var(--gold-lt),var(--gold));
            -webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
        .page-sub{font-size:.9rem;color:rgba(242,232,213,.4);margin-top:.2rem;font-style:italic;}
        .btn-primary{
            padding:.6rem 1.4rem;
            background:linear-gradient(135deg,#8B4A10,var(--ember),#8B4A10);
            border:1px solid rgba(192,68,26,.5);border-radius:3px;
            color:var(--parchment);font-family:'Cinzel',serif;font-size:.7rem;
            letter-spacing:.15em;text-transform:uppercase;cursor:pointer;
            transition:filter .25s,box-shadow .25s;text-decoration:none;display:inline-block;
        }
        .btn-primary:hover{filter:brightness(1.15);box-shadow:0 0 20px rgba(192,68,26,.4);}

        /* stat cards */
        .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:1rem;margin-bottom:2.2rem;}
        .stat{
            background:rgba(10,10,15,.7);backdrop-filter:blur(8px);
            border:1px solid rgba(192,68,26,.18);border-radius:4px;
            padding:1.2rem 1.4rem;position:relative;overflow:hidden;
        }
        .stat::after{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,transparent,var(--ember),transparent);}
        .stat-value{font-family:'Cinzel Decorative',serif;font-size:2rem;color:var(--gold-lt);line-height:1;}
        .stat-label{font-family:'Cinzel',serif;font-size:.62rem;letter-spacing:.2em;text-transform:uppercase;color:rgba(242,232,213,.4);margin-top:.4rem;}

        /* seção */
        .section-title{
            font-family:'Cinzel',serif;font-size:.75rem;letter-spacing:.25em;
            text-transform:uppercase;color:rgba(201,168,76,.5);
            margin-bottom:1rem;display:flex;align-items:center;gap:.8rem;
        }
        .section-title::after{content:'';flex:1;height:1px;background:linear-gradient(90deg,rgba(201,168,76,.2),transparent);}

        /* lista de campanhas */
        .campaign-list{display:flex;flex-direction:column;gap:.75rem;margin-bottom:2.2rem;}
        .campaign-card{
            background:rgba(10,10,15,.65);backdrop-filter:blur(6px);
            border:1px solid rgba(192,68,26,.15);border-radius:4px;
            padding:1.1rem 1.4rem;display:flex;align-items:center;gap:1.2rem;
            transition:border-color .25s,box-shadow .25s;cursor:pointer;text-decoration:none;
        }
        .campaign-card:hover{border-color:rgba(192,68,26,.4);box-shadow:0 4px 24px rgba(192,68,26,.15);}
        .campaign-icon{width:42px;height:42px;border-radius:50%;background:rgba(192,68,26,.12);
            border:1px solid rgba(192,68,26,.25);display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .campaign-icon svg{width:20px;height:20px;}
        .campaign-info{flex:1;}
        .campaign-name{font-family:'Cinzel',serif;font-size:1rem;color:var(--parchment);}
        .campaign-meta{font-size:.85rem;color:rgba(242,232,213,.4);margin-top:.2rem;}
        .campaign-status{
            font-family:'Cinzel',serif;font-size:.6rem;letter-spacing:.15em;text-transform:uppercase;
            padding:.25rem .7rem;border-radius:99px;
        }
        .status-ativa{background:rgba(5,150,105,.15);border:1px solid rgba(5,150,105,.3);color:#6EE7B7;}
        .status-pausada{background:rgba(201,168,76,.1);border:1px solid rgba(201,168,76,.25);color:var(--gold);}

        /* bestiary quick */
        .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:1rem;}
        @media(max-width:600px){.grid-2{grid-template-columns:1fr}}
        .mini-card{
            background:rgba(10,10,15,.65);border:1px solid rgba(192,68,26,.15);border-radius:4px;
            padding:1rem 1.2rem;display:flex;align-items:center;gap:.9rem;
            transition:border-color .25s;cursor:pointer;
        }
        .mini-card:hover{border-color:rgba(192,68,26,.38);}
        .mini-icon{width:36px;height:36px;border-radius:4px;background:rgba(192,68,26,.1);
            display:flex;align-items:center;justify-content:center;flex-shrink:0;}
        .mini-icon svg{width:18px;height:18px;}
        .mini-name{font-family:'Cinzel',serif;font-size:.88rem;color:var(--parchment);}
        .mini-sub{font-size:.8rem;color:rgba(242,232,213,.4);}

        @keyframes fade-in{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
        .main>*{animation:fade-in .5s ease both;}
        .main>*:nth-child(1){animation-delay:.05s}
        .main>*:nth-child(2){animation-delay:.12s}
        .main>*:nth-child(3){animation-delay:.18s}
        .main>*:nth-child(4){animation-delay:.24s}
        .main>*:nth-child(5){animation-delay:.3s}
    </style>
</head>
<body>
<div class="bg"></div>
<div class="sparks" id="sparks"></div>

<div class="shell">
    <!-- sidebar -->
    <aside class="sidebar">
        <div class="sidebar-logo">
            <svg viewBox="0 0 64 64" fill="none">
                <polygon points="32,4 60,52 4,52" stroke="#C9A84C" stroke-width="1.5" fill="rgba(201,168,76,.06)"/>
                <circle cx="32" cy="34" r="5" stroke="#C9A84C" stroke-width="1.2" fill="rgba(201,168,76,.15)"/>
            </svg>
            <div class="sname">Forjado em D20</div>
            <div class="srole">⚔ Painel do Mestre</div>
        </div>

        <nav class="nav">
            <div class="nav-section">Geral</div>
            <a href="#" class="nav-item active">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="1" y="1" width="6" height="6" rx="1"/><rect x="9" y="1" width="6" height="6" rx="1"/><rect x="1" y="9" width="6" height="6" rx="1"/><rect x="9" y="9" width="6" height="6" rx="1"/></svg>
                Painel
            </a>
            <div class="nav-section">Campanhas</div>
            <a href="#" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 4h12v9a1 1 0 01-1 1H3a1 1 0 01-1-1V4z"/><path d="M5 4V2h6v2"/></svg>
                Minhas Campanhas
            </a>
            <a href="#" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8 2v12M2 8h12"/></svg>
                Nova Campanha
            </a>
            <div class="nav-section">Conteúdo</div>
            <a href="#" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="8" cy="6" r="3"/><path d="M2 14c0-3.3 2.7-6 6-6s6 2.7 6 6"/></svg>
                Bestiário
            </a>
            <a href="#" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 3h10v10H3z"/><path d="M3 7h10M7 3v10"/></svg>
                Mesa Virtual
            </a>
            <a href="#" class="nav-item">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 12L5 5l3 4 2-2 4 5H2z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Notas
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="user-chip">
                <div class="user-avatar">{{ substr(auth()->user()->nome ?? 'M', 0, 1) }}</div>
                <div>
                    <div class="user-name">{{ auth()->user()->nome ?? 'Mestre' }}</div>
                    <a href="{{ route('logout') }}" class="user-logout"
                       onclick="event.preventDefault();document.getElementById('logout-form').submit()">Sair</a>
                </div>
            </div>
            <form id="logout-form" method="POST" action="{{ route('logout') }}" style="display:none">@csrf</form>
        </div>
    </aside>

    <!-- conteúdo -->
    <main class="main">
        <div class="top-bar">
            <div>
                <h1 class="page-title">Salve, Mestre</h1>
                <p class="page-sub">O que você narra hoje?</p>
            </div>
            <a href="#" class="btn-primary">+ Nova Campanha</a>
        </div>

        <!-- stats -->
        <div class="stats">
            <div class="stat">
                <div class="stat-value">3</div>
                <div class="stat-label">Campanhas Ativas</div>
            </div>
            <div class="stat">
                <div class="stat-value">12</div>
                <div class="stat-label">Jogadores</div>
            </div>
            <div class="stat">
                <div class="stat-value">47</div>
                <div class="stat-label">Criaturas</div>
            </div>
            <div class="stat">
                <div class="stat-value">8</div>
                <div class="stat-label">Notas</div>
            </div>
        </div>

        <!-- campanhas -->
        <div class="section-title">Campanhas Recentes</div>
        <div class="campaign-list">
            <a href="#" class="campaign-card">
                <div class="campaign-icon">
                    <svg viewBox="0 0 20 20" fill="none" stroke="#C0441A" stroke-width="1.5"><path d="M3 17V6l7-3 7 3v11"/><path d="M8 17v-5h4v5"/></svg>
                </div>
                <div class="campaign-info">
                    <div class="campaign-name">A Maldição de Strahd</div>
                    <div class="campaign-meta">D&D 5e · 4 jogadores · Sessão 12</div>
                </div>
                <span class="campaign-status status-ativa">Ativa</span>
            </a>
            <a href="#" class="campaign-card">
                <div class="campaign-icon">
                    <svg viewBox="0 0 20 20" fill="none" stroke="#C0441A" stroke-width="1.5"><circle cx="10" cy="10" r="7"/><path d="M10 6v4l3 3"/></svg>
                </div>
                <div class="campaign-info">
                    <div class="campaign-name">Perdidos em Theros</div>
                    <div class="campaign-meta">D&D 5e · 3 jogadores · Sessão 5</div>
                </div>
                <span class="campaign-status status-pausada">Pausada</span>
            </a>
            <a href="#" class="campaign-card">
                <div class="campaign-icon">
                    <svg viewBox="0 0 20 20" fill="none" stroke="#C0441A" stroke-width="1.5"><path d="M4 4l12 12M16 4L4 16"/></svg>
                </div>
                <div class="campaign-info">
                    <div class="campaign-name">Tormenta — O Retorno</div>
                    <div class="campaign-meta">Tormenta20 · 5 jogadores · Sessão 3</div>
                </div>
                <span class="campaign-status status-ativa">Ativa</span>
            </a>
        </div>

        <!-- atalhos -->
        <div class="section-title">Acesso Rápido</div>
        <div class="grid-2">
            <div class="mini-card">
                <div class="mini-icon"><svg viewBox="0 0 18 18" fill="none" stroke="#C0441A" stroke-width="1.5"><circle cx="9" cy="7" r="3"/><path d="M2 17c0-3.9 3.1-7 7-7s7 3.1 7 7"/></svg></div>
                <div><div class="mini-name">Bestiário</div><div class="mini-sub">47 criaturas cadastradas</div></div>
            </div>
            <div class="mini-card">
                <div class="mini-icon"><svg viewBox="0 0 18 18" fill="none" stroke="#C0441A" stroke-width="1.5"><rect x="2" y="2" width="14" height="14" rx="1"/><path d="M2 7h14M7 2v14"/></svg></div>
                <div><div class="mini-name">Mesa Virtual</div><div class="mini-sub">Abrir tabuleiro</div></div>
            </div>
            <div class="mini-card">
                <div class="mini-icon"><svg viewBox="0 0 18 18" fill="none" stroke="#C0441A" stroke-width="1.5"><path d="M4 14V5l5-3 5 3v9l-5 2-5-2z"/></svg></div>
                <div><div class="mini-name">Aventuras</div><div class="mini-sub">Módulos e encontros</div></div>
            </div>
            <div class="mini-card">
                <div class="mini-icon"><svg viewBox="0 0 18 18" fill="none" stroke="#C0441A" stroke-width="1.5"><path d="M3 5h12M3 9h9M3 13h6"/></svg></div>
                <div><div class="mini-name">Notas</div><div class="mini-sub">8 notas de campanha</div></div>
            </div>
        </div>
    </main>
</div>

<script>
(function(){
    const c=document.getElementById('sparks');
    for(let i=0;i<16;i++){
        const el=document.createElement('div');el.className='spark';
        el.style.cssText=`left:${Math.random()*100}%;width:${1+Math.random()*2}px;height:${1+Math.random()*2}px;--dx:${(Math.random()-.5)*80}px;animation-duration:${8+Math.random()*8}s;animation-delay:${Math.random()*10}s`;
        c.appendChild(el);
    }
})();
</script>
</body>
</html>
