import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import { fileURLToPath } from 'node:url';

const localApiPort = process.env.AUTOMOBILE_LOCAL_API_PORT ?? '8187';
if (!/^[0-9]{4,5}$/.test(localApiPort) || Number(localApiPort) < 1024 || Number(localApiPort) > 65535) {
  throw new Error('AUTOMOBILE_LOCAL_API_PORT must be a valid port on 127.0.0.1.');
}

export default defineConfig({
  plugins: [react()],
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    fs: {
      deny: ['.env', '.env.*', '*.{crt,pem}', '**/.git/**', '**/.local-dev/**', '**/*.sql'],
    },
    proxy: {
      '/backend/api': {
        target: process.env.AUTOMOBILE_LOCAL_API === '1'
          ? 'http://127.0.0.1:' + localApiPort + '/backend/api'
          : 'http://localhost/Automobile/backend/api',
        changeOrigin: true,
        rewrite: (path) => path.replace(/^\/backend\/api/, ''),
      },
    },
  },
});
