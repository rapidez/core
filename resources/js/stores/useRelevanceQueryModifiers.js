export let relevanceQueryModifiers = []

export function addRelevanceQueryModifier(modifierFn) {
    relevanceQueryModifiers.push(modifierFn)
}

export function removeRelevanceQueryModifier(modifierFn) {
    relevanceQueryModifiers = relevanceQueryModifiers.filter((registeredModifier) => registeredModifier !== modifierFn)
}
