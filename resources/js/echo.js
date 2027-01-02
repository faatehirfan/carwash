import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
});

const connection = window.Echo.connector?.pusher?.connection;

if (connection) {
    let wasConnected = false;
    let needsResync = false;

    connection.bind('state_change', ({ current }) => {
        if (current === 'connected') {
            if (wasConnected && needsResync) {
                window.dispatchEvent(new CustomEvent('echo:reconnected'));
            }

            wasConnected = true;
            needsResync = false;
        } else if (wasConnected && (current === 'unavailable' || current === 'disconnected' || current === 'connecting')) {
            needsResync = true;
        }
    });
}
