// A fake browser environment so the existing Rapidez modules, which
// expect `window` and `document`, can be imported and rendered in Node.
// Must be imported before anything else in the SSR entry.
import { Window } from 'happy-dom'

const browser = new Window({
    url: 'http://localhost/',
    settings: {
        disableJavaScriptEvaluation: true,
        disableJavaScriptFileLoading: true,
        disableCSSFileLoading: true,
        disableIframePageLoading: true,
        navigator: { userAgent: 'Rapidez SSR' },
    },
})

const nodeGlobalsToReplace = ['navigator', 'localStorage', 'sessionStorage', 'Event', 'CustomEvent', 'EventTarget']

function browserGlobals() {
    const names = new Set(nodeGlobalsToReplace)

    for (let object = browser; object !== Object.prototype; object = Object.getPrototypeOf(object)) {
        Object.getOwnPropertyNames(object)
            .filter((name) => !(name in globalThis))
            .forEach((name) => names.add(name))
    }

    return names
}

function readFromBrowser(name) {
    const value = browser[name]
    const isClass = /^[A-Z]/.test(name)

    return typeof value === 'function' && !isClass ? value.bind(browser) : value
}

browserGlobals().forEach((name) => {
    Object.defineProperty(globalThis, name, {
        configurable: true,
        get: () => readFromBrowser(name),
        set: (value) => Object.defineProperty(globalThis, name, { configurable: true, writable: true, value }),
    })
})

// In the browser `window` is the global object, so `window.config = ...`
// makes `config` available as a bare global. Mimic that.
globalThis.window = globalThis
globalThis.self = globalThis

// In the browser config.js is loaded before the app, some modules read it on
// import (helpers.js creates a number formatter with the locale). Here it's
// set per request, so on import it's empty and those keep the default locale.
globalThis.config = {}

export function setUrl(url) {
    browser.happyDOM.setURL(url)
}
