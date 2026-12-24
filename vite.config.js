import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/paper.css', 'resources/js/paper-builder.js', 'resources/js/paper-print.js', 'resources/js/question-marks.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    // Fonts referenced from CSS use paths relative to the CSS file, so they also load
    // when the app lives in a sub-folder (e.g. http://localhost/skooline on XAMPP).
    experimental: {
        renderBuiltUrl(filename, { hostType }) {
            return hostType === 'css' ? { relative: true } : undefined;
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
