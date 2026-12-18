import { defineConfig } from 'vite';
import { fileURLToPath, URL } from 'node:url';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig(({ mode }) => {
    const preview = mode === 'preview' || mode === 'test';

    return {
        plugins: [
            vue({ template: { transformAssetUrls: false } }),
            tailwindcss(),
            ...(!preview ? [laravel({ input: ['resources/js/app.ts'], refresh: true })] : []),
        ],
        resolve: {
            alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) },
        },
        define: { __PREVIEW__: JSON.stringify(preview) },
        server: {
            host: '0.0.0.0',
            port: 5173,
            strictPort: true,
            allowedHosts: true,
        },
        preview: { host: '0.0.0.0', allowedHosts: true },
        build: {
            chunkSizeWarningLimit: 900,
            ...preview ? { rollupOptions: { input: fileURLToPath(new URL('./index.html', import.meta.url)) } } : {},
        },
    };
});
