<template>
    <div v-auto-animate>
        <p v-if="!rows.length" key="empty" class="mt-3 text-sm text-gray-400 dark:text-slate-500">{{ empty }}</p>
        <div v-else key="list" class="mt-2 divide-y divide-gray-100 dark:divide-slate-700/60" v-auto-animate>
            <template v-for="(row, index) in rows" :key="row.id">
                <slot :row="row" :index="index" />
            </template>
        </div>
    </div>
</template>

<script setup>
/**
 * A list of supplier links, one SupplierLinkRow per row from the slot, or what
 * to say when there are none. Rows slide in and out as they are linked and
 * taken off.
 */
defineProps({
    rows: { type: Array, required: true },
    empty: { type: String, required: true },
})
</script>
