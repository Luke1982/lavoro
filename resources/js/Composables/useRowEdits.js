import { reactive } from 'vue'
import { router } from '@inertiajs/vue3'

/**
 * Saves and deletes the rows of an index page in place. A row is always sent
 * whole, `fields` taken from the record with the change laid over it, because
 * the update request validates the full record. What the backend refuses stays
 * on the row it belongs to, in `errors[id]`, until that row saves or reverts.
 * A row is only deleted once the person confirms `deleteQuestion`.
 */
export function useRowEdits(url, fields, deleteQuestion) {
    const errors = reactive({})

    function save(record, changes) {
        const merged = { ...record, ...changes }
        const data = Object.fromEntries(fields.map(field => [field, merged[field]]))

        router.put(`${url}/${record.id}`, data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => clearErrors(record),
            onError: (bag) => { errors[record.id] = bag },
        })
    }

    function destroy(record) {
        if (!confirm(deleteQuestion)) return
        router.delete(`${url}/${record.id}`, { preserveScroll: true, preserveState: true })
    }

    function clearErrors(record) {
        delete errors[record.id]
    }

    return { errors, save, destroy, clearErrors }
}
