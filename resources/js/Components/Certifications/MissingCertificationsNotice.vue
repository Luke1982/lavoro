<template>
    <PageNotice v-if="names" tone="warning" :icon="restricts ? LockKeyhole : Award"
        :title="restricts ? 'Je kunt deze keuring niet invullen' : 'Je mist een certificering voor deze keuring'"
        :text="text" />
</template>
<script setup>
import { computed } from 'vue'
import { Award, LockKeyhole } from '@lucide/vue'
import PageNotice from '@/Components/UI/PageNotice.vue'

/**
 * Wat een keuring vraagt en jij niet hebt, of hebt gehad tot een dag die voorbij
 * is. Houdt het bedrijf mensen daaraan, dan blijft de keuring alleen te bekijken;
 * anders is dit een waarschuwing en vul je hem gewoon in.
 */
const props = defineProps({
    missing: { type: Array, default: () => [] },
    restricts: { type: Boolean, default: false },
})

const names = computed(() => {
    if (!props.missing.length) return ''
    if (props.missing.length === 1) return props.missing[0]

    return props.missing.slice(0, -1).join(', ') + ' en ' + props.missing.at(-1)
})

const text = computed(() => {
    const needed = 'Hiervoor is ' + names.value + ' nodig, en dat heb je niet of het is verlopen.'

    return props.restricts
        ? needed + ' Je kunt de keuring wel bekijken.'
        : needed + ' Je kunt hem toch invullen; het bedrijf houdt dat niet tegen.'
})
</script>
