<template>
    <div role="columnheader" :aria-sort="ariaSort">
        <button type="button" class="group inline-flex items-center gap-1 cursor-pointer"
            :class="active && 'text-lavoro-blue dark:text-sky-300'" @click="cycle">
            <slot />
            <component :is="icon" class="size-4 shrink-0"
                :class="!active && 'text-gray-300 group-hover:text-gray-500 dark:text-slate-600 dark:group-hover:text-slate-400'" />
        </button>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { ArrowDown, ArrowUp, ChevronsUpDown } from '@lucide/vue'
import { useListSort } from '@/Composables/useListSort'

/**
 * A column title that sorts its list. Each click moves one step: ascending, descending,
 * and then back to the list's own order, so a sort is undone where it was made.
 *
 * On a server-paged list it needs nothing but its column: it reads the sort from the
 * address and visits the list sorted (useListSort). A list that keeps its sort
 * elsewhere passes `sort` and `direction` and handles the `sort` event itself.
 */
const props = defineProps({
    column: { type: String, required: true },
    /** The column the list is sorted on now; leave out to follow the address. */
    sort: String,
    direction: String,
})

const emit = defineEmits(['sort'])

const fromAddress = useListSort()
const followsAddress = computed(() => props.sort === undefined)
const currentSort = computed(() => followsAddress.value ? fromAddress.sort.value : props.sort)
const currentDirection = computed(() => followsAddress.value ? fromAddress.direction.value : props.direction)

const active = computed(() => currentSort.value === props.column)
const ascending = computed(() => currentDirection.value === 'asc')
const icon = computed(() => {
    if (!active.value) {
        return ChevronsUpDown
    }
    return ascending.value ? ArrowUp : ArrowDown
})
const ariaSort = computed(() => {
    if (!active.value) {
        return 'none'
    }
    return ascending.value ? 'ascending' : 'descending'
})

function next() {
    if (!active.value) {
        return { sort: props.column, direction: 'asc' }
    }
    return ascending.value ? { sort: props.column, direction: 'desc' } : { sort: null, direction: null }
}

function cycle() {
    if (followsAddress.value) {
        fromAddress.sortBy(next())
    } else {
        emit('sort', next())
    }
}
</script>
