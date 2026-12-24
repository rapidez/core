import { StorageSerializers, useLocalStorage, useMemoize } from '@vueuse/core'
import { computed, watch } from 'vue'
import { GraphQLError } from '../fetch'
import { clearMask, mask } from './useMask'
import { user } from './useUser'

const cartStorage = useLocalStorage('cart', {}, { serializer: StorageSerializers.object })
let age = 0
let currentRefresh = null
let cartWriteSeq = 0

export const refresh = async function (force = false) {
    if (!mask.value) {
        cartStorage.value = {}
        return false
    }

    if (currentRefresh) {
        console.debug('Refresh canceled, request already in progress...')
        return currentRefresh
    }

    if (!force && Date.now() - age < 5000) {
        // The latest cart info is 5 seconds old, we do not need to refresh.
        return
    }

    age = Date.now()

    return (currentRefresh = (async function () {
        try {
            let response = await window.magentoGraphQL(
                `query getCart($cart_id: String!) { cart (cart_id: $cart_id) { ...cart } }

                ` + config.fragments.cart,
                { cart_id: mask.value },
            )

            window.app.config.globalProperties.updateCart([], response)
        } catch (error) {
            console.error(error)
            GraphQLError.prototype.isPrototypeOf(error) &&
                window.app.config.globalProperties.checkResponseForExpiredCart({}, await error?.response?.json())

            return false
        }
    })().finally(() => {
        currentRefresh = null
    }))
}

export const clear = async function () {
    await clearMask()
    await refresh()
    await clearAddresses()
}

export const clearAddresses = async function () {
    useLocalStorage('billing_address').value = null
    useLocalStorage('shipping_address').value = null
}

export const setGuestEmailOnCart = async function (email) {
    await window
        .magentoGraphQL(config.queries.setGuestEmailOnCart, {
            cart_id: mask.value,
            email: email,
        })
        .then((response) => window.app.config.globalProperties.updateCart([], response))
}

export const linkUserToCart = async function () {
    await window
        .magentoGraphQL(
            `mutation ($cart_id: String!) { assignCustomerToGuestCart (cart_id: $cart_id) { ...cart } }

            ` + config.fragments.cart,
            {
                cart_id: mask.value,
            },
            {
                retryOnCartError: false,
            },
        )
        .then((response) => window.app.config.globalProperties.updateCart([], response))
        .catch(() => fetchCustomerCart())
}

export const fetchCustomerCart = async function () {
    await window
        .magentoGraphQL(
            `query { customerCart { ...cart } }

            ` + config.fragments.cart,
        )
        .then((response) => window.app.config.globalProperties.updateCart([], response))
}

export const fetchGuestCart = async function () {
    await window
        .magentoGraphQL(
            `mutation { createGuestCart { cart { ...cart } } }

            ` + config.fragments.cart,
        )
        .then((response) => window.app.config.globalProperties.updateCart([], response))
}

export const fetchCart = async function () {
    if (user.value.is_logged_in) {
        await fetchCustomerCart()

        return
    }

    await fetchGuestCart()
}

export const loggedIn = async function () {
    if (mask.value) {
        await linkUserToCart()
    } else {
        await fetchCustomerCart()
    }
}

export const fetchAttributeValues = async function (attributes = []) {
    if (!attributes.length) {
        return { data: { customAttributeMetadataV2: { items: null } } }
    }

    return await window.magentoGraphQL(
        `
            query attributeValues($attributes: [AttributeInput!]!) {
                customAttributeMetadataV2(attributes: $attributes) {
                    items {
                        code
                        label
                        options {
                            label
                            value
                        }
                    }
                }
            }
        `,
        {
            attributes: attributes.map((attribute_code) => {
                return { attribute_code: attribute_code, entity_type: 'catalog_product' }
            }),
        },
    )
}

const fetchAttributeValuesMemo = useMemoize(fetchAttributeValues)

export const getAttributeValues = async function () {
    return await fetchAttributeValuesMemo(window.config.cart_attributes)
}

function addIsAddressComplete(address) {
    if (!address) {
        return address
    }

    return {
        ...address,
        isAddressComplete: isAddressComplete(address),
    }
}

function isAddressComplete(address) {
    if (!address) {
        return false
    }

    if (
        !address.firstname ||
        !address.lastname ||
        !address.street ||
        !address.street.join('').length ||
        !address.postcode ||
        !address.city ||
        !(address.country_code || (address.country && address.country.code))
    ) {
        return false
    }

    return true
}

export const checkAvailability = function (cartItem) {
    // Here we polyfill the is_available field. We need to do this
    // because the default is_available field supported by Magento
    // always returns true, even when a product is out of stock. This
    // should be fixed in the next Magento release, reference: https://github.com/magento/magento2/blame/2.4-develop/app/code/Magento/QuoteGraphQl/Model/CartItem/ProductStock.php#L61
    if ('stock_item' in cartItem.product && 'in_stock' in cartItem.product.stock_item && cartItem.product.stock_item.in_stock !== null) {
        return cartItem.product.stock_item.in_stock
    }

    // Without the use of compadre the in stock check can't be
    // done. We will need to always allow users to go on to
    // the checkout.
    return true
}

