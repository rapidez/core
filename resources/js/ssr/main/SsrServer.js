import { createHash, timingSafeEqual } from 'node:crypto'
import http from 'node:http'
import process from 'node:process'

const maxBodySize = 10 * 1024 * 1024
const hash = (value) => createHash('sha256').update(value).digest()

export class SsrServer {
    #server = http.createServer({ requestTimeout: 10000 }, (request, response) => this.#handle(request, response))
    #stopping = false
    #routes = {
        'GET /health': (request, response) => response.end('ok'),
        'POST /shutdown': (request, response) => response.end('ok', () => this.stop('shutdown requested')),
        'POST /render': (request, response) => this.#render(request, response),
    }

    constructor({ pool, token }) {
        this.pool = pool
        this.authorization = hash(`Bearer ${token}`)
    }

    listen(port) {
        this.#server.on('error', (error) => {
            console.error(error.message)
            process.exit(1)
        })
        this.#server.listen(port, '127.0.0.1', () => console.log(`Rapidez SSR listening on ${port}`))
    }

    stop(reason) {
        if (this.#stopping) {
            return
        }

        this.#stopping = true
        console.log(`Rapidez SSR stopping: ${reason}`)
        this.#server.close(() => process.exit())
        setTimeout(() => process.exit(), 10000)
    }

    #handle(request, response) {
        if (request.headers.origin || !this.#isAuthorized(request)) {
            return response.writeHead(403).end()
        }

        const route = this.#routes[`${request.method} ${request.url}`]

        return route ? route(request, response) : response.writeHead(404).end()
    }

    #isAuthorized(request) {
        return timingSafeEqual(hash(request.headers.authorization ?? ''), this.authorization)
    }

    async #render(request, response) {
        const abort = new AbortController()
        response.on('close', () => abort.abort())

        try {
            const payload = JSON.parse(await this.#readBody(request))

            if (this.pool.isFull) {
                return this.#sendJson(response, 503, { error: 'Too many renders waiting' })
            }

            this.#sendJson(response, 200, await this.pool.render(payload, abort.signal))
        } catch (error) {
            if (!abort.signal.aborted) {
                console.error(error.message)
                this.#sendJson(response, error.status ?? 500, { error: error.message })
            }
        }
    }

    async #readBody(request) {
        const chunks = []
        let size = 0

        for await (const chunk of request) {
            size += chunk.length

            if (size > maxBodySize) {
                throw new Error('The request is too large')
            }

            chunks.push(chunk)
        }

        return Buffer.concat(chunks).toString()
    }

    #sendJson(response, status, data) {
        response.writeHead(status, { 'Content-Type': 'application/json' })
        response.end(JSON.stringify(data))
    }
}
