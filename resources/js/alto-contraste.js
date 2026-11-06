// Modo "alto contraste" -- pensado pra apresentar em projetor (fundo opaco
// sólido, texto/borda sempre na opacidade máxima, sem blur/ruído/partículas
// que somem ou ficam borradas numa tela grande/com iluminação ruim). É uma
// preferência puramente visual do navegador de quem está vendo -- por isso
// localStorage em vez de salvar no servidor: não precisa sincronizar entre
// abas, dispositivos ou usuários, e precisa continuar funcionando mesmo se o
// Livewire não tiver terminado de inicializar ainda.
const CHAVE = 'altoContraste';

export function altoContrasteAtivo() {
    try {
        return localStorage.getItem(CHAVE) === '1';
    } catch {
        return false;
    }
}

export function aplicarAltoContraste(ativo) {
    document.documentElement.classList.toggle('alto-contraste', ativo);
    try {
        localStorage.setItem(CHAVE, ativo ? '1' : '0');
    } catch {
        // localStorage bloqueado (aba anônima/política do navegador) -- o
        // toggle ainda funciona pra sessão atual, só não persiste entre
        // páginas. Sem throw: não é motivo pra quebrar o resto da página.
    }

    // A maior parte da página reage sozinha (CSS puro em app.css, via a
    // classe no <html>). Mas a grade quadrada/hexagonal da mesa virtual e
    // dos editores de layout/estrutura é desenhada em JS (cor/opacidade
    // bakeadas num SVG data-URI, não dá pra sobrescrever com CSS) por um
    // componente Alpine DIFERENTE do botão que fica na sidebar -- esse
    // evento é a ponte: cada um desses componentes escuta e atualiza sua
    // própria cópia reativa de "altoContraste" (ver x-init deles).
    window.dispatchEvent(new CustomEvent('alto-contraste-mudou', { detail: { ativo } }));
}

export function alternarAltoContraste() {
    const novo = !document.documentElement.classList.contains('alto-contraste');
    aplicarAltoContraste(novo);
    return novo;
}
