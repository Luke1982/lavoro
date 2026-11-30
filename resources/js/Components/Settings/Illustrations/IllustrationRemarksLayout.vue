<template>
    <Transition name="fade" mode="out-in">
        <div v-if="tabbed" key="tabbed" class="w-[15rem] space-y-2">
            <div v-for="block in BLOCKS" :key="block.title"
                class="rounded-lg bg-white p-2 ring-1 ring-gray-200 dark:bg-slate-900 dark:ring-slate-700">
                <p class="flex items-center gap-1 text-[9px] font-semibold text-gray-900 dark:text-slate-100">
                    <component :is="block.icon" class="size-3 text-lavoro-blue" /> {{ block.title }}
                </p>
                <div class="relative mt-1.5 grid grid-cols-2 rounded-md bg-gray-100 p-0.5 text-center text-[7px] font-semibold dark:bg-slate-800">
                    <span class="absolute inset-y-0.5 left-0.5 w-[calc(50%-2px)] rounded bg-white shadow-sm transition-transform duration-500 dark:bg-slate-700"
                        :class="{ 'translate-x-full': external }" />
                    <span class="relative flex items-center justify-center gap-0.5 py-0.5"
                        :class="external ? 'text-gray-400' : 'text-gray-900 dark:text-slate-100'">
                        <Lock class="size-2" /> Intern
                    </span>
                    <span class="relative flex items-center justify-center gap-0.5 py-0.5"
                        :class="external ? 'text-gray-900 dark:text-slate-100' : 'text-gray-400'">
                        <Users class="size-2" /> Extern (klant)
                    </span>
                </div>
                <Transition name="fade" mode="out-in">
                    <div :key="external" class="mt-1.5 flex h-4 items-center gap-1">
                        <template v-if="block.photos">
                            <span v-for="n in (external ? 4 : 2)" :key="n" class="size-4 rounded-sm"
                                :class="external ? 'bg-sky-200 dark:bg-sky-800' : 'bg-amber-200 dark:bg-amber-800'" />
                        </template>
                        <template v-else>
                            <span class="h-1.5 rounded-full" :class="external ? 'w-24 bg-sky-200 dark:bg-sky-800' : 'w-16 bg-amber-200 dark:bg-amber-800'" />
                            <span class="h-1.5 w-10 rounded-full bg-gray-200 dark:bg-slate-700" />
                        </template>
                    </div>
                </Transition>
            </div>
        </div>

        <div v-else key="separate" class="grid w-[15rem] grid-cols-2 gap-1.5">
            <div v-for="(box, index) in SEPARATE" :key="box.title"
                class="rounded-lg bg-white p-1.5 ring-1 transition-shadow duration-300 dark:bg-slate-900"
                :class="index === step ? 'ring-lavoro-blue shadow-md' : 'ring-gray-200 dark:ring-slate-700'">
                <p class="flex items-center gap-1 text-[8px] font-semibold text-gray-900 dark:text-slate-100">
                    <component :is="box.icon" class="size-2.5" :class="box.internal ? 'text-amber-600' : 'text-lavoro-blue'" />
                    {{ box.title }}
                </p>
                <div class="mt-1 flex h-4 items-center gap-0.5">
                    <template v-if="box.photos">
                        <span v-for="n in 3" :key="n" class="size-3.5 rounded-sm"
                            :class="box.internal ? 'bg-amber-200 dark:bg-amber-800' : 'bg-sky-200 dark:bg-sky-800'" />
                    </template>
                    <span v-else class="h-1.5 w-full rounded-full"
                        :class="box.internal ? 'bg-amber-200 dark:bg-amber-800' : 'bg-sky-200 dark:bg-sky-800'" />
                </div>
            </div>
        </div>
    </Transition>
</template>

<script setup>
import { computed } from 'vue'
import { Camera, Lock, MessageSquare, Users } from '@lucide/vue'
import { useIllustrationLoop } from '@/Composables/useIllustrationLoop'

/**
 * De zijbalk van een werkbon: met tabbladen schakelt elk blok tussen intern en
 * extern; zonder staan er vier blokken, en licht er steeds een op.
 */
defineProps({
    tabbed: { type: Boolean, default: false },
})

const BLOCKS = [
    { title: 'Opmerkingen', icon: MessageSquare, photos: false },
    { title: "Foto's", icon: Camera, photos: true },
]

const SEPARATE = [
    { title: 'Opmerkingen', icon: MessageSquare, internal: false, photos: false },
    { title: 'Interne opm.', icon: Lock, internal: true, photos: false },
    { title: "Foto's", icon: Camera, internal: false, photos: true },
    { title: "Interne foto's", icon: Lock, internal: true, photos: true },
]

const step = useIllustrationLoop(4, 1400, 0)
const external = computed(() => step.value % 2 === 1)
</script>

<style scoped>
.fade-enter-active,
.fade-leave-active {
    transition: opacity 0.25s ease;
}

.fade-enter-from,
.fade-leave-to {
    opacity: 0;
}
</style>
