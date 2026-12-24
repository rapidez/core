<script>
import { GraphQLError } from '../../fetch'
import { user } from '../../stores/useUser'
import { mask, refreshMask } from '../../stores/useMask'
import { reactive } from 'vue'

export default {
    inject: {
        instantSearchInstance: {
            from: '$_ais_instantSearchInstance',
            default: () => {
                return {
                    helper: {
                        state: {
                            disjunctiveFacetsRefinements: {},
                        },
                    },
                }
            },
        },
    },

    props: {
        product: {
            type: Object,
            default: () => config.product || {},
        },
        defaultQty: {
            type: Number,
            default: 1,
        },
        addedDuration: {
            type: Number,
            default: 3000,
        },
        notifySuccess: {
            type: Boolean,
            default: false,
        },
        notifyError: {
            type: Boolean,
            default: true,
        },
        callback: {
            type: Function,
        },
        urlParams: {
            type: Boolean,
            default: false,
        },
        disableProductRedirect: {
            type: Boolean,
            default: false,
        },
    },

    data: () => ({
        qty: 1,
        options: {},
        customOptions: {},
        customSelectedOptions: {},
        extraCartItems: {},
        error: null,

        adding: false,
        added: false,

        price: 0,
        specialPrice: 0,
    }),

    mounted() {
        this.qty = this.defaultQty
        this.calculatePrices()

        this.$nextTick(() => {
            this.setDefaultOptions()
            this.setDefaultCustomSelectedOptions()

            if (this.urlParams) {
                this.setOptionsFromUrlParams()
            } else {
                this.setOptionsFromRefinements()
            }
        })
    },

    render() {
        return this.$slots.default(this)
    },

    methods: {
        async add() {
            if (this.shouldRedirectToProduct) {
                Turbo.visit(window.url(this.productUrl))
                return
            }

            if (this.adding) {
                return
            }

            this.added = false
            this.adding = true
            this.error = null

            try {
                if (!mask.value) {
                    await refreshMask()
                }

                let response = await window.magentoGraphQL(
                    `mutation ($cartId: String!, $cartItems: [CartItemInput!]!) {
                        addProductsToCart(cartId: $cartId, cartItems: $cartItems) {
                            cart { ...cart }
                            user_errors { code message }
                        }
                    }

                    ` + config.fragments.cart,
                    {
                        cartId: mask.value,
                        cartItems: this.cartItems,
                    },
                )

                // If there are user errors we may still get a newly updated cart back.
                await this.updateCart({}, response)

                if (response.data.addProductsToCart.user_errors.length) {
                    throw new Error(response.data.addProductsToCart.user_errors[0].message)
                }

                this.added = true
                setTimeout(() => {
                    this.added = false
                }, this.addedDuration)

                if (this.callback) {
                    await this.callback(this.product, this.qty)
                }

                window.$emit('cart-add', { product: this.product, simpleProduct: this.simpleProduct, qty: this.qty })

                if (this.notifySuccess) {
                    Notify(this.product.name + ' ' + window.config.translations.cart.add, 'success', [], window.url('/cart'))
                }

                if (config.redirect_cart) {
                    Turbo.visit(window.url('/cart'))
                }
            } catch (error) {
                console.error(error)
                this.error = error.message

                if (this.notifyError) {
                    Notify(error.message, 'error')
                }

                if (error?.response) {
                    try {
                        const responseData = await error.response.json()
                        if (GraphQLError.prototype.isPrototypeOf(error) && !(await this.checkResponseForExpiredCart({}, responseData))) {
                            // If there are errors we may still get a newly updated cart back.
                            await this.updateCart({}, responseData)
                        }
                    } catch (parseError) {
                        console.error('Could not parse add-to-cart error response', parseError)
                    }
                }
            } finally {
                this.adding = false
            }
        },

        calculatePrices: function () {
            let price = window.productPrice(this.simpleProduct)
            let specialPrice = window.productSpecialPrice(this.simpleProduct)

            if (this.currentTierPrice) {
                price = this.currentTierPrice.value
            }

            // Price additions for optionally selected options.
            price = window.sumPrices(price, this.priceAddition(price))
            specialPrice = window.sumPrices(specialPrice, this.priceAddition(specialPrice))

            this.price = price
            this.specialPrice = price > specialPrice ? specialPrice : null
        },

        getOptions: function (superAttributeCode) {
            if (window.config.swatches.hasOwnProperty(superAttributeCode)) {
                let swatchOptions = window.config.swatches[superAttributeCode].options

                return Object.values(this.product[`super_${superAttributeCode}_values`])
                    .map((value) => Object.values(swatchOptions).find((swatch) => swatch.value === value.value))
                    .filter(Boolean)
                    .sort((a, b) => a.label.localeCompare(b.label))
                    .sort((a, b) => a.sort_order - b.sort_order)
            }

            return {}
        },

        setCustomOptionFile(event, optionId) {
            let file = event.target.files[0]
            let maxSize = window.config.max_upload_size

            if (file?.size > maxSize * 1024 * 1024) {
                event.target.setCustomValidity(window.config.translations.errors.file_too_large.replace(':size', maxSize))
                event.target.reportValidity()
                this.customOptions[optionId] = undefined
                return
            }

            event.target.setCustomValidity('')

            if (!file) {
                return
            }

            let reader = new FileReader()
            reader.onerror = (error) => alert(error)
            reader.onload = () => {
                let [type, data] = reader.result.split(';', 4)

                if (!data) {
                    this.customOptions[optionId] = undefined
                    return
                }

                let value = {
                    base64_encoded_data: data.replace('base64,', ''),
                    type: type.replace('data:', ''),
                    name: file.name,
                }
                this.customOptions[optionId] = JSON.stringify(value)
            }
            reader.readAsDataURL(file)
        },

        priceAddition: function (basePrice) {
            let addition = 0
            if (!this?.product?.options) {
                return addition
            }

            let optionEntries = Object.entries(this.customOptions)
            let selectedOptionEntries = Object.entries(this.customSelectedOptions)

            ;[...optionEntries, ...selectedOptionEntries].forEach(([key, vals]) => {
                ;[vals].flat().forEach((val) => {
                    if (!val) {
                        return
                    }

                    try {
                        let option = this.product.options.find((option) => option.option_id == key)
                        let optionPrice = option.price || option.values?.find((value) => value.option_type_id == val)?.price

                        if (optionPrice.price_type == 'fixed') {
                            addition += parseFloat(optionPrice.price)
                        } else {
                            addition += (parseFloat(basePrice) * parseFloat(optionPrice.price)) / 100
                        }
                    } catch (e) {
                        console.error('Price addition calcuation failed, prices may display incorrect!', this, e)
                    }
                })
            })

            return addition
        },
        async setDefaultOptions() {
            if (!window.config.add_to_cart?.auto_select_configurable_options || !this.product?.super_attributes) {
                return
            }
            // We do not loop and use the values of enabledOptions directly.
            // This is on purpose in order to force recalculations of enabledOptions to be considered.
            Object.entries(this.product.super_attributes).forEach(([attributeId, attribute]) => {
                let value = this.enabledOptions[`super_${attribute.attribute_code}`]?.find(Boolean)
                if (value === undefined) {
                    return
                }

                this.options[attributeId] = value
            })
        },
        async setDefaultCustomSelectedOptions() {
            if (!window.config.add_to_cart?.auto_select_product_options || !this.product?.options) {
                return
            }

            this.product.options.map((option) => {
                if (!option.is_require || !option.values) {
                    return
                }
                let value = option.values
                    .sort((aValue, bValue) => aValue.sort_order - bValue.sort_order)
                    .find((value) => value.stock.is_in_stock)?.option_type_id
                if (!value) {
                    return
                }

                this.customSelectedOptions[option.option_id] = value
            })
        },
        async setOptionsFromValues(options) {
            Object.entries(options).forEach(([key, values]) => {
                if (!key || !values?.length) {
                    return
                }

                this.options[key] = values.at(-1)
            })
        },
        async setOptionsFromRefinements() {
            let options = Object.entries(this.refinementOptions)
            await this.setOptionsFromValues(Object.fromEntries(options))
        },
        async setOptionsFromUrlParams() {
            let options = Array.from(new URLSearchParams(window.location.search).entries())
            await this.setOptionsFromValues(this.optionsFromNamedOptions(options))
        },
        optionsFromNamedOptions(values) {
            // Options per super attribute that match the given named refinements
            return Object.fromEntries(
                Object.entries(this.product?.super_attributes || {}).map(([index, attribute]) => {
                    let attributeValues = values.find(([key, value]) => key === attribute.attribute_code)?.[1] || []
                    if (!Array.isArray(attributeValues)) {
                        attributeValues = [attributeValues]
                    }

                    // Filter out disabled options
                    return [
                        index,
                        attributeValues.filter((val) => this.enabledOptions[`super_${attribute.attribute_code}`].includes(val * 1)),
                    ]
                }),
            )
        },
    },

    computed: {
        currentThumbnail: function () {
            return this.simpleProduct?.thumbnail || this.images[0] || this.product?.thumbnail
        },

        hoverImage: function () {
            // Can't have a second image if there are no images
            if (!this.currentThumbnail || !this.images.length) {
                return null
            }

            // Return the second image if the thumbnail is also the first image
            if (this.currentThumbnail == this.images[0]) {
                return this.images[1] ?? null
            }

            // Otherwise, return the first image because the thumbnail is something else
            return this.images[0]
        },

        images: function () {
            return this.simpleProduct?.media?.filter((media) => media.media_type == 'image')?.map((media) => media.image) ?? []
        },

        matchingChildren: function () {
            let children = Object.values(this.product.children ?? {}).map((child) => child.entity_id)
            Object.entries(this.options).forEach(([attributeId, optionId]) => {
                let code = this.product.super_attributes?.[attributeId]?.attribute_code
                let option = this.product[`super_${code}_values`]?.[optionId]
                if (!option) {
                    return
                }

                // Subtract all children that don't fit this option
                children = children.filter((child) => option.children.some((optionChild) => optionChild == child))
            })

            // Remove out-of-stock products
            children = children.filter((child) => this.product.children[child].stock.is_in_stock)

            return children
        },

        shouldRedirectToProduct: function () {
            if (this.disableProductRedirect) {
                return false
            }

            // Never redirect if we're already on the product page
            if (window.location.pathname === this.product.url) {
                return false
            }

            // Products with product options always have to be set on the product page
            if (this.product?.has_options) {
                return true
            }

            // Check if all super_attributes have an option selected
            return Object.keys(this.product?.super_attributes || {}).join(',') !== Object.keys(this.options).join(',')
        },

        simpleProduct: function () {
            var product = this.product

            if (!product.super_attributes) {
                return product
            }

            if (!('children' in this.product)) {
                return product
            }

            if (Object.keys(this.product.children ?? {}).length == this.matchingChildren.length && this.matchingChildren.length > 1) {
                return product
            }

            if (this.matchingChildren.length) {
                product = Object.values(this.product.children ?? {}).find((child) => child.entity_id == this.matchingChildren[0])
            }

            return product
        },

        selectedOptions: function () {
            let selectedOptions = []

            Object.entries(this.options).forEach(([optionId, optionValue]) => {
                let attributeId = this.product.super_attributes?.[optionId]?.attribute_id
                if (!attributeId || optionValue === undefined || optionValue === null) {
                    return
                }
                selectedOptions.push(btoa('configurable/' + attributeId + '/' + optionValue))
            })

            Object.entries(this.customSelectedOptions).forEach(([optionId, optionValues]) => {
                ;[optionValues].flat().forEach((optionValue) => {
                    selectedOptions.push(btoa('custom-option/' + optionId + '/' + optionValue))
                })
            })

            return selectedOptions
        },

        productUrl: function () {
            let namedOptions = Object.fromEntries(
                Object.entries(this.options).map(([key, value]) => [this.product.super_attributes[key]?.attribute_code, value]),
            )

            let params = new URLSearchParams(namedOptions)
            if (params.size) {
                return this.product.url + '?' + params
            }

            return this.product.url
        },

        enteredOptions: function () {
            let enteredOptions = []

            Object.entries(this.customOptions).forEach(([key, val]) => {
                enteredOptions.push({
                    uid: btoa('custom-option/' + key),
                    value: val,
                })
            })

            return enteredOptions
        },

        cartItems: function () {
            return [
                {
                    sku: this.product.sku,
                    quantity: this.qty,
                    selected_options: this.selectedOptions,
                    entered_options: this.enteredOptions,
                },
                ...Object.values(this.extraCartItems).filter((item) => item?.sku && Number(item.quantity) > 0),
            ]
        },

        disabledOptions: function () {
            return Object.fromEntries(
                Object.entries(this.product.super_attributes).map(([currentAttributeId, attribute]) => {
                    let superCode = `super_${attribute.attribute_code}`

                    // Run the matchingChildren function above, but filter out the current attribute so that it doesn't end up filtering out itself
                    let matchingOrOwnChildren = Object.values(this.product.children ?? {}).map((child) => child.entity_id)
                    Object.entries(this.options).forEach(([attributeId, optionId]) => {
                        if (attributeId == currentAttributeId) {
                            return
                        }
                        let code = this.product.super_attributes[attributeId]?.attribute_code
                        let option = this.product[`super_${code}_values`]?.[optionId]
                        if (!option) {
                            return
                        }

                        matchingOrOwnChildren = matchingOrOwnChildren.filter((child) =>
                            option.children.some((optionChild) => optionChild == child),
                        )
                    })

                    // Remove out-of-stock products
                    matchingOrOwnChildren = matchingOrOwnChildren.filter((child) => this.product.children[child].stock.is_in_stock)

                    // Then find all options that don't match any of these children
                    let disabled = Object.entries(this.product[superCode + '_values'])
                        .filter(
                            ([optionId, option]) =>
                                !option.children.some((optionChild) => matchingOrOwnChildren.some((child) => optionChild == child)),
                        )
                        .map(([optionId]) => optionId)

                    return [superCode, disabled]
                }),
            )
        },

        enabledOptions: function () {
            return Object.fromEntries(
                Object.values(this.product.super_attributes).map((attribute) => {
                    let options = this.product[`super_${attribute.attribute_code}`]
                    let disabledOptions = this.disabledOptions[`super_${attribute.attribute_code}`]

                    return [
                        `super_${attribute.attribute_code}`,
                        options.filter((option) => !disabledOptions.some((disabledOption) => disabledOption == option)),
                    ]
                }),
            )
        },

        superRefinements() {
            // Note that `disjunctiveFacetsRefinements` is only one of 5 total sets of refinements that gets exposed by the state
            // It looks like all super attributes will end up in there, so right now it's the only one we check
            let disjunctiveFacetsRefinements = this.instantSearchInstance.helper.state.disjunctiveFacetsRefinements
            return Object.fromEntries(
                Object.entries(disjunctiveFacetsRefinements)
                    .filter(([key, value]) => key.startsWith('super_') && value.length > 0)
                    .map(([key, value]) => [key.replace('super_', ''), value]),
            )
        },

        refinementOptions() {
            return this.optionsFromNamedOptions(Object.entries(this.superRefinements))
        },

        tierPrices() {
            // Filter out non-matching customer group and calculate price for percentage types.
            const tierPrices =
                this.product?.tier_prices
                    ?.filter?.((price) => price.all_groups || price.customer_group_id === Number(user.value?.group_id ?? 0))
                    ?.map?.((tier_price) => {
                        const tier_price_copy = reactive({ ...tier_price })
                        tier_price_copy.qty = tier_price_copy.qty * 1
                        if (tier_price_copy.percentage_value === null) {
                            tier_price_copy.value = tier_price_copy.value * 1
                            tier_price_copy.percentage_value = Math.round(100 - (tier_price_copy.value * 100) / this.product.price)
                            if (tier_price_copy.percentage_value == 0 && tier_price_copy.value < this.product.price) {
                                tier_price_copy.percentage_value = 1
                            }
                            return tier_price_copy
                        }
                        tier_price_copy.percentage_value = tier_price_copy.percentage_value * 1
                        tier_price_copy.value = this.product.price - (this.product.price * tier_price_copy.percentage_value) / 100
                        return tier_price_copy
                    }) ?? []

            // Remove values that are not cheaper at higher quantities (or the same quantity if it's a different customer group).
            return tierPrices.filter((price) => !tierPrices.some((ref) => ref.qty <= price.qty && ref.value < price.value))
        },
        currentTierPrice() {
            return this.tierPrices.toSorted((a, b) => b.qty - a.qty).find((tierPrice) => tierPrice.qty <= this.qty)
        },
    },

    watch: {
        simpleProduct: {
            handler(newProduct, oldProduct) {
                if (newProduct.sku !== oldProduct.sku) {
                    window.$emit('product-super-attribute-change', newProduct)
                }
            },
        },
        customOptions: {
            handler() {
                this.calculatePrices()
            },
            deep: true,
        },
        customSelectedOptions: {
            handler() {
                this.calculatePrices()
            },
            deep: true,
        },
        options: {
            handler() {
                this.calculatePrices()
            },
            deep: true,
        },
        currentTierPrice: {
            handler() {
                this.calculatePrices()
            },
        },
        tierPrices: {
            handler() {
                this.calculatePrices()
            },
        },
    },
}
</script>
