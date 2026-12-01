import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import {
    defineConfig
} from 'vite';
import tailwindcss from "@tailwindcss/vite";
import { readdirSync, statSync } from 'node:fs';
import { join, relative, sep } from 'node:path';

const pageDirectory = 'resources/js/pages';

function collectEntries(directory) {
    return readdirSync(directory).flatMap((name) => {
        const absolutePath = join(directory, name);

        if (statSync(absolutePath).isDirectory()) {
            return collectEntries(absolutePath);
        }

        return absolutePath.endsWith('.tsx')
            ? [relative(process.cwd(), absolutePath).split(sep).join('/')]
            : [];
    });
}

const pageEntries = collectEntries(pageDirectory);

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx', ...pageEntries],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    esbuild: {
        jsx: 'automatic',
    },
});