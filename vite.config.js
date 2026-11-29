import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Dashboard (TailAdmin)
                'resources/css/dashboard.css',
                'resources/js/dashboard.js',
                // Landing page (Preline) -> tambahkan nanti:
                // 'resources/css/landing.css',
                // 'resources/js/landing.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
