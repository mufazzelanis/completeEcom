import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/admin.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: {
        // IPv4 on purpose: Vite otherwise picks http://[::1]:5173, and a Content-Security-Policy
        // cannot name an IPv6 address, so the browser refused the dev CSS/JS (unstyled pages).
        host: '127.0.0.1',
        port: 5173,
        strictPort: true,
        hmr: { host: '127.0.0.1' },
        watch: {
            // Folders Laravel and Composer write to on their own. Watching them made `npm run dev`
            // rebuild the CSS over and over, so pages showed without styles.
            ignored: ['**/storage/**', '**/vendor/**', '**/public/build/**', '**/bootstrap/cache/**', '**/node_modules/**'],
        },
    },
});
