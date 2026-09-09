import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',      // CSS do layout ativo (x-layouts.app)
                'resources/js/app.js',         // JS do layout ativo (x-layouts.app)
                'resources/css/rpg.css',      // CSS do layout de convidado (login/registro)
                'resources/js/rpg.js',         // JS do layout de convidado (partículas, modal, utils)
            ],
            refresh: true, // hot reload ao salvar arquivos Blade
        }),
    ],
});