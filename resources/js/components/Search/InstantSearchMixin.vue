<script>
import Client from '@searchkit/instantsearch-client'
import Searchkit, { RelevanceQueryMatch } from 'searchkit'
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
        this.searchkit = await this.initSearchkit()
        this.searchClient = await this.initSearchClient()
    },
    // Only runs during SSR, where mounted() isn't called.
    async serverPrefetch() {
        this.searchkit = await this.initSearchkit()
        this.searchClient = await this.initSearchClient()
        // The results are there when rendering server side.
        this.requestCount = 1
    },
    methods: {
        async initSearchClient() {
            return Client(this.searchkit, await this.getInstantSearchClientConfig())
        },

        async initSearchkit() {
            let url = new URL(config.es_url)

            return new Searchkit({
                connection: {
                    host: url.origin,
                    auth: {
                        username: url.username,
                        password: url.password,
                    },
                },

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
            return {
                ...config.searchkit,
                // TODO: Remove when https://github.com/searchkit/searchkit/pull/1494 is merged and released
                facet_attributes: config.searchkit.facet_attributes?.map((facet) =>
                    typeof facet === 'string'
                        ? facet
                        : {
                              facetResponse: ({ buckets }) => Object.fromEntries(buckets.map(({ key, doc_count }) => [key, doc_count])),
                              ...facet,
                          },
                ),
            }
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
        middlewares() {
            return [
                createInsightsMiddleware({
                    insightsClient: null,
                    onEvent: (event) => {
                        if (import.meta.env.SSR) {
                            return
                        }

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
