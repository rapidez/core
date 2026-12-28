import assert from 'node:assert/strict'
import { once } from 'node:events'
import http from 'node:http'
import process from 'node:process'
import { before, test } from 'node:test'
import { fileURLToPath } from 'node:url'
import { RenderProcess } from '../../resources/js/ssr/main/RenderProcess.js'
import { SsrServer } from '../../resources/js/ssr/main/SsrServer.js'

process.argv[1] = fileURLToPath(new URL('./fixtures/renderer.js', import.meta.url))
process.execArgv = []

const pool = { isFull: false, render: async ({ template }) => ({ html: template }) }
const authorized = { Authorization: 'Bearer secret' }
let url

const findFreePort = async () => {
    const server = http.createServer()
    await once(server.listen(0, '127.0.0.1'), 'listening')
    const { port } = server.address()
    server.close()
    await once(server, 'close')

    return port
}

const render = (headers, body = '{"template":"x"}') => fetch(`${url}/render`, { method: 'POST', headers, body })

before(async () => {
    const port = await findFreePort()
    url = `http://127.0.0.1:${port}`
    new SsrServer({ pool, token: 'secret' }).listen(port)
})

test('a page is rendered with the right token', async () => {
    const response = await render(authorized)

    assert.equal(response.status, 200)
    assert.deepEqual(await response.json(), { html: 'x' })
})

test('requests without the token or from a browser are refused', async () => {
    assert.equal((await render({})).status, 403)
    assert.equal((await render({ Authorization: 'Bearer wrong' })).status, 403)
    assert.equal((await render({ ...authorized, Origin: 'http://example.com' })).status, 403)
    assert.equal((await fetch(`${url}/shutdown`, { method: 'POST' })).status, 403)
})

test('an invalid request gives an error', async () => {
    assert.equal((await render(authorized, 'invalid')).status, 500)
})

test('a stopped render process gives a different error than a template error', async (t) => {
    const mock = t.mock.method(pool, 'render')

    mock.mock.mockImplementationOnce(async () => new RenderProcess(128).render({ crash: true }, new AbortController().signal))
    assert.equal((await render(authorized)).status, 502)

    mock.mock.mockImplementationOnce(async () => {
        throw new Error('Template error')
    })
    assert.equal((await render(authorized)).status, 500)
})

test('renders are refused when the pool is full', async (t) => {
    pool.isFull = true
    t.after(() => (pool.isFull = false))

    assert.equal((await render(authorized)).status, 503)
})
