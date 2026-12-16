<template>
    <Listbox as="div" :model-value="model" :multiple="multiple" by="id" @update:model-value="onSelect"
        :class="{ 'border-1 rounded-lavoro-sm border-gray-200/70 dark:border-slate-700/70': needsBox }">
        <div class="relative">
            <ListboxButton
                class="w-full flex items-center gap-3 rounded-lg bg-white dark:bg-lavoro-dark dark:ring-white/10 px-3 py-2.5 text-left focus:outline-none">
                <template v-if="shown">
                    <img v-if="shown.thumbnail_url" :src="shown.thumbnail_url" :alt="shown.name"
                        class="size-12 rounded-md object-contain bg-gray-50 dark:bg-slate-800/50 shrink-0" />
                    <div v-else class="size-12 rounded-md bg-gray-100 dark:bg-slate-700 shrink-0" />
                </template>
                <div v-else class="size-12 rounded-md bg-gray-100 dark:bg-slate-700 shrink-0" />

                <div class="relative flex-1 min-w-0 overflow-hidden">
                    <Transition :name="transitionName">
                        <div v-if="shown" :key="shown.id" class="min-w-0">
                            <p class="flex items-center gap-2 text-sm font-semibold text-lavoro-dark dark:text-white">
                                <span class="truncate">{{ shown.name }}</span>
                                <span v-if="others"
                                    class="shrink-0 rounded-full bg-lavoro-blue/10 px-1.5 py-0.5 text-[11px] font-semibold text-lavoro-blue dark:text-blue-400">
                                    +{{ others }}
                                </span>
                            </p>
                            <p class="text-xs text-gray-400 dark:text-slate-400 truncate">
                                {{ [shown.category, shown.article_number].filter(Boolean).join(' • ') }}
                            </p>
                            <span v-if="shown.location"
                                class="inline-flex items-center gap-1 mt-1 max-w-full rounded-full px-2 py-0.5 text-[11px] font-medium text-lavoro-blue dark:text-blue-400 ring-1 ring-inset ring-lavoro-blue/60">
                                <Target class="size-3 shrink-0" />
                                <span class="truncate">{{ [shown.location.title, shown.location.city].filter(Boolean).join(' · ') }}</span>
                            </span>
                        </div>
                        <div v-else key="empty" class="min-w-0">
                            <p class="text-sm text-gray-400 dark:text-slate-500">{{ placeholder }}</p>
                        </div>
                    </Transition>
                </div>

                <ChevronDownIcon class="size-5 text-gray-400 dark:text-slate-400 shrink-0" aria-hidden="true" />
            </ListboxButton>

            <transition leave-active-class="transition ease-in duration-100" leave-from-class="opacity-100"
                leave-to-class="opacity-0">
                <ListboxOptions
                    class="absolute z-10 mt-1 w-full overflow-auto rounded-md bg-white dark:bg-gray-800 shadow-lg outline-1 outline-black/5 dark:outline-white/10 max-h-72 focus:outline-none">
                    <div class="sticky top-0 z-10 bg-white dark:bg-gray-800 p-2 border-b border-gray-100 dark:border-slate-700">
                        <input v-model="search" type="text"
                            placeholder="Zoek op merk, model, serienummer, locatie of onderdeel" @keydown.stop @click.stop
                            class="w-full rounded-md border border-gray-200 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-sm text-lavoro-dark dark:text-white focus:outline-none focus:ring-2 focus:ring-lavoro-blue" />
                    </div>
                    <p v-if="!filteredAssets.length" class="px-3 py-4 text-sm text-gray-400 dark:text-slate-500">
                        Geen machines gevonden.
                    </p>
                    <ListboxOption v-for="asset in filteredAssets" :key="asset.id" :value="asset" as="template"
                        v-slot="{ active, selected: isSelected }">
                        <li :class="[
                            active ? 'bg-lavoro-blue' : '',
                            'flex items-center gap-3 px-3 py-2.5 cursor-default select-none',
                        ]">
                            <img v-if="asset.thumbnail_url" :src="asset.thumbnail_url" :alt="asset.name"
                                class="size-12 rounded-md object-contain bg-gray-50 dark:bg-slate-800/50 shrink-0" />
                            <div v-else class="size-12 rounded-md bg-gray-100 dark:bg-slate-700 shrink-0" />
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2">
                                    <p :class="[
                                        active ? 'text-white' : 'text-lavoro-dark dark:text-white',
                                        isSelected ? 'font-semibold' : 'font-normal',
                                        'text-sm truncate',
                                    ]">{{ asset.name }}</p>
                                    <span v-if="asset.is_bundle && !asset.serial_number"
                                        :class="['shrink-0 text-xs font-medium px-1.5 py-0.5 rounded-full', active ? 'bg-white/20 text-white' : 'bg-lavoro-blue/10 text-lavoro-blue']">
                                        Bundle
                                    </span>
                                </div>
                                <p :class="[
                                    active ? 'text-lavoro-lightblue' : 'text-gray-400 dark:text-slate-400',
                                    'text-xs truncate',
                                ]">
                                    {{ [asset.category, asset.article_number].filter(Boolean).join(' • ') }}
                                </p>
                                <p :class="[
                                    active ? 'text-lavoro-lightblue' : 'text-gray-400 dark:text-slate-400',
                                    'text-xs truncate',
                                ]">
                                    {{ [asset.serial_number, asset.next_service_date ? 'Keuring: ' +
                                        asset.next_service_date :
                                        null].filter(Boolean).join(' • ') }}
                                </p>
                                <ul v-if="asset.parts?.length" class="mt-1 space-y-0.5">
                                    <li v-for="part in asset.parts.slice(0, maxVisibleParts)" :key="part.id" :class="[
                                        active ? 'text-lavoro-lightblue' : 'text-gray-500 dark:text-slate-400',
                                        'flex items-center gap-1.5 text-[11px]',
                                    ]">
                                        <span :class="[
                                            active ? 'bg-white/60' : 'bg-gray-400 dark:bg-slate-500',
                                            'size-1 rounded-full shrink-0',
                                        ]" />
                                        <span class="truncate">
                                            {{ [part.name, part.serial_number].filter(Boolean).join(' • ') }}
                                        </span>
                                    </li>
                                    <li v-if="asset.parts.length > maxVisibleParts" :class="[
                                        active ? 'text-lavoro-lightblue' : 'text-gray-400 dark:text-slate-500',
                                        'pl-2.5 text-[11px]',
                                    ]">
                                        +{{ asset.parts.length - maxVisibleParts }} meer
                                    </li>
                                </ul>
                                <span v-if="asset.location" :class="[
                                    active ? 'text-white ring-white/60' : 'text-lavoro-blue dark:text-blue-400 ring-lavoro-blue/60',
                                    'inline-flex items-center gap-1 mt-1 max-w-full rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset',
                                ]">
                                    <Target class="size-3 shrink-0" />
                                    <span class="truncate">{{ [asset.location.title, asset.location.city].filter(Boolean).join(' · ') }}</span>
                                </span>
                            </div>
                            <CheckIcon v-if="isSelected"
                                :class="[active ? 'text-white' : 'text-lavoro-blue dark:text-lavoro-blue', 'size-5 shrink-0']"
                                aria-hidden="true" />
                        </li>
                    </ListboxOption>
                </ListboxOptions>
            </transition>
        </div>
    </Listbox>
