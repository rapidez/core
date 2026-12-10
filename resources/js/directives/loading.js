import { useEventListener } from '@vueuse/core'

function isLoading(el) {
    return el.getAttribute('aria-disabled') === 'true'
}

function setLoading(el, loading) {
    loading ? el.setAttribute('aria-disabled', 'true') : el.removeAttribute('aria-disabled')
    el.loadingValue = el.value
}

function prevent(event) {
    if (!isLoading(event.currentTarget)) {
        return
    }

    event.preventDefault()
}

function revert(event) {
    if (!isLoading(event.currentTarget)) {
        return
    }

    event.stopImmediatePropagation()
    event.currentTarget.value = event.currentTarget.loadingValue
}

function setPointer(event) {
    event.currentTarget.loadingPointer = event.type === 'pointerdown'
}

function blur(event) {
    const el = event.currentTarget
    const pointer = el.loadingPointer
    el.loadingPointer = false

    if (!isLoading(el) || !pointer) {
        return
    }

    el.blur()
}

export default {
    mounted(el, binding) {
        useEventListener(el, ['beforeinput', 'click', 'mousedown'], prevent)
        useEventListener(el, ['pointerdown', 'pointercancel', 'click'], setPointer)
        useEventListener(el, 'focus', blur)
        useEventListener(el, ['input', 'change'], revert, { capture: true })

        setLoading(el, binding.value)
    },

    updated(el, binding) {
        setLoading(el, binding.value)
    },
}
