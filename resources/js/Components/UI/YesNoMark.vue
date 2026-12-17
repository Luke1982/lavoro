<template>
    <CheckIcon v-if="value" class="mx-auto size-5 stroke-[2.5] text-green-600 dark:text-green-400" aria-label="Ja" />
    <MinusIcon v-else class="mx-auto size-4 text-gray-300 dark:text-slate-600" aria-label="Nee" />
</template>

<script setup>
/** A yes or no in a table column: a check mark, or a dash for no. */
import { CheckIcon, MinusIcon } from '@lucide/vue'

defineProps({
    value: { type: Boolean, default: false },
})
</script>
