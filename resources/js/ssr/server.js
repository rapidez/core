import './dom.js'
import process from 'node:process'
import { Renderer } from './server/Renderer.js'
import { RenderQueue } from './server/RenderQueue.js'
import { SsrServer } from './server/SsrServer.js'

const { RAPIDEZ_SSR_PORT = 13714, RAPIDEZ_SSR_MEMORY = 1024, RAPIDEZ_SSR_QUEUE = 5, RAPIDEZ_SSR_TOKEN } = process.env

if (!RAPIDEZ_SSR_TOKEN) {
    console.error('RAPIDEZ_SSR_TOKEN is missing, start the server with: php artisan rapidez:ssr')
    process.exit(1)
}

const server = new SsrServer({
    renderer: new Renderer(),
    queue: new RenderQueue(Number(RAPIDEZ_SSR_QUEUE)),
    token: RAPIDEZ_SSR_TOKEN,
    memoryLimit: RAPIDEZ_SSR_MEMORY * 1024 * 1024,
})

globalThis.process = { env: { NODE_ENV: process.env.NODE_ENV } }
delete process.env.RAPIDEZ_SSR_TOKEN

// A component throwing async shouldn't take the server down.
process.on('uncaughtException', (error) => console.error('Uncaught', error))
process.on('unhandledRejection', (error) => console.error('Unhandled', error))

process.on('SIGTERM', () => server.stop('SIGTERM'))
process.on('SIGINT', () => server.stop('SIGINT'))

server.listen(RAPIDEZ_SSR_PORT)
