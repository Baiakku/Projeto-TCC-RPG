import defaultTheme from 'tailwindcss/defaultTheme';
import typography from '@tailwindcss/typography';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            colors: {
                // paleta do projeto — usar como bg-ink, text-gold, border-ember/30 etc.
                ink: '#0A0A0F',
                parchment: '#F2E8D5',
                gold: {
                    DEFAULT: '#C9A84C',
                    light: '#E8C97A',
                },
                ember: {
                    DEFAULT: '#C0441A',
                    dark: '#8B4A10',
                },
                lore: '#6B9FD4', // azul usado no card do Criador

                // 'accent' e 'accent-dark' NÃO são cores fixas — o valor real vem de uma
                // CSS custom property (--accent / --accent-dark) definida no layout,
                // conforme o perfil logado (mestre = ember, jogador = gold, criador = lore).
                // O "<alpha-value>" é substituído automaticamente pelo Tailwind quando você
                // usa opacidade, tipo bg-accent/10 -> rgb(var(--accent) / 0.1).
                accent: 'rgb(var(--accent) / <alpha-value>)',
                'accent-dark': 'rgb(var(--accent-dark) / <alpha-value>)',
            },

            fontFamily: {
                // font-display  -> títulos grandes (Cinzel Decorative)
                // font-heading  -> labels, nav, botões (Cinzel)
                // font-body     -> texto corrido (Crimson Pro) — vira o "font-serif" do projeto
                display: ['"Cinzel Decorative"', ...defaultTheme.fontFamily.serif],
                heading: ['Cinzel', ...defaultTheme.fontFamily.serif],
                body: ['"Crimson Pro"', 'Georgia', ...defaultTheme.fontFamily.serif],
            },

            keyframes: {
                'fade-down': {
                    from: { opacity: 0, transform: 'translateY(-18px)' },
                    to:   { opacity: 1, transform: 'translateY(0)' },
                },
                'fade-up': {
                    from: { opacity: 0, transform: 'translateY(18px)' },
                    to:   { opacity: 1, transform: 'translateY(0)' },
                },
                'pulse-glow': {
                    '0%, 100%': { filter: 'drop-shadow(0 0 8px rgba(201,168,76,.5))' },
                    '50%':      { filter: 'drop-shadow(0 0 22px rgba(201,168,76,.9))' },
                },
                rise: {
                    '0%':   { transform: 'translateY(0) translateX(0) scale(1)', opacity: 0 },
                    '10%':  { opacity: 0.9 },
                    '80%':  { opacity: 0.4 },
                    '100%': { transform: 'translateY(-100vh) translateX(var(--dx)) scale(.3)', opacity: 0 },
                },
            },
            animation: {
                // "backwards", NÃO "both" -- com "both" o estado final
                // (transform: translateY(0)) fica preso no elemento depois
                // da animação, e QUALQUER transform vira o "containing
                // block" dos filhos position:fixed. Bug real: o modal de
                // excluir conteúdo (fixed inset-0, dentro do <main> que usa
                // [&>*]:animate-fade-up) cobria a lista inteira em vez da
                // janela, com o botão de confirmar centralizado nela -- numa
                // lista longa a tela escurecia e o modal ficava fora da
                // vista, sem como confirmar. O estado final é igual ao
                // estado natural do elemento, então não precisa ser mantido.
                'fade-down': 'fade-down .8s ease backwards',
                'fade-up': 'fade-up .9s ease backwards',
                'pulse-glow': 'pulse-glow 3s ease-in-out infinite',
                rise: 'rise linear infinite',
            },
        },
    },

    plugins: [typography],
};