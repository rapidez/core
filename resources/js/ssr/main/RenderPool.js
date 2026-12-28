import { RenderProcess } from './RenderProcess.js'

export class RenderPool {
    #idle = []
    #waiting = []

    constructor({ size, queueLimit, memoryLimit }) {
        this.queueLimit = queueLimit
        this.memoryLimit = memoryLimit
        this.#idle = Array.from({ length: size }, () => new RenderProcess(memoryLimit))
    }

    get isFull() {
        return !this.#idle.length && this.#waiting.length >= this.queueLimit
    }

    async render(payload, signal) {
        const renderProcess = this.#idle.shift() ?? (await new Promise((resolve) => this.#waiting.push(resolve)))

        if (signal.aborted) {
            this.#release(renderProcess)
            return null
        }

        try {
            return await renderProcess.render(payload, signal)
        } finally {
            renderProcess.kill()
            this.#release(new RenderProcess(this.memoryLimit))
        }
    }

    close() {
        this.#idle.forEach((renderProcess) => renderProcess.kill())
    }

    #release(renderProcess) {
        const next = this.#waiting.shift()

        if (next) {
            next(renderProcess)
        } else {
            this.#idle.push(renderProcess)
        }
    }
}
