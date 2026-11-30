import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: { '@': path.resolve(__dirname, './src') },
  },
  server: {
    fs: {
      deny: ['.env', '.env.*', '*.{crt,pem}', '**/.git/**', '**/.local-dev/**', '**/*.sql'],
    },
    proxy: {
      '/backend/api': {
        target: process.env.AUTOMOBILE_LOCAL_API === '1'
          ? 'http://127.0.0.1:8187/backend/api'
          : 'http://localhost/Automobile/backend/api',
        changeOrigin: true,
        rewrite: (path) => path.replace(/^\/backend\/api/, ''),
      },
    },
  },
});
