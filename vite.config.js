import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import { resolve } from 'path';

export default defineConfig(({ mode }) => ({
  plugins: [vue()],

  // Ensure dynamic chunk URLs are relative to admin.js/frontend.js location.
  base: './',

  resolve: {
    alias: {
      '@': resolve(__dirname, 'assets/js'),
    },
  },

  build: {
    // Output to assets — WordPress loads via wp_enqueue_script/style.
    outDir:      'assets/dist',
    emptyOutDir: true,

    // Entry names are fixed (see output below), so no manifest is needed.
    manifest: false,

    rollupOptions: {
      input: {
        'frontend': resolve(__dirname, 'assets/js/frontend/main.js'),
        'admin':    resolve(__dirname, 'assets/js/admin/main.js'),
      },
      output: {
        // WordPress compatible format - IIFE instead of ES modules
        /* format: 'iife',
        name: (chunkName) => {
          if (chunkName === 'admin') return 'ERTAdminApp';
          if (chunkName === 'frontend') return 'ERTFrontendApp';
          return chunkName;
        }, */
        // Vite's preload helper would otherwise sit in the entry, and every chunk
        // would import "../admin.js" without the ?ver= the loader uses: a second
        // copy of the entry, which mounted a second admin app. In its own chunk
        // it is imported by one URL. See assets/js/admin/main.js.
        manualChunks(id) {
          if (id.includes('vite/preload-helper')) return 'preload-helper';
        },
        // Predictable names for wp_enqueue_script.
        entryFileNames: '[name].js',
        chunkFileNames: 'chunks/[name]-[hash].js',
        assetFileNames: (info) => {
          if (info.name?.endsWith('.css')) return 'css/[name][extname]';
          return 'assets/[name]-[hash][extname]';
        },
      },
    },

    // Target modern browsers — IE11 not supported.
    target: ['es2020', 'chrome80', 'firefox78', 'safari14'],

    // Show bundle size warnings above 500kb.
    chunkSizeWarningLimit: 500,
  },

  // Dev server: proxy REST calls to local WordPress.
  server: {
    port: 3000,
    proxy: {
      '/wp-json': {
        target:       'http://localhost:8080',
        changeOrigin: true,
      },
      '/wp-admin': {
        target:       'http://localhost:8080',
        changeOrigin: true,
      },
    },
  },

  // Use .env.local for WP_URL override.
  // VITE_WP_URL=http://mysite.local npm run dev
}));
