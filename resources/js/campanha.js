// ═══════════════════════════════════════════════════════
//  campanhas.js — JS específico do CRUD de campanhas
// ═══════════════════════════════════════════════════════
import { bindCounter, copiarTexto } from './rpg.js';

// ── Busca com debounce ───────────────────────────────────────────────────────
function initBusca() {
    const input = document.querySelector('.search-input');
    if (!input) return;

    let debounce;
    input.addEventListener('input', () => {
        clearTimeout(debounce);
        debounce = setTimeout(() => {
            document.getElementById('search-form')?.submit();
        }, 300);
    });
}

// ── Preview do sistema no select ─────────────────────────────────────────────
function initSistemaPreview(sistemas) {
    const select  = document.getElementById('sistema_id');
    const preview = document.getElementById('sistema-preview');
    const nomeEl  = document.getElementById('preview-nome');
    const descEl  = document.getElementById('preview-desc');

    if (!select || !preview) return;

    const mostrar = () => {
        const id      = parseInt(select.value);
        const sistema = sistemas.find(s => s.id === id);
        if (sistema) {
            if (nomeEl) nomeEl.textContent = sistema.nome;
            if (descEl) descEl.textContent = sistema.descricao ?? 'Sem descrição.';
            preview.classList.add('visible');
        } else {
            preview.classList.remove('visible');
        }
    };

    select.addEventListener('change', mostrar);
    mostrar(); // inicializa caso haja old() selecionado
}

// ── Botão copiar código de convite ───────────────────────────────────────────
function initCopiarCodigo() {
    const btn = document.getElementById('btn-copiar-codigo');
    if (!btn) return;
    const codigo = btn.dataset.codigo;
    btn.addEventListener('click', () => copiarTexto(codigo, 'btn-copiar-codigo', 'Copiar Código'));
}

// ── Inicialização ─────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    // Contadores de caracteres
    bindCounter('nome',      'count-nome', 150);
    bindCounter('descricao', 'count-desc', 2000);

    // Busca no index
    initBusca();

    // Copiar código de convite (show e edit)
    initCopiarCodigo();

    // Preview do sistema (create e edit)
    // Os dados vêm do atributo data-sistemas no body ou de uma variável global
    const raw = document.getElementById('sistemas-data')?.textContent;
    if (raw) {
        try { initSistemaPreview(JSON.parse(raw)); } catch {}
    }
});