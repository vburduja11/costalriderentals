import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

// Fonts are downloaded at build time and served from our own domain (spec I5: self-hosted fonts).
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/filament/admin/theme.css'],
            refresh: true,
            fonts: [
                bunny('Inter', { alias: 'inter', weights: [400, 500, 600], styles: ['normal', 'italic'], preload: [{ weight: 400 }, { weight: 600 }] }),
                bunny('Plus Jakarta Sans', { alias: 'jakarta', weights: [700, 800], styles: ['normal', 'italic'], preload: [{ weight: 800 }] }),
                bunny('Lobster Two', { alias: 'lobster', weights: [700], styles: ['italic'], preload: false }),
                bunny('Kaushan Script', { alias: 'kaushan', weights: [400], preload: false }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
