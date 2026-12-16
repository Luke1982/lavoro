import { computed, ref, toValue } from 'vue'

/**
 * The rows ticked in a server-paged list, kept across pages so a selection can be
 * gathered page by page. The tick in the header takes or drops the rows of this
 * page only; what was picked on other pages stays picked.
 *
 * @param rows The rows of the page shown now: a ref, a getter or an array.
 */
export function usePageSelection(rows) {
    const selectedIds = ref([])

    const pageIds = computed(() => toValue(rows).map(row => row.id))

    const allOnPageSelected = computed(() =>
        pageIds.value.length > 0 && pageIds.value.every(id => selectedIds.value.includes(id))
    )

    function isSelected(id) {
        return selectedIds.value.includes(id)
    }

    function toggle(id) {
        selectedIds.value = isSelected(id)
            ? selectedIds.value.filter(selected => selected !== id)
            : [...selectedIds.value, id]
    }

    function togglePage() {
        const onPage = new Set(pageIds.value)
        selectedIds.value = allOnPageSelected.value
            ? selectedIds.value.filter(id => !onPage.has(id))
            : [...selectedIds.value, ...pageIds.value.filter(id => !selectedIds.value.includes(id))]
    }

    function clear() {
        selectedIds.value = []
    }

    return { selectedIds, isSelected, toggle, allOnPageSelected, togglePage, clear }
}
