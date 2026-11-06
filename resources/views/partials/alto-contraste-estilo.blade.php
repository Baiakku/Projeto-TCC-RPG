{{--
    Modo "alto contraste" pras telas de ANTES do login (inicial, escolha
    de caminho, login, cadastro, recuperar/trocar senha) -- essas 6 são
    páginas <html> totalmente avulsas, cada uma com o próprio <style>
    inline, sem nada em comum com o app autenticado (que usa Tailwind +
    components/layouts/app.blade.php, resolvido à parte em resources/css/
    app.css). Aqui não tem Tailwind pra fazer seletor [class*="..."] em
    cima -- é um vocabulário pequeno e fixo de classes escritas à mão
    (.card, .btn, .links, .sparks etc, repetidas quase iguais entre as 6
    telas), então os overrides abaixo listam essas classes direto. Uma
    classe que não existe numa tela específica simplesmente não casa com
    nada -- por isso dá pra usar o MESMO parcial nas 6, mesmo cada uma só
    usando um subconjunto do vocabulário.

    Incluído 2x por página -- ver partials/alto-contraste-botao.blade.php
    pro botão em si (ele vai no <body>, não aqui).
--}}
<script>
    try {
        if (localStorage.getItem('altoContraste') === '1') {
            document.documentElement.classList.add('alto-contraste');
        }
    } catch (e) {}
</script>
<style>
    html.alto-contraste body { background: #000 !important; }

    html.alto-contraste .bg,
    html.alto-contraste .bg::after,
    html.alto-contraste .sparks,
    html.alto-contraste .brasas {
        display: none !important;
    }

    html.alto-contraste .card,
    html.alto-contraste .steps,
    html.alto-contraste .error-msg,
    html.alto-contraste .status-msg {
        background: #000 !important;
        backdrop-filter: none !important;
        border-color: var(--gold) !important;
    }
    html.alto-contraste .card::before,
    html.alto-contraste .card::after {
        opacity: 1 !important;
    }

    html.alto-contraste .card-mestre  { --card-border: #C0441A; --card-ring: rgba(192,68,26,.35); }
    html.alto-contraste .card-jogador { --card-border: #C9A84C; --card-ring: rgba(201,168,76,.35); }
    html.alto-contraste .card-criador { --card-border: #6B9FD4; --card-ring: rgba(80,120,180,.35); }

    html.alto-contraste .logo-sub,
    html.alto-contraste .subtitle,
    html.alto-contraste .card-subtitle,
    html.alto-contraste .card-desc,
    html.alto-contraste .greeting,
    html.alto-contraste .greeting strong,
    html.alto-contraste .prompt,
    html.alto-contraste .field-hint,
    html.alto-contraste .links,
    html.alto-contraste .back-link,
    html.alto-contraste .footer-link,
    html.alto-contraste label,
    html.alto-contraste input::placeholder,
    html.alto-contraste .role-name,
    html.alto-contraste .terms-row span,
    html.alto-contraste .strength-label,
    html.alto-contraste .step-label {
        color: #f5f5f0 !important;
        opacity: 1 !important;
    }

    html.alto-contraste .links a,
    html.alto-contraste .back-link a,
    html.alto-contraste .footer-link a,
    html.alto-contraste .terms-row a,
    html.alto-contraste .card-cta {
        color: var(--gold-lt) !important;
        opacity: 1 !important;
    }

    html.alto-contraste input[type="email"],
    html.alto-contraste input[type="password"],
    html.alto-contraste input[type="text"] {
        background: #000 !important;
        border-color: var(--gold) !important;
    }

    html.alto-contraste .role-label,
    html.alto-contraste .divider-ornament span,
    html.alto-contraste .ornament span,
    html.alto-contraste .step-line {
        background: var(--gold) !important;
        border-color: var(--gold) !important;
        opacity: .9 !important;
    }

    html.alto-contraste .strength-seg,
    html.alto-contraste .step-pending .step-circle {
        background: rgba(245,245,240,.3) !important;
        border-color: rgba(245,245,240,.3) !important;
    }
</style>