</template>

<script setup>
import { computed, ref } from 'vue'
import { Listbox, ListboxButton, ListboxOption, ListboxOptions } from '@headlessui/vue'
import { CheckIcon, ChevronDownIcon } from '@heroicons/vue/20/solid'
import { Target } from '@lucide/vue'

const props = defineProps({
    assets: {
        type: Array,
        default: () => [],
    },
    placeholder: {
        type: String,
        default: 'Selecteer asset',
    },
    needsBox: {
        type: Boolean,
        default: false,
    },
    /** Pick several: the model is then an array, and the button shows the last one picked. */
    multiple: {
        type: Boolean,
        default: false,
    },
})

const emit = defineEmits(['select'])

const model = defineModel()

const maxVisibleParts = 4

const direction = ref('down')
const transitionName = computed(() => `asset-label-${direction.value}`)

const search = ref('')

const picked = computed(() => props.multiple ? model.value ?? [] : [model.value].filter(Boolean))

const shown = computed(() => picked.value.at(-1) ?? null)

const others = computed(() => Math.max(picked.value.length - 1, 0))

const positionOf = (asset) => props.assets.findIndex(a => a.id === asset?.id)

/**
 * The parts of a bundle count as its own text: someone who only knows the
 * serial number on a component still lands on the bundle it lives in.
 */
const filteredAssets = computed(() => {
    const term = search.value.trim().toLowerCase()
    if (!term) return props.assets
    return props.assets.filter((a) => {
        const haystack = [
            a.brand, a.model, a.serial_number, a.location?.title, a.location?.city,
            ...(a.parts ?? []).flatMap((part) => [part.name, part.serial_number]),
        ].filter(Boolean).join(' ').toLowerCase()
        return haystack.includes(term)
    })
})

/**
 * Clicking the picked machine again lets go of it; in multiple mode Headless UI
 * does that itself and appends a new pick, so the last one is the one shown.
 */
function onSelect(value) {
    const next = props.multiple || value?.id !== model.value?.id ? value : null
    const nextShown = props.multiple ? next.at(-1) ?? null : next

    direction.value = !nextShown || positionOf(nextShown) > positionOf(shown.value) ? 'down' : 'up'
    model.value = next
    emit('select', next)

    if (!props.multiple) search.value = ''
}
</script>

<style scoped>
.asset-label-down-enter-active,
.asset-label-down-leave-active,
.asset-label-up-enter-active,
.asset-label-up-leave-active {
    transition: opacity 0.15s ease, transform 0.35s ease;
}

.asset-label-down-leave-active,
.asset-label-up-leave-active {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
}

.asset-label-down-enter-from {
    opacity: 0;
    transform: translateY(10px);
}

.asset-label-down-leave-to {
    opacity: 0;
    transform: translateY(-10px);
}

.asset-label-up-enter-from {
    opacity: 0;
    transform: translateY(-10px);
}

.asset-label-up-leave-to {
    opacity: 0;
    transform: translateY(10px);
}
</style>
