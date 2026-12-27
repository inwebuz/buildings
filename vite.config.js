import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/chessboard.css', 'resources/js/app.js', 'resources/js/home.js', 'resources/js/explorer.js', 'resources/js/search.js', 'resources/js/apartment.js', 'resources/js/plan-editor.js'],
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
