<template>
    <TransitionRoot as="template" :show="open" appear @after-leave="emit('closed')">
        <Dialog class="relative z-50" @close="open = false">
            <TransitionChild as="template" enter="ease-in-out duration-500" :enter-from="backdropHidden" enter-to="dialog-shown"
                leave="ease-in-out duration-500" leave-from="dialog-shown" :leave-to="backdropHidden"
                @after-enter="resting.backdrop = false" @before-leave="resting.backdrop = true">
                <div data-dialog-backdrop :data-dialog-at-rest="resting.backdrop ? '' : null"
                    class="fixed inset-0 bg-gray-500/75 transition-opacity dark:bg-gray-900/50">
                </div>
            </TransitionChild>

            <div class="fixed inset-0 overflow-hidden">
                <div class="absolute inset-0 overflow-hidden">
                    <div ref="viewportContainer"
                        class="pointer-events-none fixed inset-y-0 right-0 flex max-w-full pl-10 sm:pl-16">
                        <TransitionChild as="template"
                            enter="transform transition ease-in-out duration-500 sm:duration-700"
                            :enter-from="panelOffScreen" enter-to="translate-x-0"
                            leave="transform transition ease-in-out duration-500 sm:duration-700"
                            leave-from="translate-x-0" :leave-to="panelOffScreen"
                            @after-enter="resting.panel = false" @before-leave="resting.panel = true">
                            <DialogPanel :data-drawer-at-rest="resting.panel ? '' : null" :class="['pointer-events-auto w-screen min-w-0', maxWidthClass]">
                                <div
                                    class="relative flex h-full flex-col bg-white shadow-xl dark:bg-gray-800 dark:after:absolute dark:after:inset-y-0 dark:after:left-0 dark:after:w-px dark:after:bg-white/10">
                                    <div
                                        class="shrink-0 px-4 sm:px-6 py-4 border-b border-gray-200 bg-gray-50 dark:bg-slate-900/40 dark:border-slate-700">
                                        <div class="flex items-start justify-between">
                                            <div class="min-w-0">
                                                <DialogTitle
                                                    class="text-base font-semibold text-gray-900 dark:text-white">
                                                    <slot name="title">{{ title }}</slot>
                                                </DialogTitle>
                                                <p v-if="subtitle || $slots.subtitle"
                                                    class="mt-1 text-sm text-gray-500 dark:text-slate-400">
                                                    <slot name="subtitle">{{ subtitle }}</slot>
                                                </p>
                                            </div>
                                            <div class="ml-3 flex h-7 items-center">
                                                <button type="button"
                                                    class="relative rounded-md text-gray-400 hover:text-gray-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:hover:text-white dark:focus-visible:outline-indigo-500"
                                                    @click="open = false">
                                                    <span class="absolute -inset-2.5"></span>
                                                    <span class="sr-only">Sluiten</span>
                                                    <XMarkIcon class="size-6" aria-hidden="true" />
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="relative flex-1 overflow-y-auto">
                                        <slot />
                                    </div>
                                    <div v-if="$slots.footer"
                                        class="shrink-0 px-4 sm:px-6 py-4 border-t border-gray-200 bg-gray-50 dark:bg-slate-900/40 dark:border-slate-700">
                                        <slot name="footer" />
                                    </div>
                                </div>
                            </DialogPanel>
                        </TransitionChild>
                    </div>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>

<script setup>
import { Dialog, DialogPanel, DialogTitle, TransitionChild, TransitionRoot } from '@headlessui/vue'
import { XMarkIcon } from '@heroicons/vue/24/outline'
import { nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue'

const open = defineModel({ type: Boolean, default: false })

/**
 * Once the panel is fully off screen. A form that empties itself while the panel
 * still slides away makes its content jump; reset it here instead.
 */
const emit = defineEmits(['closed'])

defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    maxWidthClass: { type: String, default: 'max-w-md' },
})

/**
 * Where the panel and backdrop start and end. While the drawer is resting (not
 * yet in, or on its way out) they are also held there by an attribute: Headless
 * UI only adds its enter-from classes after the content has mounted, and content
 * that measures itself while mounting (auto-animate, the signature pad) makes
 * the browser fix the panel's position right then, so the drawer popped open
 * instead of sliding in. Headless takes these classes off again when the drawer
 * has slid away, and without the attribute the panel stood fully open for a
 * frame before it was removed. `appear` makes a drawer created already open
 * slide in too.
 */
const panelOffScreen = 'translate-x-full'
const backdropHidden = 'opacity-0'
const resting = reactive({ backdrop: true, panel: true })

const viewportContainer = ref(null)

function apply_viewport() {
    const visual_viewport = window.visualViewport
    const element = viewportContainer.value
    if (!visual_viewport || !element) return
    element.style.height = visual_viewport.height + 'px'
    element.style.top = visual_viewport.offsetTop + 'px'
    element.style.bottom = 'auto'
}

function attach_viewport_listeners() {
    const visual_viewport = window.visualViewport
    if (!visual_viewport) return
    visual_viewport.addEventListener('resize', apply_viewport)
    visual_viewport.addEventListener('scroll', apply_viewport)
}

function detach_viewport_listeners() {
    const visual_viewport = window.visualViewport
    if (!visual_viewport) return
    visual_viewport.removeEventListener('resize', apply_viewport)
    visual_viewport.removeEventListener('scroll', apply_viewport)
}

watch(open, async (is_open) => {
    if (is_open) {
        await nextTick()
        attach_viewport_listeners()
        apply_viewport()
    } else {
        detach_viewport_listeners()
    }
})

onBeforeUnmount(detach_viewport_listeners)
</script>

<style>
html [data-drawer-at-rest],
html .translate-x-full {
    translate: none !important;
    transform: translateX(100%) !important;
    will-change: transform;
}
html .translate-x-0 {
    translate: none !important;
    transform: translateX(0) !important;
    will-change: transform;
}
</style>


