<script>
import Client from '@searchkit/instantsearch-client'
import Searchkit, { RelevanceQueryMatch } from 'searchkit'
import { token } from '../../stores/useUser'
import { instantsearchMiddlewares } from '../../stores/useInstantsearchMiddlewares'
import { relevanceQueryModifiers } from '../../stores/useRelevanceQueryModifiers'
import { createInsightsMiddleware } from 'instantsearch.js/es/middlewares/createInsightsMiddleware'

export default {
    data: () => ({
        searchkit: null,
        searchClient: null,
        requestCount: 0,
    }),
    async mounted() {
        await this.initSearch()
        this.$watch('proxyHeaders', async () => {
            this.searchClient = null
            await this.$nextTick()
            await this.initSearch()
        })
    },
    methods: {
        async initSearch() {
            this.searchkit = await this.initSearchkit()
            this.searchClient = await this.initSearchClient()
        },

        getConnection() {
            if (this.proxyHeaders) {
                return {
                    host: window.url('/api/search'),
                    headers: this.proxyHeaders,
                }
            }

            let url = new URL(config.es_url)

            return {
                host: url.origin,
                auth: {
                    username: url.username,
                    password: url.password,
                },
            }
        },

        async initSearchClient() {
            return Client(this.searchkit, await this.getInstantSearchClientConfig())
        },

        async initSearchkit() {
            return new Searchkit({
                connection: this.getConnection(),
                search_settings: await this.getSearchSettings(),
            })
        },

        async getInstantSearchClientConfig() {
            return {
                hooks: {
                    beforeSearch: async (searchRequests) => {
                        return searchRequests.map((sr) => {
                            sr.request.params.highlightPreTag = '<mark>'
                            sr.request.params.highlightPostTag = '</mark>'
                            if (this.proxyHeaders) {
                                sr.body._source?.includes?.push('encrypted')
                            }
                            return sr
                        })
                    },
                    afterSearch: (searchRequests, searchResponses) => {
                        this.requestCount += searchResponses.length
                        return searchResponses
                    },
                },
            }
        },

        async getSearchSettings() {
            return config.searchkit
        },

        getMiddlewares() {
            return instantsearchMiddlewares
        },

        relevanceQueryMatch(query, search_attributes, fuzziness = 'AUTO:4,8', queryConfig = {}) {
            if (config.searchkit?.exact_numbers && /\d/.test(query)) {
                fuzziness = 0
            }

            const context = {
                query,
                search_attributes,
                fuzziness,
                indexName: queryConfig?.request?.indexName ?? this.index,
                config: queryConfig,
            }

            return relevanceQueryModifiers.reduce(
                (relevanceQuery, modifier) => modifier(relevanceQuery, context),
                RelevanceQueryMatch(query, search_attributes, fuzziness),
            )
        },
    },
    computed: {
        proxyHeaders() {
            if (token.value) {
                return config.proxy_customer_search ? { Authorization: `Bearer ${token.value}` } : null
            }

            return config.proxy_guest_search ? {} : null
        },

        middlewares() {
            return [
                createInsightsMiddleware({
                    insightsClient: null,
                    onEvent: (event) => {
                        this.$el.nextSibling.dispatchEvent(
                            new CustomEvent('insights-event:' + event.insightsMethod, {
                                bubbles: true,
                                detail: { insightsEvent: event },
                            }),
                        )
                    },
                }),
                ...this.getMiddlewares(),
            ]
        },
    },
}
</script>
