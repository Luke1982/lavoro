<template>
    <div class="space-y-4">
        <p class="text-sm text-slate-600 dark:text-slate-300">
            Vul aflezingen in zoals de monteur dat doet. Het canvas kleurt mee.
        </p>
        <p v-if="error" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-300">{{ error }}</p>

        <ul data-tour="faults.trial.readings" class="divide-y divide-slate-100 dark:divide-slate-700">
            <li v-for="check in checks" :key="check.service_check_id" class="flex items-center gap-3 py-2">
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-slate-900 dark:text-white">
                        {{ check.name }}
                        <span class="text-slate-500 dark:text-slate-400">· {{ check.nominal === null ? '—' : withUnit(check.nominal, check.unit) }}</span>
                    </p>
                    <p class="text-xs text-slate-500 tabular-nums dark:text-slate-400">{{ range(check) }}</p>
                </div>
                <input type="text" inputmode="decimal" :value="readings[check.service_check_id] ?? ''"
                    :aria-label="`Aflezing ${check.name}`"
                    class="w-24 rounded-md border-0 py-1 px-2 text-right text-sm tabular-nums ring-1 ring-inset ring-slate-300 transition-shadow focus:ring-2 focus:ring-lavoro-blue dark:bg-slate-900 dark:text-white dark:ring-slate-600"
                    @input="setReading(check.service_check_id, $event.target.value)">
                <span class="min-w-14 shrink-0 whitespace-nowrap rounded-full px-2 py-0.5 text-center text-[11px] font-semibold ring-1 ring-inset transition-colors duration-300"
                    :class="lookOf(check).classes">{{ lookOf(check).text }}</span>
            </li>
        </ul>

        <div v-if="comparisons.length" data-tour="faults.trial.comparisons" class="space-y-2">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Onderlinge vergelijkingen</p>
            <div v-for="comparison in comparisons" :key="comparison.key"
                class="rounded-lg border px-3 py-2 transition-colors duration-300"
                :class="comparison.status === 'fail' ? 'border-red-200 bg-red-50 dark:border-red-800 dark:bg-red-900/20' : 'border-slate-200 dark:border-slate-700'">
                <div class="flex items-center justify-between gap-2">
                    <p class="truncate text-sm font-medium text-slate-900 dark:text-white">
                        {{ comparison.first_name }} ↔ {{ comparison.second_name }}
                    </p>
                    <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset"
                        :class="STATUS_LOOK[comparison.status].classes">{{ STATUS_LOOK[comparison.status].text }}</span>
                </div>
                <p v-for="pair in comparison.pairs.filter(p => p.difference !== null)" :key="pair.first + '-' + pair.second"
                    class="text-xs text-slate-600 tabular-nums dark:text-slate-300">
                    {{ withUnit(pair.nominal, pair.unit) }}: verschil {{ withUnit(pair.difference, pair.unit) }}, max {{ withUnit(pair.max, pair.unit) }}
                </p>
                <p v-if="comparison.status === 'dormant'" class="text-xs text-amber-700 dark:text-amber-300">
                    Wacht: een van de twee zit in een groep.
                </p>
            </div>
        </div>

        <p data-tour="faults.trial.outcome" class="rounded-lg px-3 py-2 text-sm font-medium transition-colors duration-300"
            :class="blockedText ? 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-300' : 'bg-green-50 text-green-700 dark:bg-green-900/30 dark:text-green-300'">
            {{ blockedText ?? 'Met deze aflezingen kan elke uitkomst.' }}
        </p>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { STATUS_LOOK, nlNumber, withUnit } from './faultEditor'

/**
 * Trying the canvas out: readings typed in as a technician would, judged by the
 * server on the canvas as it stands, and what that would mean for the outcome.
 */
const props = defineProps({
    checks: { type: Array, required: true },
    results: { type: Object, default: null },
    error: { type: String, default: null },
    blockedOutcomes: { type: Array, required: true },
})

const readings = defineModel('readings', { type: Object, required: true })

function setReading(id, value) {
    readings.value = { ...readings.value, [id]: value }
}

const resultOf = check => props.results?.checks?.[check.service_check_id] ?? null

function lookOf(check) {
    return STATUS_LOOK[resultOf(check)?.status ?? 'none']
}

function range(check) {
    const result = resultOf(check)
    if (!result || result.min === null) return 'Geen maximale afwijking'

    return `${nlNumber(result.min)} tot ${withUnit(result.max, check.unit)}`
}

const comparisons = computed(() => props.results?.comparisons ?? [])

const blockedText = computed(() => {
    const count = props.results?.fault_count ?? 0
    if (!count || !props.blockedOutcomes.length) return null

    return `${count} ${count === 1 ? 'meting valt' : 'metingen vallen'} buiten: ${props.blockedOutcomes.join(', ')} kan dan niet.`
})
</script>
