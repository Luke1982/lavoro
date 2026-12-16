<template>
    <div class="relative h-full" :data-tour="view.tour">
        <component :is="view.component" v-if="view.attrs" v-bind="view.attrs"
            :class="editing ? 'pointer-events-none select-none' : ''" />
        <DashCard v-else fill class="items-center justify-center gap-2 text-sm text-gray-400 dark:text-slate-500">
            <LoaderCircleIcon class="size-5 animate-spin" aria-hidden="true" />
            {{ view.title }}
        </DashCard>

        <!--
            Tijdens het indelen ligt er een vlak over de tegel: de hele tegel is
            dan een handvat, en een kaart of link eronder pakt de muis niet af.
        -->
        <div v-if="editing" data-tour="dashboard.tile"
            class="absolute inset-0 cursor-grab select-none rounded-xl ring-2 ring-lavoro-blue/50 active:cursor-grabbing dark:ring-blue-500/50">
            <div class="flex items-center justify-between gap-2 rounded-t-xl bg-white/95 px-3 py-1.5 shadow-sm dark:bg-slate-800/95">
                <span class="flex min-w-0 items-center gap-1.5 text-xs font-medium text-gray-700 dark:text-slate-200">
                    <GripVerticalIcon class="size-4 flex-none text-gray-400" aria-hidden="true" />
                    <span class="truncate">{{ view.title }}</span>
                </span>
                <button type="button" :title="`${view.title} van het dashboard halen`" data-tour="dashboard.tile.hide"
                    class="flex size-7 flex-none items-center justify-center rounded-md text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:text-slate-400 dark:hover:bg-slate-700 dark:hover:text-slate-100"
                    @click="emit('hide')">
                    <EyeOffIcon class="size-4" aria-hidden="true" />
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { EyeOffIcon, GripVerticalIcon, LoaderCircleIcon } from '@lucide/vue';
import DashCard from '@/Components/Dashboard/DashCard.vue';

defineProps({
    /** { title, tour, component, attrs }; `attrs` is null while the tile's data is still on its way. */
    view: { type: Object, required: true },
    editing: { type: Boolean, default: false },
});

const emit = defineEmits(['hide']);
</script>
