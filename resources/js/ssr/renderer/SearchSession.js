import { createServerRootMixin } from 'vue-instantsearch/vue3/es/src/util/createServerRootMixin.js'
import { waitForResults, getInitialResults } from 'instantsearch.js/es/lib/server.js'

export class SearchSession {
    isFirstPass = true
    #instances = []
    #position = 0

    nextInstance(options) {
        if (this.isFirstPass) {
            this.#instances.push(this.#createInstance(options))
        }

        const instance = this.#instances[this.#position]
        this.#position++

        return instance
    }

    loadResults() {
        return Promise.all(
            this.#instances.map(async (instance) => {
                const requestParams = await waitForResults(instance)
                const results = getInitialResults(instance.mainIndex, requestParams)
                instance.hydrate(results)

                return results
            }),
        )
    }

    startSecondPass() {
        this.isFirstPass = false
        this.#position = 0
    }

    #createInstance(options) {
        const instance = createServerRootMixin(options).data().instantsearch
        this.#applyWidgetParametersOnce(instance.mainIndex)

        return instance
    }

    #applyWidgetParametersOnce(index) {
        const addWidgets = index.addWidgets

        index.addWidgets = function (widgets) {
            addWidgets.call(this, widgets)
            widgets.flat().forEach((widget) => {
                widget.getWidgetSearchParameters = undefined
            })

            return this
        }
    }
}
