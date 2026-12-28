import process from 'node:process'

const pending = new Map()
let count = 0

process.on('message', ({ type, id, status, headers, body, error }) => {
    if (type !== 'response') {
        return
    }

    const { resolve, reject } = pending.get(id)
    pending.delete(id)

    if (error) {
        reject(new Error(error))
    } else {
        resolve(new Response(body, { status, headers }))
    }
})

globalThis.fetch = (url, { method = 'GET', headers, body } = {}) =>
    new Promise((resolve, reject) => {
        const id = count++

        pending.set(id, { resolve, reject })
        process.send({
            type: 'request',
            id,
            url: new URL(url, window.location.href).href,
            method,
            headers: Object.fromEntries(new Headers(headers)),
            body,
        })
    })
