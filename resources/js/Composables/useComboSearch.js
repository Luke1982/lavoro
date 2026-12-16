import { computed, ref, toValue, watch } from 'vue'
import axios from 'axios'
import { uniqBy } from 'lodash'

/**
 * Hybrid combo search: passes initialOptions through when isAjax is false.
 * When isAjax is true, replaces options with server results on each query.
 *
 * @param {string} resource  - 'customers' | 'materials' | 'products'
 * @param {Array}  initialOptions - eagerly-loaded options (empty in AJAX mode)
 * @param {boolean} isAjax  - true when count exceeded the server-side threshold
 * @param {(q: string) => Promise<Array>} [whenUnreachable] - where to search when the server cannot be reached
 */
export function useComboSearch(resource, initialOptions, isAjax, whenUnreachable = null) {
    const options = ref([...initialOptions])
    const searching = ref(false)

    async function search(q) {
        if (!q) return
        searching.value = true
        try {
            const { data } = await axios.get(`/combo/${resource}`, { params: { q } })
            options.value = data
        } catch (error) {
            if (error.response || !whenUnreachable) throw error
            options.value = await whenUnreachable(q)
        } finally {
            searching.value = false
        }
    }

    /** Takes in a record just made on the spot, so it can be picked at once. */
    function add(option) {
        options.value.unshift(option)
    }

    return {
        options,
        searching,
        search: isAjax ? search : () => {},
        add,
    }
}

/**
 * Picking several records by searching: each search replaces the results, so
 * the ones already picked stay among the options, or the combobox would drop
 * them from its selection the moment the next search comes back.
 *
 * @param {string} resource - as useComboSearch
 * @param {import('vue').MaybeRefOrGetter<number[]>} selectedIds
 * @param {Array} picked - [{ id, name }] chosen before any search
 */
export function useMultiComboSearch(resource, selectedIds, picked = []) {
    const { options: found, searching, search } = useComboSearch(resource, [], true)
    const kept = ref([...picked])
    const options = computed(() => uniqBy([...kept.value, ...found.value], 'id'))

    watch(() => toValue(selectedIds), ids => {
        kept.value = options.value.filter(option => ids.includes(option.id))
    })

    return { options, searching, search }
}
