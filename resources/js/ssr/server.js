import process from 'node:process'

if (process.send) {
    import('./renderer/start.js')
} else {
    import('./main/start.js')
}
