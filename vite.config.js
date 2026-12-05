import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/fonts.css', 'resources/css/form-feedback.css', 'resources/js/app.js', 'resources/js/form-feedback.js'],
            refresh: true,
        }),
    ],
});
