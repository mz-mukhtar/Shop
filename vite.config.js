import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { readFileSync } from 'node:fs';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [
        react(),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.jsx'],
            refresh: true,
        }),
        tailwindcss(),
        {
            name: 'instrument-sans-license',
            generateBundle() {
                this.emitFile({
                    type: 'asset',
                    fileName: 'assets/Instrument-Sans-LICENSE.txt',
                    source: readFileSync(new URL('./resources/fonts/OFL.txt', import.meta.url), 'utf8'),
                });
            },
        },
    ],
    build: {
        license: { fileName: 'third-party-licenses.md' },
        rolldownOptions: { output: { comments: { legal: true } } },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
