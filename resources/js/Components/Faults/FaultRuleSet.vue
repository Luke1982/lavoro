<template>
    <div class="space-y-3">
        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ title }}</p>
        <TransitionGroup tag="div" class="space-y-2" move-class="transition duration-200 motion-reduce:transition-none"
            enter-active-class="transition duration-200 ease-out motion-reduce:transition-none" enter-from-class="opacity-0 -translate-y-1"
            leave-active-class="absolute inset-x-0 transition duration-150 ease-in motion-reduce:transition-none" leave-to-class="opacity-0">
            <div v-for="(rule, index) in set.rules" :key="rule.uid" class="relative flex items-center gap-2">
                <div role="group" aria-label="Soort afwijking" data-tour="faults.rules.kind" class="flex shrink-0 gap-0.5 rounded-lg bg-slate-100 p-0.5 dark:bg-slate-700">
                    <button v-for="kind in kinds" :key="kind.value" type="button" :disabled="readonly"
                        :aria-pressed="rule.kind === kind.value"
                        class="rounded-md px-2 py-1 text-xs font-semibold transition-colors duration-200 disabled:cursor-not-allowed"
                        :class="rule.kind === kind.value ? 'bg-white text-lavoro-blue shadow-sm dark:bg-slate-800 dark:text-sky-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'"
                        @click="update(index, { kind: kind.value })">
                        {{ kind.label }}
                    </button>
                </div>
                <div class="relative min-w-0 flex-1">
                    <input type="text" inputmode="decimal" :value="rule.value" :readonly="readonly"
                        :aria-label="rule.kind === 'relative' ? 'Procent van de nominale waarde' : 'Absolute afwijking'"
                        class="block w-full rounded-md border-0 py-1.5 pl-2.5 pr-10 text-sm text-slate-900 tabular-nums ring-1 ring-inset ring-slate-300 transition-shadow focus:ring-2 focus:ring-inset focus:ring-lavoro-blue dark:bg-slate-900 dark:text-white dark:ring-slate-600"
                        @input="update(index, { value: $event.target.value })">
                    <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-xs text-slate-400" aria-hidden="true">
                        {{ rule.kind === 'relative' ? '%' : (unit || '') }}
                    </span>
                </div>
                <button v-if="!readonly" type="button" aria-label="Regel verwijderen"
                    class="rounded-md p-1 text-slate-400 transition-colors hover:bg-slate-100 hover:text-red-600 dark:hover:bg-slate-700"
                    @click="remove(index)">
                    <XMarkIcon class="size-4" />
                </button>
            </div>
        </TransitionGroup>
        <p v-if="!set.rules.length" class="text-sm text-slate-500 dark:text-slate-400">Nog geen regels.</p>
        <div v-if="!readonly" data-tour="faults.rules.add" class="flex gap-2">
            <button v-for="kind in kinds" :key="kind.value" type="button"
                class="rounded-md px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300 transition-colors hover:bg-slate-50 dark:text-slate-200 dark:ring-slate-600 dark:hover:bg-slate-700"
                @click="add(kind.value)">
                + {{ kind.label }}
            </button>
        </div>
        <div class="grid transition-[grid-template-rows] duration-300 ease-out motion-reduce:transition-none"
            :class="set.rules.length > 1 ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]'">
            <div class="overflow-hidden" data-tour="faults.rules.combine">
                <p class="mb-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">Als beide gelden</p>
                <SegmentedToggle :model-value="set.combine" :options="combines" :disabled="readonly"
                    @update:model-value="combine => emit('update:set', { ...set, combine })" />
            </div>
        </div>
        <p v-if="explanation" data-tour="faults.rules.explanation" class="rounded-lg bg-lavoro-lightblue px-3 py-2 text-xs leading-relaxed text-slate-700 dark:bg-slate-700/60 dark:text-slate-200">
            {{ explanation }}
        </p>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { XMarkIcon } from '@heroicons/vue/20/solid'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import { allowance, newKey, nlNumber, withUnit } from './faultEditor'

/**
 * The rules of one fault: a percentage of the nominal value and/or a fixed
 * amount, and which counts when there are more. Under them what that comes to
 * at a nominal value, so nobody has to work out a percentage by heart.
 */
const props = defineProps({
    set: { type: Object, required: true },
    title: { type: String, default: 'Maximale afwijking' },
    unit: { type: String, default: null },
    /** The nominal value the explanation is worked out on; none, no explanation. */
    nominal: { type: Number, default: null },
    /** What the explanation tells: where a reading may lie ('reading'), or how far two faults may differ ('difference'). */
    explainAs: { type: String, default: 'reading' },
    readonly: { type: Boolean, default: false },
})

const emit = defineEmits(['update:set'])

const kinds = [
    { value: 'relative', label: 'Procent' },
    { value: 'absolute', label: 'Absoluut' },
]

const combines = [
    { value: 'strictest', label: 'Strengste wint' },
    { value: 'widest', label: 'Ruimste wint' },
]

function update(index, change) {
    const rules = props.set.rules.map((rule, i) => (i === index ? { ...rule, ...change } : rule))
    emit('update:set', { ...props.set, rules })
}

function add(kind) {
    emit('update:set', { ...props.set, rules: [...props.set.rules, { uid: newKey('r'), kind, value: '' }] })
}

function remove(index) {
    emit('update:set', { ...props.set, rules: props.set.rules.filter((rule, i) => i !== index) })
}

const explanation = computed(() => {
    const max = allowance(props.set, props.nominal)
    if (max === null) return null
    const at = withUnit(props.nominal, props.unit)

    if (props.explainAs === 'difference') {
        return `Bij ${at} mogen de twee afwijkingen hooguit ${withUnit(max, props.unit)} van elkaar verschillen.`
    }

    return `Bij ${at} mag de aflezing ${nlNumber(props.nominal - max)} tot ${withUnit(props.nominal + max, props.unit)} zijn (± ${nlNumber(max)}).`
})
</script>