export const cart = computed({
    get() {
        if (!cartStorage.value?.id && mask.value) {
            refresh()
        }

        cartStorage.value.fixedProductTaxes = fixedProductTaxes(cartStorage.value)
        cartStorage.value.taxTotal = taxTotal(cartStorage.value)
        cartStorage.value.discountTotal = discountTotal(cartStorage.value)

        return cartStorage.value
    },
    set(value) {
        cartWriteSeq++
        const seq = cartWriteSeq

        if (value.itemsV2) {
            value.items = value.itemsV2.items
            delete value.itemsV2
        }

        value.shipping_addresses = value.shipping_addresses?.map(addIsAddressComplete)
        if (value.billing_address) {
            value.billing_address = addIsAddressComplete(value.billing_address)
            // Magento resets this flag every time the shipping address is saved,
            // it's set again when the billing address is saved with same_as_shipping.
            value.billing_address.same_as_shipping = Boolean(value.shipping_addresses?.[0]?.same_as_billing)

            if (value.billing_address.same_as_shipping) {
                // Magento drops the customer address id when it copies the shipping address.
                value.billing_address.customer_address_id = value.shipping_addresses[0].customer_address_id
            }
        }

        if (value.id && value.id !== mask.value) {
            // Linking user to cart will create a new mask, it will be returned in the id field.
            mask.value = value.id
        }

        getAttributeValues()
            .then((response) => {
                if (!response?.data?.customAttributeMetadataV2?.items) {
                    value.items = value.items.map((item) => {
                        item.is_available = checkAvailability(item)

                        return item
                    })

                    return
                }

                const mapping = Object.fromEntries(
                    response.data.customAttributeMetadataV2.items.map((attribute) => [
                        attribute.code,
                        {
                            label: attribute.label,
                            options: Object.fromEntries(attribute.options.map((value) => [value.value, value.label])),
                        },
                    ]),
                )

                value.items = value.items.map((cartItem) => {
                    cartItem.is_available = checkAvailability(cartItem)
                    cartItem.product.attribute_values = {}

                    for (const key in mapping) {
                        cartItem.product.attribute_values[key] = {
                            label: mapping[key].label,
                            value: cartItem.product[key],
                        }

                        if (cartItem.product.attribute_values[key].value === null) {
                            cartItem.product.attribute_values[key].value = []
                            continue
                        }

                        if (typeof cartItem.product.attribute_values[key].value === 'string') {
                            cartItem.product.attribute_values[key].value = cartItem.product.attribute_values[key].value.split(',')
                        }

                        if (typeof cartItem.product.attribute_values[key].value !== 'object') {
                            cartItem.product.attribute_values[key].value = [cartItem.product.attribute_values[key].value]
                        }

                        cartItem.product.attribute_values[key].value = cartItem.product.attribute_values[key].value.map(
                            (value) => mapping[key].options[value] || value,
                        )
                    }

                    return cartItem
                })
            })
            .finally(() => {
                //  Ignore this stale response if a newer started.
                if (seq !== cartWriteSeq) {
                    return
                }

                cartStorage.value = value
                age = Date.now()
            })
    },
})

export const fixedProductTaxes = (cart) => {
    let taxes = {}
    // Note: Magento does internal rounding before multiplying by the quantity, so we actually don't lose any precision here by using the rounded tax amount.
    cart?.items?.forEach((item) =>
        item.prices?.fixed_product_taxes?.forEach((tax) => (taxes[tax.label] = (taxes[tax.label] ?? 0) + tax.amount.value * item.quantity)),
    )
    return taxes
}

export const taxTotal = (cart) => {
    if (!cart?.prices?.applied_taxes?.length) {
        return 0
    }

    return cart.prices.applied_taxes.reduce((sum, tax) => sum + tax.amount.value, 0)
}

export const discountTotal = (cart) => {
    const discounts = cart?.prices?.discounts ?? []
    const total = {
        label: discounts
            .map((discount) => discount.label)
            .filter(Boolean)
            .join(', '),
        including_tax: 0,
        excluding_tax: 0,
    }

    if (!discounts.length) {
        return total
    }

    const sumAmounts = (items) => items.reduce((sum, discount) => sum + discount.amount.value, 0)
    const sumShipping = (field) =>
        (cart.shipping_addresses ?? []).reduce((sum, address) => sum + (address?.selected_shipping_method?.[field]?.value ?? 0), 0)

    const itemDiscount = sumAmounts(discounts.filter((discount) => discount.applied_to !== 'SHIPPING'))
    const shippingDiscount = sumAmounts(discounts.filter((discount) => discount.applied_to === 'SHIPPING'))

    if (!window.config.tax_after_discount) {
        total.including_tax = itemDiscount + shippingDiscount
        total.excluding_tax = itemDiscount + shippingDiscount

        return total
    } else {
        const shippingInclTax = sumShipping('price_incl_tax')
        const shippingExclTax = sumShipping('price_excl_tax')
        const shippingTax = shippingInclTax - shippingExclTax

        const discountTax =
            cart.prices.subtotal_including_tax.value - cart.prices.subtotal_excluding_tax.value + shippingTax - taxTotal(cart)
        const shippingTaxBase = window.config.shipping_includes_tax ? shippingInclTax : shippingExclTax
        const shippingDiscountTax = shippingTaxBase ? (shippingDiscount * shippingTax) / shippingTaxBase : 0
        const itemDiscountTax = discountTax - shippingDiscountTax

        total.including_tax =
            itemDiscount +
            shippingDiscount +
            (window.config.price_includes_tax ? 0 : itemDiscountTax) +
            (window.config.shipping_includes_tax ? 0 : shippingDiscountTax)
        total.excluding_tax = total.including_tax - discountTax

        return total
    }
}

window.setTimeout(() => {
    watch(mask, refresh)
    if (cartStorage.value?.id && !mask.value) {
        clear()
    }
})

export default () => cart
