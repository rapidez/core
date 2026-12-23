<script>
import { user } from '../../stores/useUser'
import { history } from 'instantsearch.js/es/lib/routers'
import InstantSearchMixin from '../Search/InstantSearchMixin.vue'
import Pagination from 'vue-instantsearch/vue3/es/src/components/Pagination.vue.js'
import SearchBox from 'vue-instantsearch/vue3/es/src/components/SearchBox.vue.js'
import RangeInput from 'vue-instantsearch/vue3/es/src/components/RangeInput.vue.js'
import HierarchicalMenu from 'vue-instantsearch/vue3/es/src/components/HierarchicalMenu.vue.js'
import RefinementList from 'vue-instantsearch/vue3/es/src/components/RefinementList.vue.js'
import SortBy from 'vue-instantsearch/vue3/es/src/components/SortBy.vue.js'
import { toRaw } from 'vue'
import { instantsearchMiddlewares } from '../../stores/useInstantsearchMiddlewares'

export default {
    mixins: [InstantSearchMixin],
    components: {
        Pagination,
        SearchBox,
        RangeInput,
        HierarchicalMenu,
        RefinementList,
        SortBy,
    },
    props: {
        index: {
            type: String,
            default: () => window.config.index.product,
        },
        query: {
            type: Function,
            default: () => [],
        },
        categoryId: {
            type: Number,
        },
        rootPath: {
            type: Array,
        },
        baseFilters: {
            type: Function,
            default: () => [],
        },
        filterQueryString: {
            type: String,
        },
        configCallback: {
            type: Function,
        },
        ssrId: {
            type: String,
        },
        useSearchTitle: {
            type: Boolean,
            default: false,
        },
        transformItems: {
            type: Function,
            default: (items) => items,
        },
    },

    data() {
        return {
            searchkit: null,
            searchClient: null,
            destroyed: false,
            utmFields: [],
            instantSearchInstance: null,
            uiState: {},
            ssrReplaced: import.meta.env.SSR || !this.ssrElement(),
            ssrHydrating: false,
        }
    },

    render() {
        return this.$slots.default(this)
    },

    unmounted() {
        this.destroyed = true
    },

    computed: {
        hitsPerPage() {
            let hasDefault = this.$root.config.grid_per_page_values.includes(this.$root.config.grid_per_page)

            return this.$root.config.grid_per_page_values
                .map(function (pages, index) {
                    return {
                        label: pages,
                        value: pages,
                        default: hasDefault ? pages == config.grid_per_page : index == 0,
                    }
                })
                .concat({ label: this.$root.config.translations.all, value: 10000 })
        },

        sortOptions() {
            let groupId = user?.value?.group_id || 0
            let sorting = structuredClone(config.searchkit.sorting)
            let field = 'prices.' + groupId + '.min_price'

            if ('_price_asc' in sorting) {
                sorting['_price_asc']['field'] = field
            }

            if ('_price_desc' in sorting) {
                sorting['_price_desc']['field'] = field
            }

            return Object.values(sorting)
        },

        routing() {
            let routerParams = {
                cleanUrlOnDispose: false,
            }

            if (this.useSearchTitle) {
                routerParams['windowTitle'] = this.windowTitle
            }

            return {
                router: history(routerParams),
                stateMapping: {
                    routeToState: this.routeToState,
                    stateToRoute: this.stateToRoute,
                },
            }
        },

        superRefinements() {
            return Object.entries(this.uiState[this.index]?.refinementList || {}).filter(([key]) => key.startsWith('super_'))
        },

        rangeAttributes() {
            return config.filterable_attributes
                .filter((filter) => filter.input == 'price')
                .map((filter) => filter.code)
                .concat(config.searchkit.range_attributes ?? [])
        },
    },

    methods: {
        ssrElement() {
            return this.ssrId ? document.querySelector(`[data-ssr-listing="${this.ssrId}"]`) : null
        },

        // POC: start with the results from the server render, so there is no
        // search request needed for the first render.
        useSsrResults(instantSearchInstance) {
            if (import.meta.env.SSR || instantSearchInstance.started) {
                return
            }

            const element = this.ssrId ? document.getElementById(`${this.ssrId}-results`) : null
            const results = element ? JSON.parse(element.textContent) : null
            element?.remove()

            if (results) {
                instantSearchInstance._initialResults = results
                // The widgets are async components, added after start(). By default
                // instantsearch only skips the search for widgets added in the
                // same tick, so we reset that ourselves once they're loaded.
                instantSearchInstance._manuallyResetScheduleSearch = true
                this.ssrHydrating = true
                this.requestCount++
            }
        },

        finishSsrHydration(instantSearchInstance) {
            if (!this.ssrHydrating) {
                return
            }

            import('../../instantsearch-components').then(() =>
                setTimeout(() => {
                    this.ssrHydrating = false
                    instantSearchInstance._resetScheduleSearch?.()
                    instantSearchInstance.scheduleRender()
                }),
            )
        },

        getMiddlewares() {
            return [
                ({ instantSearchInstance }) => {
                    this.instantSearchInstance = instantSearchInstance
                    this.useSsrResults(instantSearchInstance)

                    return {
                        onStateChange: ({ uiState }) => {
                            this.uiState = uiState
                        },
                        subscribe: () => {
                            if (this.ssrReplaced) {
                                return
                            }

                            const onRender = () => {
                                if (this.ssrHydrating) {
                                    return
                                }

                                if (!instantSearchInstance.helper?.lastResults && instantSearchInstance.status !== 'error') {
                                    return
                                }

                                instantSearchInstance.removeListener('render', onRender)
                                this.ssrReplaced = true
                                this.$nextTick(() => this.ssrElement()?.remove())
                            }

                            instantSearchInstance.addListener('render', onRender)
                        },
                        started: () => this.finishSsrHydration(instantSearchInstance),
                        unsubscribe: () => {},
                    }
                },
                ...instantsearchMiddlewares,
            ]
        },
        async getInstantSearchClientConfig() {
            const config = await InstantSearchMixin.methods.getInstantSearchClientConfig.bind(this).call()

            config.getBaseFilters = this.getBaseFilters
            config.getQuery = this.getQuery

            return config
        },

        async getSearchSettings() {
            let config = await InstantSearchMixin.methods.getSearchSettings.bind(this).call()

            return this.configCallback ? this.configCallback(config) : config
        },

        getBaseFilters() {
            if (this.categoryId) {
                return this.baseFilters().concat([
                    {
                        query_string: {
                            query: `(visibility:(2 OR 4) OR (NOT _exists_:visibility)) AND (category_ids:${this.categoryId})`,
                        },
                    },
                ])
            }

            let extraFilters = []
            if (this.filterQueryString) {
                extraFilters.push({
                    query_string: {
                        query: this.filterQueryString,
                    },
                })
            }

            return this.baseFilters().concat(extraFilters)
        },

        getQuery(query, search_attributes, config) {
            let extraQueries = []

            if (this.categoryId) {
                extraQueries.push(this.$root.categoryPositions(this.categoryId))
            }

            // __NO_QUERY__ is a temporary band-aid for https://github.com/searchkit/searchkit/pull/1407
            if (query && query !== '__NO_QUERY__') {
                extraQueries.push(this.relevanceQueryMatch(query, search_attributes, config?.fuzziness, config))
            }

            return this.query().concat(extraQueries)
        },

        windowTitle(routeState) {
            if (this.destroyed) {
                return null
            }

            if (!routeState.q) {
                return window.config.translations.search.title
            }

            return window.config.translations.search.title + ': ' + routeState.q
        },

        stateToRoute(uiState) {
            let data = uiState[this.index]

            // Remove the root path from the category if it's in there
            let category = [...(data.hierarchicalMenu?.category_lvl1 ?? [])]
            for (let i = 0; i < this.rootPath?.length && category?.length && category[0] == this.rootPath[i]; i++) {
                category.splice(0, 1)
            }

            // Use `toRaw` on all of the entries in the refinementList to get rid of reactive Vue proxies
            // Avoids the `DataCloneError` with unknown parameters
            let rawRefinementList = Object.fromEntries(
                Object.entries(data.refinementList || {}).map(([key, values]) => [key, toRaw(values)]),
            )

            return {
                ...(data.range || {}),
                ...rawRefinementList,
                category: category?.length ? category.join('--') : undefined,
                q: data.query !== '__NO_QUERY__' ? data.query : undefined,
                page: data.page > 0 ? String(data.page) : undefined,
                sort: data.sortBy,
                hits: data.hitsPerPage != config.grid_per_page ? data.hitsPerPage : undefined,
                ...toRaw(this.utmFields),
            }
        },

        // Transform Reactivesearch route filters to Instantsearch format.
        legacyRouteToState(routeState) {
            return Object.fromEntries(
                Object.entries(routeState).map(([key, values]) => {
                    if (typeof values !== 'string' && values.length !== 1) {
                        return [key, values]
                    }

                    let val = Array.isArray(values) ? values[0] : values

                    if (typeof val !== 'string' || !val.startsWith('[') || !val.endsWith(']')) {
                        return [key, values]
                    }

                    try {
                        const newValues = JSON.parse(val)

                        if (Array.isArray(newValues)) {
                            return [key, newValues]
                        }
                    } catch (e) {}

                    return [key, values]
                }),
            )
        },

        routeToState(routeState) {
            routeState = this.legacyRouteToState(routeState)

            let ranges = Object.fromEntries(Object.entries(routeState).filter(([key]) => this.isRangeAttribute(key)))

            this.utmFields = Object.fromEntries(Object.entries(routeState).filter(([key]) => key.startsWith('utm_')))

            let refinementList = Object.fromEntries(
                Object.entries(routeState)
                    .filter(([key]) => !['q', 'hits', 'sort', 'page', 'category'].includes(key))
                    .filter(([key]) => !this.isRangeAttribute(key))
                    .filter(([key]) => !key.startsWith('utm_'))
                    .map(([key, refinement]) => [key, typeof refinement === 'string' ? refinement.split(',') : refinement]),
            )

            const categories = [...(this.rootPath || []), ...(routeState.category?.split('--') || [])]

            return {
                [this.index]: {
                    range: ranges,
                    refinementList: refinementList,
                    hierarchicalMenu: { category_lvl1: categories.length ? categories : null },
                    query: routeState.q || '__NO_QUERY__',
                    page: Number(routeState.page),
                    sortBy: routeState.sort,
                    hitsPerPage: routeState.hits ? Number(routeState.hits) : undefined,
                },
            }
        },

        withFilters(items) {
            return items
                .map((item) => ({
                    filter: config.filterable_attributes.find((filter) => filter.code === item.attribute),
                    ...item,
                }))
                .filter((item) => item.filter)
        },

        withSwatches(items, filter) {
            return items.map((item) => ({
                swatch: window.config.swatches[filter?.base_code]?.options?.[item.value] ?? null,
                ...item,
            }))
        },

        isRelevantFilter(filterItems, minProductPercentage = null) {
            if (!filterItems?.length) {
                return false
            }

            if (filterItems.some((item) => item.isRefined)) {
                return true
            }

            if (!this.instantSearchInstance) {
                return true
            }
            const totalHits = this.instantSearchInstance?.helper?.lastResults?.nbHits
            if (!totalHits) {
                return true
            }
            if (isNaN(minProductPercentage) || minProductPercentage === null) {
                minProductPercentage = window.config.searchkit.min_filter_product_percentage ?? 10
            }

            const resultCount = filterItems.reduce((sum, item) => item.count + sum, 0)

            return resultCount / totalHits > minProductPercentage / 100
        },

        isRangeAttribute(key) {
            return this.rangeAttributes.includes(key) || /^prices\.\d+\.min_price$/.test(key)
        },

        isRelevantRange(filterCode, minProductPercentage = null) {
            if (Object.keys(this.instantSearchInstance?.helper?.state?.numericRefinements?.[filterCode] || {}).length) {
                return true
            }

            if (!this.instantSearchInstance) {
                return true
            }

            const totalHits = this.instantSearchInstance?.helper?.lastResults?.nbHits
            const facetStats = this.instantSearchInstance?.helper?.lastResults?.facets_stats?.[filterCode]
            if (!totalHits || !facetStats) {
                return true
            }
            if (isNaN(minProductPercentage) || minProductPercentage === null) {
                minProductPercentage = window.config.searchkit.min_filter_product_percentage ?? 10
            }

            const resultCount = facetStats.sum / facetStats.avg

            return resultCount / totalHits > minProductPercentage / 100
        },
    },
}
</script>
