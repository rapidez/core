import assert from 'node:assert/strict'
import { once } from 'node:events'
import { mkdtempSync, readdirSync, rmSync } from 'node:fs'
import http from 'node:http'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import process from 'node:process'
import { after, test } from 'node:test'
import { setTimeout } from 'node:timers/promises'
import { fileURLToPath } from 'node:url'
import { RenderPool } from '../../resources/js/ssr/main/RenderPool.js'
import { RenderProcess } from '../../resources/js/ssr/main/RenderProcess.js'

process.argv[1] = fileURLToPath(new URL('./fixtures/renderer.js', import.meta.url))
process.execArgv = ['--permission', '--allow-fs-read=*', '--allow-child-process']

const canBlockNetwork = process.allowedNodeEnvironmentFlags.has('--allow-net')

if (canBlockNetwork) {
    process.execArgv.push('--allow-net')
}

const pool = new RenderPool({ size: 1, queueLimit: 1, memoryLimit: 128 })
const { signal } = new AbortController()

after(() => pool.close())

test('every render gets a new process', async () => {
    const first = await pool.render({}, signal)
    const second = await pool.render({}, signal)

    assert.notEqual(first.pid, second.pid)
    assert.throws(() => process.kill(first.pid, 0), { code: 'ESRCH' })
})

test('a crashed render does not affect the next one', async () => {
    await assert.rejects(pool.render({ crash: true }, signal), /The render process stopped/)
    assert.ok((await pool.render({}, signal)).pid)
})

test('a process that died while waiting gives an error', async () => {
    const renderProcess = new RenderProcess(128)
    await setTimeout(500)
    renderProcess.kill()
    await setTimeout(100)

    await assert.rejects(renderProcess.render({}, signal), /The render process stopped/)
})

test('the pool is full when the queue limit is reached', async () => {
    const renders = [pool.render({}, signal)]
    assert.equal(pool.isFull, false)

    renders.push(pool.render({}, signal))
    assert.equal(pool.isFull, true)

    await Promise.all(renders)
    assert.equal(pool.isFull, false)
})

test('the render process does not receive the request limits', async () => {
    const { payload } = await pool.render({ template: 'x', allowed_requests: [], max_requests: 5 }, signal)

    assert.deepEqual(payload, { template: 'x' })
})

test('the render process has no network access', { skip: !canBlockNetwork && 'Needs Node 25' }, async () => {
    let requests = 0
    const server = http.createServer((request, response) => {
        requests++
        response.end()
    })
    await once(server.listen(0, '127.0.0.1'), 'listening')

    const { network } = await pool.render({ url: `http://127.0.0.1:${server.address().port}` }, signal)
    server.close()

    assert.equal(network, 'ERR_ACCESS_DENIED')
    assert.equal(requests, 0)
})

test('the render process can not write files or read secrets', async (t) => {
    const directory = mkdtempSync(join(tmpdir(), 'rapidez-ssr-'))
    t.after(() => rmSync(directory, { recursive: true }))
    process.env.SECRET = 'secret'

    const run = async (script) => (await pool.render({ script }, signal)).output
    const file = JSON.stringify(join(directory, 'file'))

    assert.equal(await run(`(await import('node:fs')).writeFileSync(${file}, 'x')`), 'ERR_ACCESS_DENIED')
    assert.equal(await run(`new (await import('node:sqlite')).DatabaseSync(${file})`), 'ERR_UNKNOWN_BUILTIN_MODULE')
    assert.equal(await run(`return (await import('node:process')).env.SECRET ?? 'no secret'`), 'no secret')
    await assert.rejects(run(`(await import('node:v8')).setFlagsFromString('--trace-turbo')`), /The render process stopped/)
    assert.deepEqual(readdirSync(directory), [])
})
