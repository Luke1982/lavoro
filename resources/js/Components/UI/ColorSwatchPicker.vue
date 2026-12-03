<template>
    <button ref="buttonRef" type="button" aria-haspopup="dialog" :aria-expanded="open" aria-label="Kleur wijzigen"
        v-tooltip="'Kleur wijzigen'"
        class="size-7 shrink-0 rounded-full ring-1 ring-inset ring-black/10 dark:ring-white/20 cursor-pointer transition hover:scale-110"
        :class="{ 'ring-2 ring-offset-2 ring-lavoro-blue dark:ring-offset-slate-900': open }"
        :style="{ backgroundColor: shown || 'transparent' }" @click="open = !open" />

    <Teleport to="body">
        <transition enter-active-class="transition ease-out duration-100"
            enter-from-class="transform opacity-0 scale-95" enter-to-class="transform opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75" leave-from-class="transform opacity-100 scale-100"
            leave-to-class="transform opacity-0 scale-95">
            <div v-if="open" ref="panelRef" :style="style" role="dialog" aria-label="Kleur wijzigen" tabindex="-1"
                class="w-64 rounded-md bg-white dark:bg-slate-800 shadow-lg ring-1 ring-black/5 dark:ring-white/10 p-3 text-gray-900 dark:text-slate-100 focus:outline-none">
                <ColorPickerComponent :modelValue="shown" @update:modelValue="draft = $event" />
            </div>
        </transition>
    </Teleport>
</template>
<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import ColorPickerComponent from '@/Components/UI/ColorPickerComponent.vue'
import { usePopover } from '@/Composables/usePopover'

/**
 * A colour as a round swatch that opens the picker beside it. The colour is
 * handed on once, when the picker closes, so a drag saves one value instead of
 * every step of it; the swatch keeps showing it until the saved value comes back.
 */
const { modelValue } = defineProps<{
    modelValue: string;
}>()

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>()

const buttonRef = ref<HTMLElement | null>(null)
const panelRef = ref<HTMLElement | null>(null)
const { open, style } = usePopover(buttonRef, panelRef)

const draft = ref<string | null>(null)
const shown = computed(() => draft.value ?? modelValue)

watch(() => modelValue, () => { draft.value = null })

watch(open, (isOpen) => {
    if (isOpen || draft.value === null) return
    if (draft.value.toLowerCase() === (modelValue || '').toLowerCase()) {
        draft.value = null
        return
    }
    emit('update:modelValue', draft.value)
})
</script>
