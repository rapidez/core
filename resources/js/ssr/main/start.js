import process from 'node:process'
import { RenderPool } from './RenderPool.js'
import { SsrServer } from './SsrServer.js'

const {
    RAPIDEZ_SSR_PORT = 13714,
    RAPIDEZ_SSR_PROCESSES = 2,
    RAPIDEZ_SSR_MEMORY = 512,
    RAPIDEZ_SSR_QUEUE = 5,
    RAPIDEZ_SSR_TOKEN,
} = process.env

if (!RAPIDEZ_SSR_TOKEN) {
    console.error('RAPIDEZ_SSR_TOKEN is missing, start the server with: php artisan rapidez:ssr')
    process.exit(1)
}

const pool = new RenderPool({
    size: Number(RAPIDEZ_SSR_PROCESSES),
    queueLimit: Number(RAPIDEZ_SSR_QUEUE),
    memoryLimit: Number(RAPIDEZ_SSR_MEMORY),
})
const server = new SsrServer({ pool, token: RAPIDEZ_SSR_TOKEN })

process.on('SIGTERM', () => server.stop('SIGTERM'))
process.on('SIGINT', () => server.stop('SIGINT'))
process.on('exit', () => pool.close())

server.listen(RAPIDEZ_SSR_PORT)
