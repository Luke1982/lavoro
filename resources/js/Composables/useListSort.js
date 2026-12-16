import { computed } from 'vue'
import { useQueryParams } from '@/Composables/useQueryParams'

/**
 * The column a server-paged list is sorted on, kept in its address as
 * `?sort=customer&direction=desc` so a refresh, a shared link and the back button
 * show the same order. The server names which columns sort (SortsList); a
 * column it does not know is refused there, not here.
 */
export function useListSort() {
    const { params, visit } = useQueryParams()

    const sort = computed(() => params.value.sort ?? '')
    const direction = computed(() => params.value.direction ?? 'asc')

    /** Back to the list's own order with an empty sort; the direction goes with it. */
    function sortBy({ sort, direction }) {
        visit({ sort, direction: sort ? direction : null })
    }

    return { sort, direction, sortBy }
}

/**
 * The parameters of a visit to the same list with the sort the address carries,
 * for visits that build their parameters afresh, like a search.
 */
export function withListSort(params, search = typeof window === 'undefined' ? '' : window.location.search) {
    const current = new URLSearchParams(search)
    const kept = {}

    for (const key of ['sort', 'direction']) {
        if (current.has(key) && !(key in params)) {
            kept[key] = current.get(key)
        }
    }

    return { ...params, ...kept }
}
