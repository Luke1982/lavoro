<template>
    <div class="relative w-44 rounded-xl border-[1.5px] bg-white px-3 py-2.5 text-left shadow-sm transition-[border-color,box-shadow,background-color] duration-300 motion-reduce:transition-none dark:bg-slate-800"
        :class="frameClass">
        <p class="truncate text-[11px] font-medium text-slate-500 dark:text-slate-400" :title="data.name">{{ data.name }}</p>
        <p class="text-lg font-bold leading-tight text-slate-900 tabular-nums dark:text-white">
            {{ data.nominal === null ? 'Geen nominaal' : withUnit(data.nominal, data.unit) }}
        </p>
        <Transition mode="out-in" enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
            enter-from-class="opacity-0 translate-y-1" leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
            leave-to-class="opacity-0 -translate-y-1">
            <div v-if="editor.panel.value === 'trial'" key="trial" class="mt-1 flex items-center justify-between gap-2">
                <span class="truncate text-xs text-slate-600 tabular-nums dark:text-slate-300">
                    {{ result?.reading == null ? 'Geen aflezing' : withUnit(result.reading, data.unit) }}
                </span>
                <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset transition-colors duration-300"
                    :class="look.classes">{{ look.text }}</span>
            </div>
            <div v-else key="rules" class="mt-1 flex items-baseline gap-1.5">
                <span class="text-[13px] font-semibold tabular-nums transition-colors duration-300"
                    :class="tolerance === null ? 'text-slate-400' : 'text-lavoro-blue dark:text-sky-300'">
                    {{ tolerance === null ? 'Geen afwijking' : '± ' + withUnit(tolerance, data.unit) }}
                </span>
                <span class="truncate text-[11px] text-slate-500 dark:text-slate-400">{{ source }}</span>
            </div>
        </Transition>
        <Handle type="source" id="port" :position="Position.Right" :connectable="!grouped && editor.canUpdate"
            class="!size-4 !border-2 !border-white !bg-lavoro-blue !shadow-[0_0_0_1px_#2563ff] transition-opacity duration-300"
            :class="grouped ? '!pointer-events-none opacity-0' : 'opacity-100'"
            :title="grouped ? null : 'Sleep naar een ander los keurpunt om ze te vergelijken'" />
    </div>
</template>

<script setup>
import { computed, inject } from 'vue'
import { Handle, Position } from '@vue-flow/core'
import { FAULT_EDITOR_KEY, STATUS_LOOK, allowance, withUnit } from './faultEditor'

/**
 * One numeric keurpunt on the fault canvas: its nominal value and the fault it
 * has there, its own or its group's; during a trial its reading and verdict.
 * Only a loose keurpunt can be compared, so only a loose one shows its port.
 */
const props = defineProps({
    id: { type: String, required: true },
    data: { type: Object, required: true },
    selected: { type: Boolean, default: false },
})

const editor = inject(FAULT_EDITOR_KEY)

const grouped = computed(() => Boolean(props.data.group))
const group = computed(() => (grouped.value ? editor.groupData(props.data.group) : null))
const set = computed(() => (group.value ?? props.data))
const tolerance = computed(() => allowance(set.value, props.data.nominal))

const source = computed(() => {
    if (group.value) return group.value.name
    if (tolerance.value !== null) return 'eigen'

    return ''
})

const result = computed(() => editor.results.value?.checks?.[props.data.service_check_id] ?? null)
const look = computed(() => STATUS_LOOK[result.value?.status ?? 'none'])

const frameClass = computed(() => {
    if (props.selected) return 'border-lavoro-blue shadow-[0_0_0_3px_rgba(37,99,255,0.18)]'
    if (editor.panel.value === 'trial' && result.value?.status === 'fail') return 'border-red-400 bg-red-50/60 dark:bg-red-900/20'
    if (editor.panel.value === 'trial' && result.value?.status === 'ok') return 'border-green-400'

    return 'border-slate-200 dark:border-slate-600'
})
</script>
