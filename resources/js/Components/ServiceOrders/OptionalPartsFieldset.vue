<template>
    <div>
        <p class="block text-sm font-medium leading-6 text-gray-900 dark:text-gray-300 mb-2">
            Komt er iets optioneels mee?
        </p>
        <p class="text-xs text-gray-500 dark:text-slate-400 mb-2">
            Kies welke optionele onderdelen ook geleverd worden. Een nieuwe taak boekt hun montagematerialen mee.
        </p>
        <div class="flex flex-wrap gap-2">
            <button v-for="part in parts" :key="part.child_product_id" type="button"
                :aria-pressed="chosen.includes(part.child_product_id)"
                @click="emit('toggle', part.child_product_id)" :class="[
                    'px-3 py-1.5 rounded-md text-sm font-medium border transition-colors text-left',
                    chosen.includes(part.child_product_id)
                        ? 'bg-lavoro-blue border-lavoro-blue text-white'
                        : 'bg-white dark:bg-slate-900 border-gray-300 dark:border-slate-600 text-gray-700 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-800/50',
                ]">
                {{ part.quantity > 1 ? `${part.quantity}× ` : '' }}{{ part.name }}
                <span class="opacity-70">· {{ part.relation_name }}</span>
            </button>
        </div>
        <p v-if="error" class="text-xs text-red-600 dark:text-red-400 mt-2">{{ error }}</p>
    </div>
</template>

<script setup>
/**
 * The optional parts of the taak's product, each ticked or not: whether it is delivered
 * along with every unit of the taak. Clicking a ticked part unticks it.
 */
defineProps({
    parts: { type: Array, default: () => [] },
    chosen: { type: Array, required: true },
    error: { type: String, default: '' },
})

const emit = defineEmits(['toggle'])
</script>
