import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { createRapidezApp } from '../../root'
import { setUrl } from './browser.js'
import { SearchSession } from './SearchSession.js'
import { SsrInstantSearch } from './SsrInstantSearch.js'
import { prepareTemplate } from './template.js'

export class PageRenderer {
    #timings = {}

    async render({ url, template, config }) {
        const start = performance.now()
        setUrl(url)
        window.config = config

        const session = new SearchSession()
        const app = this.#createApp(prepareTemplate(template), session)

        await this.#measure('first_pass', () => renderToString(app))
        const results = await this.#measure('search', () => session.loadResults())
        session.startSecondPass()
        const html = await this.#measure('second_pass', () => renderToString(app))

        return { html, results, timings: { ...this.#timings, total: Math.round(performance.now() - start) } }
    }

    #createApp(template, session) {
        const app = createRapidezApp(createSSRApp, { template: `<div>${template}</div>` })

        document.dispatchEvent(new CustomEvent('vue:loaded', { detail: { vue: app } }))

        app._context.components['ais-instant-search'] = SsrInstantSearch
        app.provide('$_rapidez_ssr', session)
        app.config.warnHandler = () => {}

        return app
    }

    async #measure(name, task) {
        const start = performance.now()
        const result = await task()
        this.#timings[name] = Math.round(performance.now() - start)

        return result
    }
}
