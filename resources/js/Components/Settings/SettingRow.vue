<template>
    <BoxComponent>
        <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_22rem] md:items-center">
            <div class="min-w-0">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-slate-100">{{ title }}</h3>
                        <p class="mt-1 text-xs text-gray-500 dark:text-slate-400">
                            <slot name="description" />
                        </p>
                    </div>
                    <slot name="switch" />
                </div>
                <div v-if="$slots.default" class="mt-4">
                    <slot />
                </div>
            </div>
            <div aria-hidden="true"
                class="flex h-56 select-none items-center justify-center overflow-hidden rounded-xl bg-gray-50 ring-1 ring-gray-100 dark:bg-slate-800/60 dark:ring-slate-700">
                <div class="[zoom:1.15] sm:[zoom:1.3]">
                    <slot name="illustration" />
                </div>
            </div>
        </div>
    </BoxComponent>
</template>

<script setup>
import BoxComponent from '@/Components/BoxComponent.vue'

/**
 * Eén instelling: wat ze doet en waarmee je haar zet, en ernaast een kleine
 * geanimeerde schets van het scherm waar ze iets verandert, die meebeweegt met
 * wat er nu is ingevuld.
 */
defineProps({
    title: { type: String, required: true },
})
</script>
