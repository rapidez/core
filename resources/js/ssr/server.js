// POC: render the listing server side with Vue's server renderer.
// Laravel posts the Blade output of the listing (the Vue template), the
// url and the frontend config; this returns the rendered HTML and the
// search results so the browser can start without a search request.
import './dom.js'
import http from 'node:http'

const port = process.env.RAPIDEZ_SSR_PORT || 13714
const memoryLimit = (process.env.RAPIDEZ_SSR_MEMORY || 1024) * 1024 * 1024
const queueLimit = Number(process.env.RAPIDEZ_SSR_QUEUE || 5)

let booting = null
function boot(config) {
    booting ??= (async () => {
        window.config = config
        await import('rapidez-ssr-app')

        return (await import('./render.js')).render
    })().catch((error) => {
        booting = null
        throw error
    })

    return booting
}

// A component throwing async shouldn't take the server down.
process.on('uncaughtException', (error) => console.error('Uncaught', error))
process.on('unhandledRejection', (error) => console.error('Unhandled', error))

// The fake browser (url, config) is global, so render one at a time.
let queue = Promise.resolve()
const enqueue = (job) => (queue = queue.then(job, job))
let pending = 0

let stopping = false
function stop(reason) {
    if (stopping) {
        return
    }

    stopping = true
    console.log(`Rapidez SSR stopping: ${reason}`)
    server.close(() => process.exit())
    setTimeout(() => process.exit(), 10000)
}

process.on('SIGTERM', () => stop('SIGTERM'))
process.on('SIGINT', () => stop('SIGINT'))

const server = http.createServer((request, response) => {
    if (request.headers.origin) {
        response.writeHead(403).end()
        return
    }

    if (request.method === 'GET' && request.url === '/health') {
        response.end('ok')
        return
    }

    if (request.method === 'POST' && request.url === '/shutdown') {
        response.end('ok', () => stop('shutdown requested'))
        return
    }

    let body = ''
    request.on('data', (chunk) => (body += chunk))
    request.on('end', async () => {
        if (pending > queueLimit) {
            response.writeHead(503, { 'Content-Type': 'application/json' })
            response.end(JSON.stringify({ error: 'Too many renders waiting' }))
            return
        }

        pending++
        try {
            const payload = JSON.parse(body)
            const render = await boot(payload.config)
            const result = await enqueue(() => (request.socket.destroyed ? null : render(payload)))
            response.writeHead(200, { 'Content-Type': 'application/json' })
            response.end(JSON.stringify(result))
        } catch (error) {
            console.error(error)
            response.writeHead(500, { 'Content-Type': 'application/json' })
            response.end(JSON.stringify({ error: error.message, stack: error.stack }))
        } finally {
            pending--
        }

        if (process.memoryUsage().heapUsed > memoryLimit) {
            stop('memory limit reached')
        }
    })
})

server.on('error', (error) => {
    console.error(error.message)
    process.exit(1)
})
server.listen(port, '127.0.0.1', () => console.log(`Rapidez SSR listening on ${port}`))
