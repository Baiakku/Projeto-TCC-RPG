import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/rpg.css',      // CSS global do tema
                'resources/js/rpg.js',         // JS global (partículas, modal, utils)
                'resources/js/campanhas.js',   // JS específico do CRUD de campanhas
            ],
            refresh: true, // hot reload ao salvar arquivos Blade
        }),
    ],
});
