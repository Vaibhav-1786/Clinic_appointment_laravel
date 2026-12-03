import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/shell.css', 'resources/css/guest.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    server: {
        watch: { ignored: ['**/storage/framework/views/**'] },
    },
});
