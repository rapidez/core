<script>
export default {
    props: {
        ssrId: {
            type: String,
        },
    },

    data() {
        return {
            ssrReplaced: !this.ssrElement(),
            ssrHydrating: false,
        }
    },

    methods: {
        ssrMiddleware({ instantSearchInstance }) {
            this.useSsrResults(instantSearchInstance)

            return {
                subscribe: () => this.replaceSsrElementAfterRender(instantSearchInstance),
                started: () => this.finishSsrHydration(instantSearchInstance),
            }
        },

        ssrElement() {
            return this.ssrId ? document.querySelector(`[data-ssr-listing="${this.ssrId}"]`) : null
        },

        takeSsrResults() {
            const element = this.ssrId ? document.getElementById(`${this.ssrId}-results`) : null
            element?.remove()

            return element ? JSON.parse(element.textContent) : null
        },

        useSsrResults(instantSearchInstance) {
            const results = instantSearchInstance.started ? null : this.takeSsrResults()

            if (!results) {
                return
            }

            instantSearchInstance._initialResults = results
            // The widgets are async components, added after start(). By default
            // instantsearch only skips the search for widgets added in the
            // same tick, so we reset that ourselves once they're loaded.
            instantSearchInstance._manuallyResetScheduleSearch = true
            this.ssrHydrating = true
            this.requestCount++
        },

        async finishSsrHydration(instantSearchInstance) {
            if (!this.ssrHydrating) {
                return
            }

            await import('../../instantsearch-components')

            setTimeout(() => {
                this.ssrHydrating = false
                instantSearchInstance._resetScheduleSearch?.()
                instantSearchInstance.scheduleRender()
            })
        },

        replaceSsrElementAfterRender(instantSearchInstance) {
            if (this.ssrReplaced) {
                return
            }

            const replaceWhenReady = () => {
                const hasRendered = instantSearchInstance.helper?.lastResults || instantSearchInstance.status === 'error'

                if (this.ssrHydrating || !hasRendered) {
                    return
                }

                instantSearchInstance.removeListener('render', replaceWhenReady)
                this.ssrReplaced = true
                this.$nextTick(() => this.ssrElement()?.remove())
            }

            instantSearchInstance.addListener('render', replaceWhenReady)
        },
    },
}
</script>
