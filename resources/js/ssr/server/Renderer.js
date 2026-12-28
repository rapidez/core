export class AppLoadError extends Error {
    constructor(cause) {
        super(`The app could not be loaded: ${cause.message}`, { cause })
    }
}

export class Renderer {
    #render = null

    async render(payload) {
        this.#render ??= await this.#load(payload.config)

        return this.#render(payload)
    }

    async #load(config) {
        try {
            window.config = config
            await import('rapidez-ssr-app')

            return (await import('../render.js')).render
        } catch (error) {
            throw new AppLoadError(error)
        }
    }
}
