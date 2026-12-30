import { useScriptTag } from '@vueuse/core'

const { load, unload } = useScriptTag('https://www.google.com/recaptcha/api.js?render=explicit', undefined, { manual: true })
let currentWidget = null

export const needsRecaptcha = function (query) {
    return window.config.recaptcha && window.config.recaptcha_mutations?.some((mutation) => new RegExp(`\\b${mutation}\\b`).test(query))
}

export const getRecaptchaToken = async function () {
    const widget = await (currentWidget ??= renderWidget())

    return await window.grecaptcha.execute(widget, { action: 'submit' })
}

async function renderWidget() {
    try {
        if (!window.grecaptcha) {
            await load()
        }

        await new Promise((resolve) => window.grecaptcha.ready(resolve))

        const container = document.createElement('div')
        document.documentElement.append(container)

        return window.grecaptcha.render(container, { sitekey: window.config.recaptcha, size: 'invisible' })
    } catch (error) {
        console.error(error)
        unload()
        currentWidget = null

        throw new Error(window.config.translations.errors.wrong)
    }
}
