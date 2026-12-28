export class RenderQueue {
    #last = Promise.resolve()
    #pending = 0

    constructor(limit) {
        this.limit = limit
    }

    get isFull() {
        return this.#pending > this.limit
    }

    // The fake browser (url, config) is global, so render one at a time.
    async add(job) {
        this.#pending++
        this.#last = this.#last.then(job, job)

        try {
            return await this.#last
        } finally {
            this.#pending--
        }
    }
}
