<template>
    <li :class="depth === 0 ? 'rounded-lg border border-gray-200 dark:border-slate-700' : 'relative'">
        <span v-if="depth > 0 && !last" aria-hidden="true"
            class="pointer-events-none absolute -left-4 top-0 bottom-0 border-l-2 border-gray-200 dark:border-slate-700" />
        <span v-if="depth > 0" aria-hidden="true"
            class="pointer-events-none absolute -left-4 top-0 h-[19px] w-3.5 rounded-bl-lg border-b-2 border-l-2 border-gray-200 dark:border-slate-700" />
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 pr-3" :class="rowClass"
            :data-tour="node.is_current ? 'product.tree.current' : null">
            <button v-if="node.children.length" type="button" @click="open = !open" data-tour="product.tree.fold"
                class="flex size-5 flex-none items-center justify-center rounded text-gray-500 hover:text-gray-800 dark:text-slate-400 dark:hover:text-slate-200"
                v-tooltip="open ? 'Onderdelen verbergen' : 'Onderdelen tonen'">
                <ChevronDownIcon class="size-4 stroke-2 transition-transform duration-200" :class="{ '-rotate-90': !open }" />
            </button>
            <span v-else class="size-5 flex-none" />
            <component :is="node.is_current ? PanelTopIcon : BoxIcon" class="size-5 flex-none" :class="iconClass" />
            <span v-if="node.is_current || !node.product_id" class="font-semibold text-gray-900 dark:text-white">{{ node.name }}</span>
            <Link v-else :href="`/products/${node.product_id}`" class="font-semibold hover:underline" :class="nameClass">
                {{ node.name }}
            </Link>
            <span class="text-gray-500 dark:text-slate-400">
                {{ [node.type, node.relation].filter(Boolean).join(' · ') }}
            </span>
            <template v-if="depth > 0">
                <BadgeComponent v-if="node.flex_quantity" size="sm" :has-dot="false" color="indigo">Vrij aantal</BadgeComponent>
                <span v-else class="font-semibold text-gray-700 dark:text-slate-200">{{ node.quantity }}×</span>
                <BadgeComponent size="sm" :has-dot="false" :color="node.is_required ? 'green' : 'gray'">
                    {{ node.is_required ? 'Verplicht' : 'Optioneel' }}
                </BadgeComponent>
            </template>
            <BadgeComponent v-if="node.requires_serial" size="sm" :has-dot="false" color="blue">Serienummer</BadgeComponent>
            <BadgeComponent v-if="!node.active" size="sm" :has-dot="false" color="red">Inactief</BadgeComponent>
            <BadgeComponent v-if="node.is_current" size="sm" :has-dot="false" color="purple">Dit product</BadgeComponent>
        </div>
        <div v-auto-animate>
            <ul v-if="open && node.children.length" class="pl-4"
                :class="depth === 0 ? 'ml-[21px] pt-1.5 pb-2 pr-2' : 'ml-[17px]'">
                <ProductTreeNode v-for="(child, index) in node.children" :key="child.key" :node="child" :depth="depth + 1"
                    :last="index === node.children.length - 1" />
            </ul>
        </div>
    </li>
</template>

<script setup>
/**
 * One product in a product tree, with the parts below it. The top product of a tree is
 * the header of its own card; a branch folds shut with the arrow, and every branch starts
 * open so the whole tree is in view. The connecting lines run from each arrow down to the
 * parts below it. A part without a product id is the rondleiding's example and opens nothing.
 */
import { computed, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import { BoxIcon, ChevronDownIcon, PanelTopIcon } from '@lucide/vue'
import BadgeComponent from '@/Components/UI/BadgeComponent.vue'
import ProductTreeNode from './ProductTreeNode.vue'

const props = defineProps({
    node: { type: Object, required: true },
    depth: { type: Number, default: 0 },
    /** The last part under its parent: the line down to its siblings stops here. */
    last: { type: Boolean, default: false },
})

const open = ref(true)

/** An inactive product stays in the tree, greyed out: machines already built from it still exist. */
const nameClass = computed(() => {
    if (!props.node.active) return 'text-gray-400 dark:text-slate-500'

    return props.node.children.length ? 'text-gray-900 dark:text-white' : 'text-lavoro-blue dark:text-blue-400'
})

const iconClass = computed(() => {
    if (props.node.is_current) return 'text-gray-700 dark:text-slate-300'

    return props.node.active ? 'text-lavoro-blue dark:text-blue-400' : 'text-gray-300 dark:text-slate-600'
})

/** The top of a tree is its card's header; the product the page is about is highlighted wherever it sits. */
const rowClass = computed(() => {
    const background = props.node.is_current ? 'bg-violet-50 dark:bg-violet-900/20' : ''

    if (props.depth > 0) return ['pl-2 py-1.5 rounded-md', background]

    return [
        'pl-3 py-2.5',
        background || 'bg-gray-50 dark:bg-slate-800/60',
        open.value && props.node.children.length ? 'rounded-t-lg border-b border-gray-200 dark:border-slate-700' : 'rounded-lg',
    ]
})
</script>
