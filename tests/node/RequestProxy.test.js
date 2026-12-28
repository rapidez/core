import assert from 'node:assert/strict'
import { once } from 'node:events'
import http from 'node:http'
import { after, before, beforeEach, test } from 'node:test'
import { RequestProxy } from '../../resources/js/ssr/main/RequestProxy.js'

let url
let received = []

const server = http.createServer((request, response) => {
    received.push(`${request.method} ${request.url}`)

    if (request.url === '/redirect') {
        response.writeHead(307, { Location: '/secret' })
    }

    response.end('{}')
})

const createProxy = (maxRequests = 10) =>
    new RequestProxy({
        allowedRequests: [
            { method: 'POST', url: `${url}/_msearch` },
            { method: 'POST', url: `${url}/redirect` },
        ],
        maxRequests,
    })

before(async () => {
    await once(server.listen(0, '127.0.0.1'), 'listening')
    url = `http://127.0.0.1:${server.address().port}`
})
beforeEach(() => (received = []))
after(() => server.close())

test('allowed requests are sent', async () => {
    const response = await createProxy().handle({ id: 1, method: 'POST', url: `${url}/_msearch?a=1`, body: '{}' })

    assert.equal(response.status, 200)
    assert.deepEqual(received, ['POST /_msearch?a=1'])
})

test('other requests are refused', async () => {
    const proxy = createProxy()
    const host = new URL(url).host
    const requests = [
        ['GET', `${url}/_msearch`],
        ['DELETE', `${url}/products`],
        ['POST', `${url}/_msearch/../products`],
        ['POST', `${url}/_msearch/products`],
        ['POST', `http://${host}@localhost:${server.address().port}/_msearch`],
        ['POST', 'file:///_msearch'],
        ['POST', 'invalid'],
    ]

    for (const [method, target] of requests) {
        assert.ok((await proxy.handle({ id: 1, method, url: target })).error, `${method} ${target}`)
    }

    assert.deepEqual(received, [])
})

test('redirects are not followed', async () => {
    const response = await createProxy().handle({ id: 1, method: 'POST', url: `${url}/redirect` })

    assert.ok(response.error)
    assert.deepEqual(received, ['POST /redirect'])
})

test('no more requests than the maximum are sent', async () => {
    const proxy = createProxy(2)
    const search = { id: 1, method: 'POST', url: `${url}/_msearch`, maxRequests: 100, max_requests: 100 }

    await Promise.all(Array.from({ length: 5 }, () => proxy.handle(search)))

    assert.equal(received.length, 2)
})
