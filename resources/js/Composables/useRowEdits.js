import { reactive } from 'vue'
import { router } from '@inertiajs/vue3'

/**
 * Saves and deletes the rows of a list in place. With `fields`, a row is sent
 * whole, those fields taken from the record with the change laid over it, for an
 * update request that validates the full record; without, only the change is
 * sent, as a PATCH. What the backend refuses, a save or a delete, stays on the
 * row it belongs to, in `errors[id]`, until that row saves or reverts. A row is
 * only deleted once the person confirms `deleteQuestion`, a sentence or a
 * function that words it for the row.
 */
export function useRowEdits(url, fields, deleteQuestion) {
    const errors = reactive({})

    const options = (record) => ({
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => clearErrors(record),
        onError: (bag) => { errors[record.id] = bag },
    })

    function save(record, changes) {
        if (!fields) {
            router.patch(`${url}/${record.id}`, changes, options(record))
            return
        }

        const merged = { ...record, ...changes }
        const data = Object.fromEntries(fields.map(field => [field, merged[field]]))

        router.put(`${url}/${record.id}`, data, options(record))
    }

    function destroy(record) {
        if (!confirm(typeof deleteQuestion === 'function' ? deleteQuestion(record) : deleteQuestion)) return
        router.delete(`${url}/${record.id}`, options(record))
    }

    function clearErrors(record) {
        delete errors[record.id]
    }

    return { errors, save, destroy, clearErrors }
}
