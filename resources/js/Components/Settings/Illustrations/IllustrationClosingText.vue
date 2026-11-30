<template>
    <div class="relative h-[9.5rem] w-[8.5rem] rounded-sm bg-white px-2.5 py-2 shadow-md ring-1 ring-gray-200 dark:bg-slate-100 dark:ring-slate-600">
        <div class="flex items-center justify-between">
            <span class="h-2.5 w-7 rounded-sm bg-lavoro-blue/70" />
            <span class="text-[6px] font-bold text-gray-700">Werkbon</span>
        </div>
        <div class="mt-2 space-y-1">
            <span class="block h-1 w-16 rounded-full bg-gray-300" />
            <span class="block h-1 w-12 rounded-full bg-gray-200" />
        </div>
        <div class="mt-2 space-y-0.5">
            <div v-for="n in 3" :key="n" class="flex gap-1">
                <span class="h-1 flex-1 rounded-full bg-gray-200" />
                <span class="h-1 w-3 rounded-full bg-gray-200" />
            </div>
        </div>
        <div class="mt-2 rounded-sm border-l-2 border-lavoro-blue bg-lavoro-blue/10 px-1 py-0.5 transition-shadow duration-500"
            :class="{ 'shadow-[0_0_0_3px_rgb(37_99_255/0.25)]': step === 1 }">
            <div v-if="hasText" class="mini rich-text overflow-hidden text-[5.5px] leading-[7px] text-gray-800 transition-[max-height] duration-1000 ease-out"
                :style="{ maxHeight: step === 0 ? '7px' : '42px' }" v-html="html" />
            <div v-else class="space-y-0.5 py-0.5">
                <span v-for="(width, n) in ['100%', '80%', '55%']" :key="n" class="block h-1 rounded-full bg-lavoro-blue/30"
                    :style="{ width: step === 0 ? '0%' : width }" />
            </div>
        </div>
        <div class="absolute inset-x-2.5 bottom-2 border-t border-gray-200 pt-0.5">
            <span class="block h-0.5 w-14 rounded-full bg-gray-200" />
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * De werkbon-PDF met onderaan, vlak boven de voettekst, de afsluitende tekst
 * zoals hij in de editor staat, met zijn opmaak; zonder tekst blijft daar een
 * lege plek. De tekst komt uit de editor van deze pagina en uit de opgeslagen,
 * opgeschoonde waarde.
 */
const props = defineProps({
    html: { type: String, default: '' },
})

const hasText = computed(() => props.html.replace(/<[^>]*>/g, '').trim() !== '')

const step = useIllustrationLoop(3, 1600, 2)
</script>

<style scoped>
span {
    transition: width 0.8s ease-out;
}

.mini :deep(p),
.mini :deep(li) {
    margin-block: 0 1px;
}

.mini :deep(ul),
.mini :deep(ol) {
    margin-block: 0 1px;
    padding-left: 9px;
}

.mini :deep(ul) {
    list-style: disc outside;
}

.mini :deep(ol) {
    list-style: decimal outside;
}

.mini :deep(li::marker) {
    font-size: 5.5px;
}

.mini :deep(h2),
.mini :deep(h3),
.mini :deep(h4) {
    margin-block: 0 1px;
    font-size: 6.5px;
    font-weight: 700;
}

.mini :deep(a) {
    color: var(--color-lavoro-blue);
    text-decoration: underline;
}
</style>
