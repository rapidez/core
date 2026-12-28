import { fork } from 'node:child_process'
import process from 'node:process'
import { RequestProxy } from './RequestProxy.js'

const mainProcessOnly = ['--allow-child-process', '--allow-net']
const blockWritingAroundPermissions = ['--no-experimental-sqlite', '--freeze-flags-after-init']

class RenderProcessStopped extends Error {
    status = 502
    message = 'The render process stopped'
}

export class RenderProcess {
    #child
    #exited
    #ready

    constructor(memoryLimit) {
        const { NODE_ENV, TZ } = process.env

        this.#child = fork(process.argv[1], {
            env: { NODE_ENV, TZ },
            execArgv: [
                ...process.execArgv.filter((argument) => !mainProcessOnly.includes(argument)),
                ...blockWritingAroundPermissions,
                `--max-old-space-size=${memoryLimit}`,
                '--disable-warning=ExperimentalWarning',
            ],
        })
        this.#child.on('error', (error) => console.error(error))
        this.#exited = new Promise((resolve, reject) => {
            this.#child.once('exit', () => reject(new RenderProcessStopped()))
        })
        this.#ready = this.#waitFor('ready')
        this.#ready.catch(() => {})
    }

    async render({ allowed_requests: allowedRequests = [], max_requests: maxRequests = 0, ...payload }, signal) {
        const kill = () => this.kill()
        signal.addEventListener('abort', kill)

        try {
            await this.#ready
            this.#proxyRequests(new RequestProxy({ allowedRequests, maxRequests, signal }))

            const rendered = this.#waitFor('rendered')
            this.#child.send({ type: 'render', payload })
            const { result, error } = await rendered

            if (error) {
                throw new Error(error)
            }

            return result
        } finally {
            signal.removeEventListener('abort', kill)
        }
    }

    kill() {
        this.#child.kill('SIGKILL')
    }

    #proxyRequests(proxy) {
        this.#child.on('message', async (message) => {
            if (message?.type !== 'request') {
                return
            }

            const response = await proxy.handle(message)

            if (this.#child.connected) {
                this.#child.send(response)
            }
        })
    }

    #waitFor(type) {
        const received = new Promise((resolve) => {
            this.#child.on('message', (message) => message?.type === type && resolve(message))
        })

        return Promise.race([received, this.#exited])
    }
}
