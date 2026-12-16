<template>
    <TransitionRoot as="template" :show="open" appear @after-leave="nextTick(() => emit('closed'))">
        <Dialog :class="['relative', layerClass]" @close="$emit('update:open', false)">
            <TransitionChild as="template" enter="ease-out duration-300" :enter-from="backdropHidden"
                enter-to="opacity-100 dialog-shown" leave="ease-in duration-200" leave-from="opacity-100 dialog-shown" :leave-to="backdropHidden"
                @after-enter="resting.backdrop = false" @before-leave="resting.backdrop = true">
                <div data-dialog-backdrop :data-dialog-at-rest="resting.backdrop ? '' : null"
                    class="fixed inset-0 bg-gray-500/75 transition-opacity dark:bg-gray-900/50">
                </div>
            </TransitionChild>

            <div class="fixed inset-0 z-10 w-screen overflow-y-auto">
                <div class="flex min-h-full justify-center p-4 text-center sm:items-center sm:p-0"
                    :class="center ? 'items-center' : 'items-end'">
                    <TransitionChild as="template" enter="ease-out duration-300" :enter-from="panelHidden"
                        :enter-to="panelShown" leave="ease-in duration-200" :leave-from="panelShown"
                        :leave-to="panelHidden"
                            @after-enter="resting.panel = false" @before-leave="resting.panel = true">
                        <DialogPanel
                            class="relative transform overflow-hidden rounded-lg bg-white px-4 pt-5 pb-4 text-left shadow-xl transition-all sm:my-8 sm:w-full sm:p-6 dark:bg-gray-800 dark:outline dark:-outline-offset-1 dark:outline-white/10"
                            :data-dialog-at-rest="resting.panel ? '' : null" :class="[panelHidden, maxWidthClass]">
                            <button type="button" @click="$emit('update:open', false)"
                                class="absolute top-3 right-3 z-10 flex size-9 items-center justify-center rounded-full text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700 dark:hover:text-gray-200 sm:hidden"
                                aria-label="Sluiten">
                                <XMarkIcon class="size-6" />
                            </button>

                            <div v-if="title">
                                <DialogTitle as="h3" class="text-base font-semibold text-gray-900 dark:text-white">
                                    {{ title }}
                                </DialogTitle>
                            </div>

                            <div :class="title ? 'mt-4' : ''">
                                <slot />
                            </div>

                            <div v-if="$slots.footer" class="mt-5 sm:mt-6">
                                <slot name="footer" />
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>

<script setup>
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue'
import { XMarkIcon } from '@heroicons/vue/24/outline'
import { nextTick, reactive } from 'vue'

defineProps({
    open: { type: Boolean, required: true },
    title: { type: String, default: '' },
    maxWidthClass: { type: String, default: 'sm:max-w-lg' },
    center: { type: Boolean, default: true },
    /** Above a full-screen editor, such as the photo annotator, a dialog asks for a higher layer. */
    layerClass: { type: String, default: 'z-50' },
})

/**
 * `closed` once the dialog has faded out and left the page, which until then it
 * holds out of reach: the moment to put the cursor somewhere else on the page.
 */
const emit = defineEmits(['update:open', 'closed'])

/**
 * Where the panel and backdrop start and end, and while the dialog is resting
 * (not yet in, or on its way out) an attribute that holds them hidden, for the
 * reasons given in DrawerComponent: content that measures itself while mounting
 * (the signature pad) otherwise fixes the shown state as the start, and the
 * dialog pops open; and Headless takes these classes off once the dialog has
 * faded, which showed it whole for a frame on its way out. `appear` lets a
 * dialog created already open animate out of it too.
 */
const panelHidden = 'opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95'
const panelShown = 'opacity-100 translate-y-0 sm:scale-100 dialog-shown'
const backdropHidden = 'opacity-0'
const resting = reactive({ backdrop: true, panel: true })
</script>
