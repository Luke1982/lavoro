<template>
    <DashCard fill class="overflow-hidden">
        <WidgetHeader title="Werkbonnen overzicht" subtitle="Alle openstaande werkbonnen" link-href="/serviceorders" />
        <div v-if="data.total > 0" ref="ringBox"
            class="flex min-h-0 flex-1 flex-col items-center justify-center gap-6 px-5 pb-5 sm:flex-row">
            <CircularCounter :segments="donutSegments" :total="data.total" label="Totaal" :size="ringSize"
                :stroke="ringStroke" selectable :highlight="hoveredSegment" @select="openStage" />
            <ul class="w-full min-w-0 max-w-72 flex-1 space-y-2.5 self-center overflow-y-auto">
                <li v-for="(segment, index) in data.segments" :key="segment.name">
                    <component :is="segment.stage_ids.length ? Link : 'div'"
                        :href="segment.stage_ids.length ? stageFilterUrl(segment) : undefined"
                        class="flex w-full items-center gap-2.5 rounded-md px-1.5 py-1 text-left text-sm transition-colors"
                        :class="segment.stage_ids.length ? 'hover:bg-gray-50 dark:hover:bg-slate-800' : ''"
                        @mouseenter="hoveredSegment = index" @mouseleave="hoveredSegment = null">
                    <span class="size-2.5 flex-none rounded-full" :style="{ backgroundColor: slotColor(segment.slot) }"
                        aria-hidden="true" />
                    <span class="line-clamp-2 min-w-0 flex-1 leading-tight text-gray-600 dark:text-slate-300">
                        {{ segment.name }}
                    </span>
                    <span class="flex-none font-semibold tabular-nums text-gray-900 dark:text-slate-100">
                        {{ segment.count }}
                    </span>
                    <span class="w-9 flex-none text-right tabular-nums text-gray-400 dark:text-slate-500">
                        {{ segment.share }}%
                    </span>
                    </component>
                </li>
            </ul>
        </div>
        <p v-else class="flex flex-1 items-center justify-center px-5 pb-8 text-sm text-gray-500 dark:text-slate-400">
            Geen openstaande werkbonnen
        </p>

        <!--
            Deze liggen over alle fases verspreid, dus in de verdeling
            zelf zie je ze nooit als groep — terwijl het juist de stapel
            is waar iemand iets mee moet.
        -->
        <Link v-if="data.needs_closing > 0" href="/serviceorders?onlyNeedsClosing=1"
            class="flex items-center justify-between gap-3 border-t border-gray-100 px-5 py-3 transition-colors hover:bg-gray-50 dark:border-slate-800 dark:hover:bg-slate-800">
        <span class="flex min-w-0 items-center gap-2">
            <CircleAlertIcon class="size-4 flex-none text-amber-500" aria-hidden="true" />
            <span class="min-w-0">
                <span class="block text-sm font-medium text-gray-900 dark:text-slate-100">Te sluiten</span>
                <span class="block truncate text-xs text-gray-400 dark:text-slate-500">
                    Alle afspraken geweest, fase nog niet gesloten
                </span>
            </span>
        </span>
        <span class="flex flex-none items-center gap-1.5">
            <span class="text-sm font-semibold tabular-nums text-gray-900 dark:text-slate-100">
                {{ data.needs_closing }}
            </span>
            <ArrowRightIcon class="size-4 text-gray-400 dark:text-slate-500" aria-hidden="true" />
        </span>
        </Link>
    </DashCard>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useElementSize } from '@vueuse/core';
import { Link, router } from '@inertiajs/vue3';
import { ArrowRightIcon, CircleAlertIcon } from '@lucide/vue';
import CircularCounter from '@/Components/UI/CircularCounter.vue';
import DashCard from '@/Components/Dashboard/DashCard.vue';
import WidgetHeader from '@/Components/Dashboard/WidgetHeader.vue';

const props = defineProps({
    data: { type: Object, required: true },
});

/**
 * De ring meet zich naar de tegel in plaats van naar een vast getal: de tegel
 * kan groot en klein gesleept worden, en een ring van 156 pixels daarin ziet er
 * in een hoge tegel uit als een speldenknop. De ondergrens houdt hem leesbaar,
 * de bovengrens voorkomt dat hij de legenda wegdrukt.
 */
const ringBox = ref(null);
const { width: ringBoxWidth, height: ringBoxHeight } = useElementSize(ringBox);

const ringSize = computed(() => {
    const width = ringBoxWidth.value;
    const height = ringBoxHeight.value;

    if (!width) return 176;

    /*
     * De hoogte telt alleen mee zolang de tegel hem oplegt, en dat is zo bij een
     * brede rij: ring naast legenda. Staat de legenda eronder, dan bepaalt de
     * ring de hoogte van het vak zelf, en meerekenen zou een lus zijn — groter
     * meten, groter tekenen, opnieuw meten.
     */
    const byWidth = width * 0.46;
    const room = width > height ? Math.min(byWidth, height - 16) : byWidth;

    return Math.round(Math.min(260, Math.max(120, room)));
});

const ringStroke = computed(() => Math.round(ringSize.value * 0.14));

const slotColor = (slot) => `var(--dash-series-${slot})`;

const hoveredSegment = ref(null);

const donutSegments = computed(() => (props.data.segments ?? [])
    .map((segment) => ({
        value: segment.count,
        color: slotColor(segment.slot),
        title: `${segment.name}: ${segment.count} werkbonnen (${segment.share}%)`,
    })));

/**
 * De werkbonnenlijst leest zijn fasefilter uit `onlyStage` in de adresbalk, dus
 * een schijf hoeft alleen zijn fases mee te geven om daar gefilterd aan te komen.
 */
const stageFilterUrl = (segment) => `/serviceorders?onlyStage=${segment.stage_ids.join(',')}`;

const openStage = (index) => {
    const segment = props.data.segments?.[index];

    if (segment?.stage_ids.length) {
        router.visit(stageFilterUrl(segment));
    }
};
</script>
