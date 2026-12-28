import InstantSearch from 'vue-instantsearch/vue3/es/src/components/InstantSearch.js'

const { data: _data, created: _created, mounted: _mounted, ...instantSearchBase } = InstantSearch

// Replaces <ais-instant-search> during SSR. On the first pass it creates an
// instance and starts it so the widgets register and a search is done. On
// the second pass it reuses that, by then hydrated, instance so the widgets
// render with the results.
export const SsrInstantSearch = {
    ...instantSearchBase,
    inject: { session: { from: '$_rapidez_ssr' } },
    data() {
        return {
            instantSearchInstance: this.session.nextInstance({
                searchClient: this.searchClient,
                indexName: this.indexName,
                routing: this.routing,
                initialUiState: this.initialUiState,
                future: this.future,
            }),
        }
    },
    created() {
        if (this.session.isFirstPass) {
            this.instantSearchInstance.start()
            this.instantSearchInstance.started = false
        }
    },
}
