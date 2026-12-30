import { ref } from 'vue'
import { rapidezAPI } from '../fetch'
import { on } from '../polyfills/emit'
import { user } from './useUser'

export const groupPrices = ref({})

export const fetchGroupPrices = async function () {
    const product = window.config.product

    if (!window.config.hide_group_prices || !product || !user.value?.group_id) {
        return
    }

    try {
        Object.assign(groupPrices.value, await rapidezAPI('GET', `product/${product.entity_id}/prices`))
    } catch (error) {
        console.error(error)
    }
}

export const clearGroupPrices = function () {
    if (window.config.hide_group_prices) {
        groupPrices.value = {}
    }
}

document.addEventListener('vue:loaded', fetchGroupPrices)
on('logged-in', fetchGroupPrices, { autoRemove: false })
on('logged-out', clearGroupPrices, { autoRemove: false })
