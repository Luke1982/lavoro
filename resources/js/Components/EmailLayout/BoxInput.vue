<template>
    <fieldset>
        <legend :class="LABEL">{{ label }}</legend>
        <div class="mt-1 grid grid-cols-4 gap-1.5">
            <label v-for="(name, side) in SIDES" :key="side" class="text-center text-[0.65rem] text-gray-500 dark:text-slate-400">
                <input type="number" min="0" max="80" :value="box[side]" :aria-label="label + ' ' + name" :class="INPUT"
                    class="px-1 text-center" @change="event => editor.update(box, { [side]: Number(event.target.value) })">
                {{ name }}
            </label>
        </div>
    </fieldset>
</template>

<script setup>
import { useEmailLayoutEditor } from '@/Composables/useEmailLayoutEditor'
import { INPUT, LABEL } from '@/Components/EmailLayout/styles'

/** The four sides of a margin or a padding, in pixels. */
defineProps({
    label: { type: String, required: true },
    box: { type: Object, required: true },
})

const SIDES = { top: 'Boven', right: 'Rechts', bottom: 'Onder', left: 'Links' }

const editor = useEmailLayoutEditor()
</script>
