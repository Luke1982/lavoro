<template>
    <MenuItem v-slot="{ active }">
        <component :is="href ? Link : 'button'" v-bind="$attrs" :href="href" :type="href ? undefined : 'button'"
            :class="['flex w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm',
                danger ? 'text-red-600 dark:text-red-400' : 'text-gray-700 dark:text-slate-200',
                active ? 'bg-gray-50 dark:bg-slate-700' : '']">
            <slot />
        </component>
    </MenuItem>
</template>

<script setup>
import { Link } from '@inertiajs/vue3'
import { MenuItem } from '@headlessui/vue'

defineOptions({ inheritAttrs: false })

/** One line in a DropdownMenu: a button, or a link with `href`. `danger` draws it red, for what cannot be undone. */
defineProps({
    href: { type: String, default: null },
    danger: { type: Boolean, default: false },
})
</script>
