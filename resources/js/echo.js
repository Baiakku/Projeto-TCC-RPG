import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

// Sem VITE_REVERB_APP_KEY no .env, o Pusher lança erro no construtor -- e
// como isso roda durante o import do app.js, abortava o bundle inteiro
// antes de registrar window.fichaLayoutEditor/layoutModulosEditor (bug
// real: telas de Ficha e Layout quebradas numa máquina sem Reverb
// configurado). Sem a chave, só o tempo real fica desligado.
if (import.meta.env.VITE_REVERB_APP_KEY) {
    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
    });
} else {
    console.warn('VITE_REVERB_APP_KEY não definida no .env -- tempo real (Echo/Reverb) desativado.');
}
