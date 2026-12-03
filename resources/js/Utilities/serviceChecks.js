/**
 * Whether a keurpunt on a keuring has been filled in, by its type: a switch
 * set either way, text or a number typed, one option picked, or at least one
 * ticked. The same test the server uses before a keuring can be closed.
 */
export function isCheckFilled(instance) {
    const type = instance.service_check?.type

    if (type === 'boolean') return instance.switch_state !== null && instance.switch_state !== undefined
    if (type === 'text' || type === 'number') return String(instance.description ?? '').trim() !== ''
    if (type === 'radio') return (instance.values ?? []).length === 1
    if (type === 'checkgroup') return (instance.values ?? []).length > 0

    return false
}

/**
 * The comparisons a keurpunt failed on a keuring: of each pair in
 * FaultEvaluator's result it is one of, the other end, how far the two lie
 * apart and how far they may.
 */
export function failedComparisonsOf(faults, serviceCheckId) {
    return (faults?.comparisons ?? []).flatMap(comparison => comparison.pairs
        .filter(pair => pair.status === 'fail' && (pair.first === serviceCheckId || pair.second === serviceCheckId))
        .map(pair => ({
            other: pair.first === serviceCheckId ? pair.second_label : pair.first_label,
            difference: pair.difference,
            max: pair.max,
            unit: pair.unit,
        })))
}
