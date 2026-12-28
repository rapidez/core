import process from 'node:process'

const request = (url) =>
    fetch(url).then(
        () => 'reached',
        (error) => error.cause?.code ?? error.code,
    )

const run = (script) => new Function(`return (async () => { ${script} })()`)().catch((error) => error.code)

process.on('message', async ({ type, payload }) => {
    if (type !== 'render') {
        return
    }

    if (payload.crash) {
        process.exit(1)
    }

    const network = payload.url && (await request(payload.url))
    const output = payload.script && (await run(payload.script))
    process.send({ type: 'rendered', result: { pid: process.pid, payload, network, output } })
})

process.send({ type: 'ready' })
