<template>
    <component :is="section ? DropdownMenuSection : DropdownMenu" v-bind="section ? { title: 'Type' } : button">
        <template v-if="!section" #button>
            {{ selected?.title ?? 'Type' }}
            <ChevronDownIcon class="size-4" />
        </template>
        <DropdownMenuItem v-for="option in options" :key="option.value" @click="choose(option)">
            <span class="flex-1" :class="{ 'font-semibold': option === selected }">{{ option.title }}</span>
            <Check v-if="option === selected" class="size-4 text-lavoro-blue dark:text-blue-400" />
        </DropdownMenuItem>
    </component>
</template>

<script setup>
import { computed } from 'vue'
import { ChevronDownIcon } from '@heroicons/vue/20/solid'
import { Check } from '@lucide/vue'
import DropdownMenu from '@/Components/UI/DropdownMenu.vue'
import DropdownMenuItem from '@/Components/UI/DropdownMenuItem.vue'
import DropdownMenuSection from '@/Components/UI/DropdownMenuSection.vue'
import { usePillButton } from '@/Composables/useButtonGroup.js'

/**
 * The type of a werkbon: a pill button with the choices, which fits in a
 * ButtonGroup, or with `section` the same choices as a group in another menu.
 * Picking the chosen type again clears it.
 */
const props = defineProps({
    options: { type: Array, required: true },
    section: { type: Boolean, default: false },
})

const model = defineModel()

const button = {
    placement: 'bottom-end',
    widthClass: 'w-48',
    title: 'Type werkbon',
    class: 'flex',
    buttonClass: `${usePillButton()} text-gray-700 hover:bg-gray-50 dark:text-slate-200 dark:hover:bg-slate-700`,
}

const selected = computed(() => props.options.find(option => option.value === model.value))

function choose(option) {
    model.value = option === selected.value ? null : option.value
}
</script>
