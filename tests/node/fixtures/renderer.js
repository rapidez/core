import process from 'node:process'

const request = (url) =>
    fetch(url).then(
        () => 'reached',
        (error) => error.cause?.code ?? error.code,
    )

process.on('message', async ({ type, payload }) => {
    if (type !== 'render') {
        return
    }

    if (payload.crash) {
        process.exit(1)
    }

    const network = payload.url && (await request(payload.url))
    process.send({ type: 'rendered', result: { pid: process.pid, payload, network } })
})

process.send({ type: 'ready' })
