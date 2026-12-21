<template>
    <button v-if="closable" type="button"
        class="fixed top-3 right-3 z-[1000] inline-flex items-center gap-2 rounded-md bg-white dark:bg-slate-900 px-3 py-2 text-sm font-medium text-gray-800 dark:text-slate-200 shadow-md ring-1 ring-black/10 dark:ring-white/10 hover:bg-gray-50 dark:hover:bg-slate-800/50"
        @click="closeWindow">
        <XMarkIcon class="h-5 w-5" />
        Sluiten
    </button>
</template>

<script setup>
import { XMarkIcon } from '@heroicons/vue/24/outline';
import { canCloseWindow, closeWindow } from '@/Utilities/windows';

/**
 * The way out of a page opened on top with openWindow. Some window managers
 * give such a window no title bar, and the phone app has no window to close:
 * there it goes back to the page it came from.
 */
const closable = canCloseWindow();
</script>
