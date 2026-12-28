export class RequestProxy {
    #count = 0

    constructor({ allowedRequests, maxRequests, signal }) {
        this.allowedRequests = allowedRequests.map(({ method, url }) => this.#signature(method, url))
        this.maxRequests = maxRequests
        this.signal = signal
    }

    async handle({ id, url, method, headers, body }) {
        try {
            this.#validate(method, url)

            const response = await fetch(this.#withoutCredentials(url), {
                method,
                headers,
                body,
                redirect: 'error',
                signal: this.signal,
            })

            return {
                type: 'response',
                id,
                status: response.status,
                headers: { 'content-type': response.headers.get('content-type') ?? 'application/json' },
                body: await response.text(),
            }
        } catch (error) {
            return { type: 'response', id, error: error.message }
        }
    }

    #validate(method, url) {
        if (!this.allowedRequests.includes(this.#signature(method, url))) {
            throw new Error(`Request not allowed during SSR, see rapidez.ssr.allowed_requests: ${method} ${url}`)
        }

        this.#count++

        if (this.#count > this.maxRequests) {
            throw new Error('Too many requests during SSR, see rapidez.ssr.max_requests')
        }
    }

    #signature(method, url) {
        const { origin, pathname } = new URL(url)

        return `${method.toUpperCase()} ${origin}${pathname}`
    }

    #withoutCredentials(url) {
        const cleanUrl = new URL(url)
        cleanUrl.username = ''
        cleanUrl.password = ''

        return cleanUrl.href
    }
}
