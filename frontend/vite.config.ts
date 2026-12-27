import { defineConfig, type Plugin } from 'vite';
import react from '@vitejs/plugin-react';

function requestLoggerPlugin(): Plugin {
  return {
    name: 'request-logger',
    configureServer(server) {
      server.middlewares.use((req, res, next) => {
        if (req.url?.startsWith('/api')) {
          res.on('finish', () => {
            console.log(`[vite-in] ${req.method} ${req.url} -> ${res.statusCode}`);
          });
        }
        next();
      });
    },
  };
}

export default defineConfig({
  plugins: [react(), requestLoggerPlugin()],
  server: {
    host: '0.0.0.0',
    port: 5173,
    allowedHosts: true,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8088',
        changeOrigin: true,
        configure: (proxy) => {
          proxy.on('proxyRes', (proxyRes, req) => {
            console.log(`[vite-proxy] ${req.method} ${req.url} -> ${proxyRes.statusCode}`);
          });
          proxy.on('error', (err, req) => {
            console.error(`[vite-proxy] ERROR ${req.method} ${req.url}:`, err.message);
          });
        },
      },
    },
  },
});
