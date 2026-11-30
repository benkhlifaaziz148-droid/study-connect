import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  // `npm run dev`: forward API calls, photos and the Mercure hub (chat) to the Docker stack on :8080.
  server: {
    proxy: {
      '/api': 'http://localhost:8080',
      '/uploads': 'http://localhost:8080',
      '/.well-known/mercure': 'http://localhost:8080',
    },
  },
})
