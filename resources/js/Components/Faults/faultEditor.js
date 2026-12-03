/**
 * What the parts of the fault editor share: the injection key, Dutch numbers,
 * and how a rule set reads as a sentence. The numbers on the canvas are worked
 * out by the server (FaultEvaluator); these helpers only describe a set while
 * it is being typed.
 */
export const FAULT_EDITOR_KEY = Symbol('fault-editor')

export const GROUP_TINTS = [
    { border: '#93c5fd', background: 'rgba(219, 234, 254, 0.45)', text: '#1d4ed8' },
    { border: '#c4b5fd', background: 'rgba(237, 233, 254, 0.5)', text: '#6d28d9' },
    { border: '#86efac', background: 'rgba(220, 252, 231, 0.5)', text: '#15803d' },
    { border: '#fdba74', background: 'rgba(255, 237, 213, 0.5)', text: '#c2410c' },
    { border: '#f9a8d4', background: 'rgba(252, 231, 243, 0.5)', text: '#be185d' },
    { border: '#5eead4', background: 'rgba(204, 251, 241, 0.5)', text: '#0f766e' },
    { border: '#fcd34d', background: 'rgba(254, 243, 199, 0.5)', text: '#b45309' },
    { border: '#cbd5e1', background: 'rgba(241, 245, 249, 0.6)', text: '#334155' },
]

const formatter = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 4 })

export function nlNumber(value) {
    return value === null || value === undefined || Number.isNaN(value) ? '—' : formatter.format(value)
}

/** A typed number as a person types it here: a comma is the decimal sign, a dot only groups thousands when a comma follows. */
export function parseNumber(value) {
    if (value === null || value === undefined) return null
    let text = String(value).trim().replace(/\s/g, '')
    if (text === '') return null
    if (text.includes(',')) text = text.replace(/\./g, '').replace(',', '.')
    const number = Number(text)

    return Number.isFinite(number) ? number : null
}

export function withUnit(value, unit) {
    return unit ? `${nlNumber(value)} ${unit}` : nlNumber(value)
}

export function ruleText(rule, unit) {
    const value = parseNumber(rule.value)
    if (value === null) return rule.kind === 'relative' ? '…%' : '…'

    return rule.kind === 'relative' ? `${nlNumber(value)}%` : withUnit(value, unit)
}

/** "5% of 180 N, strengste": a set in a few words. */
export function setSummary(set, unit) {
    const rules = (set?.rules ?? []).filter(rule => parseNumber(rule.value) !== null)
    if (!rules.length) return null
    const parts = rules.map(rule => ruleText(rule, unit))
    if (parts.length === 1) return parts[0]

    return parts.join(' of ') + (set.combine === 'widest' ? ', ruimste' : ', strengste')
}

/** The allowance at a nominal value, as FaultEvaluator works it out, for the explanation beside the rules. */
export function allowance(set, nominal) {
    if (nominal === null || nominal === undefined) return null
    const values = (set?.rules ?? [])
        .map(rule => ({ kind: rule.kind, value: parseNumber(rule.value) }))
        .filter(rule => rule.value !== null)
        .map(rule => (rule.kind === 'relative' ? Math.abs(nominal) * rule.value / 100 : rule.value))
    if (!values.length) return null

    return set.combine === 'widest' ? Math.max(...values) : Math.min(...values)
}

export const STATUS_LOOK = {
    ok: { text: 'Binnen', classes: 'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-900/30 dark:text-green-300' },
    fail: { text: 'Buiten', classes: 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-900/30 dark:text-red-300' },
    open: { text: 'Open', classes: 'bg-slate-50 text-slate-600 ring-slate-500/20 dark:bg-slate-700 dark:text-slate-300' },
    none: { text: 'Geen', classes: 'bg-slate-50 text-slate-500 ring-slate-500/10 dark:bg-slate-700 dark:text-slate-400' },
    dormant: { text: 'Wacht', classes: 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-900/30 dark:text-amber-300' },
}

let sequence = 0

export function newKey(prefix) {
    sequence++

    return `${prefix}${Date.now().toString(36)}${sequence}`
}
