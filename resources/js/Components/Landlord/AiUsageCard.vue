<template>
    <PanelSection>
        <template #title>
            <span class="flex flex-wrap items-center justify-between gap-3">
                <span v-if="ai.months.length > 1" class="flex items-center gap-2">
                    <span>AI-verbruik</span>
                    <select v-model="selected" class="panel-field-narrow text-sm font-normal">
                        <option v-for="month in ai.months" :key="month.month" :value="month.month">
                            {{ month === ai.months[0] ? 'deze maand' : monthName(month.month) }}
                        </option>
                    </select>
                </span>
                <span v-else>AI-verbruik deze maand</span>
                <span class="text-sm font-normal text-slate-500 dark:text-slate-400">
                    {{ euro(shown.spent_cents) }} van {{ euro(ai.allowance_cents) }}
                </span>
            </span>
        </template>

        <div class="h-3 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
            <div class="h-full rounded-full transition-all" :class="barColor" :style="{ width: barWidth }" />
        </div>

        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">
            {{ percentage }}% van de limiet
            <template v-if="overCents > 0">
                &middot; <span class="font-semibold text-red-700 dark:text-red-300">{{ euro(overCents) }} erboven</span>, {{ isThisMonth ? 'gaat' : 'ging' }} van het bijgekochte tegoed af
            </template>
            <template v-if="ai.is_default"> &middot; standaardlimiet uit de catalogus</template>
            <template v-if="!isThisMonth"> &middot; gemeten tegen de limiet van nu</template>
        </p>
    </PanelSection>
</template>

<script setup>
import { computed, ref } from 'vue'
import PanelSection from '@/Components/Landlord/PanelSection.vue'
import { euro } from './money.js'

const props = defineProps({
    ai: { type: Object, required: true },
})

const monthFormatter = new Intl.DateTimeFormat('nl-NL', { month: 'long', year: 'numeric' })

const monthName = (key) => monthFormatter.format(new Date(key + '-01T00:00'))

const selected = ref(props.ai.months[0].month)

const shown = computed(() => props.ai.months.find((month) => month.month === selected.value) ?? props.ai.months[0])

const isThisMonth = computed(() => shown.value === props.ai.months[0])

const percentage = computed(() => (props.ai.allowance_cents > 0
    ? Math.round((shown.value.spent_cents / props.ai.allowance_cents) * 100)
    : (shown.value.spent_cents > 0 ? 100 : 0)))

const barWidth = computed(() => Math.min(100, percentage.value) + '%')

const overCents = computed(() => Math.max(0, shown.value.spent_cents - props.ai.allowance_cents))

const barColor = computed(() => {
    if (percentage.value >= 100) {
        return 'bg-red-500'
    }

    return percentage.value >= 75 ? 'bg-amber-500' : 'bg-emerald-500'
})
</script>
