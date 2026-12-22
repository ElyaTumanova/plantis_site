import { defineConfig } from 'vite';
import { resolve } from 'node:path';

export default defineConfig({
    base: './',

    publicDir: false,

    build: {
        outDir: 'assets/dist',
        emptyOutDir: true,

        manifest: true,
        cssMinify: true,
        cssCodeSplit: true,
        assetsInlineLimit: 0,

        rolldownOptions: {
            input: {
                styles: resolve(
                    import.meta.dirname,
                    'assets/entries/styles.css'
                ),
            },

            output: {
                assetFileNames: 'assets/[name]-[hash][extname]',
            },
        },
    },
});