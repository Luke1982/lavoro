<template>
    <div class="space-y-1.5">
        <div aria-hidden="true" class="relative h-[22px]">
            <div class="absolute inset-x-0 top-[7px] h-2 overflow-hidden rounded-full bg-red-100 dark:bg-red-900/40">
                <div class="absolute inset-y-0 left-[16.667%] w-[66.667%] bg-green-200 dark:bg-green-800/60" />
                <div class="absolute inset-y-0 left-1/2 -ml-px w-0.5 bg-green-600" />
            </div>
            <div class="absolute top-[3px] -ml-2 size-4 rounded-full border-2 border-white shadow-[0_1px_3px_rgba(15,23,42,0.35)] transition-[left,background-color,opacity] duration-500 ease-[cubic-bezier(0.2,0.8,0.2,1)] motion-reduce:transition-none dark:border-slate-900"
                :class="markerClass" :style="{ left: marker + '%', opacity: reading === null ? 0 : 1 }" />
        </div>
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs">
            <span class="text-slate-500 tabular-nums dark:text-slate-400">
                {{ nlNumber(fault.min) }} tot {{ withUnit(fault.max, fault.unit) }}
                <span v-if="fault.group" class="font-medium text-violet-700 dark:text-violet-300">· {{ fault.group.name }}</span>
            </span>
            <span class="rounded-full px-2 py-0.5 font-semibold ring-1 ring-inset transition-colors duration-300" :class="look.classes">
                {{ statusText }}
            </span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { STATUS_LOOK, nlNumber, parseNumber, withUnit } from './faultEditor'

/**
 * Where a reading lies against its maximum fault: the allowed band in the
 * middle third of the bar, the nominal value in the middle, a marker for the
 * reading. Marker and verdict follow what is typed at once, on the fault the
 * server worked out; the server judges the saved reading again on its own.
 */
const props = defineProps({
    /** One keurpunt of FaultEvaluator's result: nominal, tolerance, min, max, unit, group, status. */
    fault: { type: Object, required: true },
    /** The reading as typed. */
    value: { type: [String, Number], default: null },
})

const reading = computed(() => parseNumber(props.value))

const status = computed(() => {
    if (reading.value === null) return 'open'

    return Math.abs(reading.value - props.fault.nominal) <= props.fault.tolerance + 1e-9 ? 'ok' : 'fail'
})

const marker = computed(() => {
    if (reading.value === null || !props.fault.tolerance) return 50
    const position = 50 + ((reading.value - props.fault.nominal) / (props.fault.tolerance * 3)) * 100

    return Math.min(100, Math.max(0, position))
})

const markerClass = computed(() => (status.value === 'fail' ? 'bg-red-600' : 'bg-green-600'))
const look = computed(() => STATUS_LOOK[status.value])

const statusText = computed(() => {
    if (status.value === 'open') return 'Nog niet gemeten'
    const deviation = reading.value - props.fault.nominal
    const sign = deviation > 0 ? '+' : deviation < 0 ? '−' : '±'
    const amount = `${sign}${withUnit(Math.abs(deviation), props.fault.unit)}`

    return status.value === 'fail' ? `Buiten (${amount})` : `Binnen (${amount})`
})
</script>
