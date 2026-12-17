<template>
    <Link :href="`/products/${relation.product_id}`" class="underline"
        :class="relation.active ? 'text-lavoro-blue dark:text-blue-400' : 'text-gray-400 dark:text-slate-500'">
        {{ relation.name }}
    </Link>
    <BadgeComponent v-if="!relation.active" size="sm" :has-dot="false" color="red" class="ml-2">Inactief</BadgeComponent>
</template>

<script setup>
/**
 * The product on the other end of a parts list line, as a link. An inactive one stays
 * listed, greyed out and labelled: machines built with it still exist.
 */
import { Link } from '@inertiajs/vue3'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'

defineProps({
    relation: { type: Object, required: true },
})
</script>
