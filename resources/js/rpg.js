// ═══════════════════════════════════════════════════════
//  rpg.js — JS global do tema Forjado em D20
// ═══════════════════════════════════════════════════════

// ── 1. Partículas (brasas) ───────────────────────────────────────────────────
export function initSparks(quantidade = 18) {
    const container = document.getElementById('sparks');
    if (!container) return;

    const role    = document.documentElement.dataset.role ?? 'mestre';
    const paletas = {
        mestre:  ['#C9A84C', '#C0441A'],
        jogador: ['#C9A84C', '#E8C97A'],
        criador: ['#6B9FD4', '#C9A84C'],
    };
    const cores = paletas[role] ?? paletas.mestre;

    for (let i = 0; i < quantidade; i++) {
        const el = document.createElement('div');
        el.className = 'spark';
        el.style.cssText = `
            left:              ${Math.random() * 100}%;
            width:             ${0.8 + Math.random() * 2}px;
            height:            ${0.8 + Math.random() * 2}px;
            --dx:              ${(Math.random() - .5) * 100}px;
            animation-duration: ${7 + Math.random() * 9}s;
            animation-delay:    ${Math.random() * 12}s;
        `;
        el.style.background = cores[Math.random() > .5 ? 0 : 1];
        container.appendChild(el);
    }
}

// ── 2. Modal genérico ────────────────────────────────────────────────────────
export function initModal(modalId) {
    const modal = document.getElementById(modalId);
    if (!modal) return;

    // Fecha ao clicar no overlay
    modal.addEventListener('click', e => {
        if (e.target === e.currentTarget) fecharModal(modalId);
    });

    // Fecha com Escape
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && modal.classList.contains('open')) {
            fecharModal(modalId);
        }
    });
}

export function abrirModal(modalId) {
    document.getElementById(modalId)?.classList.add('open');
}

export function fecharModal(modalId) {
    document.getElementById(modalId)?.classList.remove('open');
}

// ── 3. Copiar para área de transferência ─────────────────────────────────────
export function copiarTexto(texto, btnId, labelOriginal = 'Copiar') {
    navigator.clipboard.writeText(texto).then(() => {
        const btn = document.getElementById(btnId);
        if (!btn) return;
        const original = btn.textContent;
        btn.textContent = '✓ Copiado!';
        btn.style.color        = '#6EE7B7';
        btn.style.borderColor  = 'rgba(5,150,105,.4)';
        setTimeout(() => {
            btn.textContent       = labelOriginal || original;
            btn.style.color       = '';
            btn.style.borderColor = '';
        }, 2000);
    }).catch(() => {
        // fallback para navegadores sem clipboard API
        const ta = document.createElement('textarea');
        ta.value = texto;
        ta.style.position = 'fixed';
        ta.style.opacity  = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
    });
}

// ── 4. Contador de caracteres ────────────────────────────────────────────────
export function bindCounter(inputId, countId, max) {
    const el = document.getElementById(inputId);
    const ct = document.getElementById(countId);
    if (!el || !ct) return;

    const update = () => {
        const n = el.value.length;
        ct.textContent = `${n} / ${max}`;
        ct.className   = 'char-count'
            + (n > max * .97 ? ' danger' : n > max * .87 ? ' warn' : '');
    };

    el.addEventListener('input', update);
    update(); // inicializa com valor já preenchido (ex: old() do Laravel)
}

// ── 5. Flash messages com auto-dismiss ───────────────────────────────────────
export function initAlerts(duracaoMs = 5000) {
    document.querySelectorAll('.alert').forEach(alert => {
        setTimeout(() => {
            alert.style.transition = 'opacity .4s, transform .4s';
            alert.style.opacity    = '0';
            alert.style.transform  = 'translateY(-8px)';
            setTimeout(() => alert.remove(), 400);
        }, duracaoMs);
    });
}

// ── 6. Confirmar exclusão (modal genérico de delete) ─────────────────────────
export function initDeleteModal(modalId = 'modal-del') {
    initModal(modalId);

    window.confirmarExclusao = (id, nome) => {
        const nomeEl = document.getElementById('modal-nome-item');
        const btnEl  = document.getElementById('btn-del-confirm');
        if (nomeEl) nomeEl.textContent = `"${nome}"`;
        if (btnEl)  btnEl.onclick = () => document.getElementById(`form-del-${id}`)?.submit();
        abrirModal(modalId);
    };

    window.fecharModalDel = () => fecharModal(modalId);
}

// ── Inicialização global ─────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    initSparks();
    initAlerts();
    initDeleteModal('modal-del');
});