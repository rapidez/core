// The custom v-txt / v-htm directives set the content when mounted,
// which doesn't happen server side. The native ones do work with SSR, but
// don't allow children. The children are only a PHP rendered fallback for
// when Vue isn't loaded, so they're removed as Vue renders the content here.
const contentDirectives = { 'v-txt': 'v-text', 'v-htm': 'v-html' }

// TODO: This is a workaround for a Vue bug, the SSR compiler doesn't allow a static value
// with v-model while the browser does since https://github.com/vuejs/core/issues/3596
function removeFallbackValues(fragment) {
    fragment.querySelectorAll('input[value], textarea[value]').forEach((element) => {
        const names = element.getAttributeNames()
        const hasModel = names.some((name) => name.startsWith('v-model'))
        const isChoice = ['radio', 'checkbox'].includes(element.type) || names.includes(':type') || names.includes('v-bind:type')

        if (hasModel && !isChoice) {
            element.removeAttribute('value')
        }
    })
}

function replaceContentDirectives(fragment) {
    fragment.querySelectorAll('[v-txt], [v-htm]').forEach((element) => {
        Object.entries(contentDirectives).forEach(([from, to]) => {
            if (!element.hasAttribute(from)) {
                return
            }

            element.setAttribute(to, element.getAttribute(from))
            element.removeAttribute(from)
        })

        element.replaceChildren()
    })
}

function replaceFallbacks(fragment) {
    replaceContentDirectives(fragment)
    removeFallbackValues(fragment)

    // Elements within (slot) templates live in a separate fragment.
    fragment.querySelectorAll('template').forEach((template) => replaceFallbacks(template.content))
}

export function prepareTemplate(template) {
    const parser = document.createElement('template')
    parser.innerHTML = template
    replaceFallbacks(parser.content)

    return parser.innerHTML
}
