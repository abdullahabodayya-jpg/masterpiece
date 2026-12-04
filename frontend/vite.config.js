import { cwd } from 'node:process'
import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

export default defineConfig(({ mode }) => {
  const { FRAME_API_PROXY_TARGET = 'http://localhost:8000' } = loadEnv(mode, cwd(), 'FRAME_')
  const proxy = { '/api/v1': { target: FRAME_API_PROXY_TARGET } }

  return {
    devtools: { apply: 'serve' },
    plugins: [react()],
    server: { host: 'localhost', port: 5173, strictPort: true, proxy },
    preview: { host: 'localhost', port: 5173, strictPort: true, proxy },
  }
})
