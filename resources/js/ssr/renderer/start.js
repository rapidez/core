import './browser.js'
import './fetch.js'
import process from 'node:process'

process.on('uncaughtException', (error) => console.error('Uncaught', error))
process.on('unhandledRejection', (error) => console.error('Unhandled', error))
process.on('disconnect', () => process.exit())
process.on('SIGTERM', () => {})
process.on('SIGINT', () => {})

async function loadRenderer() {
    await import('rapidez-ssr-app')

    return new (await import('./PageRenderer.js')).PageRenderer()
}

async function handleRender(renderer, payload) {
    try {
        process.send({ type: 'rendered', result: await renderer.render(payload) })
    } catch (error) {
        console.error(error)
        process.send({ type: 'rendered', error: error.message })
    }
}

try {
    const renderer = await loadRenderer()

    process.on('message', ({ type, payload }) => type === 'render' && handleRender(renderer, payload))
    process.send({ type: 'ready' })
} catch (error) {
    console.error(error)
    process.exit(1)
}
