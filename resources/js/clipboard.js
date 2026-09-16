// Copiar texto pra área de transferência -- compartilhado entre os 2 bundles
// do Vite (app.js do layout autenticado, rpg.js do layout de convidado), já
// que ambos têm botão de copiar em algum lugar (ver vite.config.js).
//
// `navigator.clipboard` só existe em contexto seguro (HTTPS, ou "localhost"
// literal -- um IP de rede tipo 192.168.x.x já NÃO conta) -- em qualquer
// outro contexto o objeto inteiro é `undefined`, não uma Promise que
// rejeita. Por isso o fallback precisa ser um `if` ANTES de chamar
// `.writeText()`, nunca só um `.catch()`: `undefined.writeText(...)` lança
// TypeError na hora (fora de qualquer Promise), então um `.catch()` nunca
// chegaria a rodar -- é exatamente esse descuido que fazia o botão "Copiar
// código" da campanha (resources/views/mestre/campanhas/{show,edit}.blade.php)
// não fazer nada, sem erro visível nenhum, fora de localhost/HTTPS.
export function copiarParaClipboard(texto) {
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(texto);
    }

    return new Promise((resolve, reject) => {
        try {
            const ta = document.createElement('textarea');
            ta.value = texto;
            ta.style.position = 'fixed';
            ta.style.opacity  = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            resolve();
        } catch (e) {
            reject(e);
        }
    });
}
