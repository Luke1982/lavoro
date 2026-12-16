<template>
    <component :is="section ? DropdownMenuSection : DropdownMenu" v-if="macros.length" data-tour="werkbon.macro"
        v-bind="section ? { title: 'Macro uitvoeren' } : button">
        <template v-if="!section" #button>
            <WorkflowIcon class="size-5" />
            Macro
        </template>
        <DropdownMenuItem v-for="macro in macros" :key="macro.id" @click="emit('run', macro)">
            <span class="min-w-0">
                <span class="block truncate">{{ macro.title }}</span>
                <span v-if="macro.description" class="block truncate text-xs text-gray-500 dark:text-slate-400">{{ macro.description }}</span>
            </span>
        </DropdownMenuItem>
    </component>
</template>

<script setup>
import { Workflow as WorkflowIcon } from '@lucide/vue'
import DropdownMenu from '@/Components/UI/DropdownMenu.vue'
import DropdownMenuItem from '@/Components/UI/DropdownMenuItem.vue'
import DropdownMenuSection from '@/Components/UI/DropdownMenuSection.vue'
import { usePillButton } from '@/Composables/useButtonGroup.js'

/**
 * The macros that can run on this werkbon: a pill button with them, which fits
 * in a ButtonGroup, or with `section` the same list as a group in another menu.
 * Picking one hands it to RunMacroDialog, which stands outside the menu because
 * a menu closes the moment something in it is picked.
 */
defineProps({
    macros: { type: Array, default: () => [] },
    section: { type: Boolean, default: false },
})

const emit = defineEmits(['run'])

const button = {
    placement: 'bottom-end',
    widthClass: 'w-72',
    title: 'Macro uitvoeren',
    class: 'flex',
    buttonClass: `${usePillButton()} text-gray-700 hover:bg-gray-50 dark:text-slate-200 dark:hover:bg-slate-700`,
}
</script>
