// The custom v-txt / v-htm directives set the content when mounted,
// which doesn't happen server side. The native ones do work with SSR, but
// don't allow children. The children are only a PHP rendered fallback for
// when Vue isn't loaded, so they're removed as Vue renders the content here.
const contentDirectives = { 'v-txt': 'v-text', 'v-htm': 'v-html' }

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

    // Elements within (slot) templates live in a separate fragment.
    fragment.querySelectorAll('template').forEach((template) => replaceContentDirectives(template.content))
}

export function prepareTemplate(template) {
    const parser = document.createElement('template')
    parser.innerHTML = template
    replaceContentDirectives(parser.content)

    return parser.innerHTML
}
