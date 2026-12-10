import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    // Vite 6's default build target includes Safari 14, but esbuild >=0.27.4
    // no longer treats Safari 14 as supporting every destructuring pattern.
    // Keep the prior target behavior for the patched esbuild 0.28.x override.
    esbuild: {
        supported: {
            destructuring: true,
        },
    },
    // The dependency pre-bundler uses its own hardcoded esbuild target, so the
    // same override is needed for `npm run dev` as well.
    optimizeDeps: {
        esbuildOptions: {
            supported: {
                destructuring: true,
            },
        },
    },
    plugins: [
        laravel({
            // The project keeps Tailwind's compiled file in public/css for
            // cache-busted Blade layouts. Use the actual source entry here so
            // `npm run build` remains reproducible for deployments and CI.
            input: ['resources/css/tailwind.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
});
