import path from 'path'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
    plugins: [vue()],
    publicDir: false,
    resolve: {
        preserveSymlinks: true,
        alias: {
            '@': path.resolve('resources/js'),
            Vendor: path.resolve('vendor'),
        },
    },
    build: {
        ssr: 'vendor/rapidez/core/resources/js/ssr/server.js',
        outDir: 'bootstrap/ssr',
        emptyOutDir: true,
    },
    ssr: {
        // Bundle everything except Vue itself, so there's one Vue instance
        // and it includes the template compiler for the Blade templates.
        noExternal: true,
        external: ['vue', '@vue/server-renderer', 'happy-dom'],
    },
})
