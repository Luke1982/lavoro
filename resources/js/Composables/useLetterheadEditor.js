import { inject, provide, reactive, ref, watch } from 'vue'
import axios from 'axios'
import { usePage } from '@inertiajs/vue3'
import { canDrop, drop, remove, ungroup } from '@/Utilities/letterhead'

const KEY = Symbol('letterheadEditor')

const sameTarget = (a, b) => !!a && !!b && ['kind', 'parentId', 'beforeId', 'id', 'side'].every(key => a[key] === b[key])

/**
 * What every part of the letterhead editor shares: the letterhead itself, which
 * element is selected, what is being dragged and where it would land. The page
 * provides it; the groups and blocks below take it.
 *
 * @param {object} layout the reactive layout, changed in place
 * @param {object} context { images, values, placeholders, logoUrl, errors } as the page has them
 */
export function provideLetterheadEditor(layout, context) {
    const page = usePage()
    const selectedId = ref(null)
    const activeCell = ref(null)
    const dragged = ref(null)
    const target = ref(null)

    watch(selectedId, id => {
        if (activeCell.value?.tableId !== id) activeCell.value = null
    })

    const editor = reactive({
        ...context,
        layout,
        selectedId,
        activeCell,
        dragged,
        target,
        /** The one way an element's settings change, from its handles and from the panel beside the design. */
        update(node, changes) {
            Object.assign(node, changes)
        },
        select(id) {
            selectedId.value = id
        },
        /** A table's cell to edit beside the design; clicking it selects the table too. */
        activateCell(tableId, row, column) {
            selectedId.value = tableId
            activeCell.value = { tableId, row, column }
        },
        toggle(id) {
            selectedId.value = selectedId.value === id ? null : id
        },
        remove(id) {
            remove(layout, id)
            if (selectedId.value === id) selectedId.value = null
        },
        ungroup(id) {
            ungroup(layout, id)
            selectedId.value = null
        },
        startDrag(event, what) {
            event.stopPropagation()
            dragged.value = what
            event.dataTransfer.effectAllowed = 'move'
            event.dataTransfer.setData('application/x-letterhead', what.kind)
        },
        over(event, where) {
            if (!dragged.value || !canDrop(layout, dragged.value, where)) return
            event.preventDefault()
            event.stopPropagation()
            target.value = where
        },
        leave(where) {
            if (sameTarget(target.value, where)) target.value = null
        },
        land(event, where) {
            event.preventDefault()
            event.stopPropagation()
            if (dragged.value) {
                const landedId = drop(layout, dragged.value, where)
                if (landedId) selectedId.value = landedId
            }
            editor.endDrag()
        },
        endDrag() {
            dragged.value = null
            target.value = null
        },
        isTarget: where => sameTarget(target.value, where),
        /** The server's messages about one element itself, by its place in the layout; those about what it holds stand there. */
        errorsAt(path) {
            return Object.entries(context.errors())
                .filter(([key]) => key.startsWith(path + '.') && !key.startsWith(path + '.children.'))
                .map(([, message]) => message)
        },
        /** Uploads a picture for an image block and puts it in, never wider than the picture itself. */
        async chooseImage(block) {
            const file = await pickFile('image/png,image/jpeg,image/gif')
            if (!file) return

            const upload = new FormData()
            upload.append('image', file)
            try {
                const { data } = await axios.post('/letterheads/images', upload)
                context.images[data.id] = data
                editor.update(block, { image_id: data.id, width: Math.min(data.width, block.width) })
            } catch (e) {
                page.props.flash.error = e.response?.data?.errors?.image?.[0] ?? e.response?.data?.message ?? 'Kon de afbeelding niet uploaden'
            }
        },
    })

    provide(KEY, editor)
    return editor
}

function pickFile(accept) {
    return new Promise(resolve => {
        const input = document.createElement('input')
        input.type = 'file'
        input.accept = accept
        input.addEventListener('change', () => resolve(input.files[0] ?? null))
        input.addEventListener('cancel', () => resolve(null))
        input.click()
    })
}

export function useLetterheadEditor() {
    return inject(KEY)
}

/**
 * Follows a pointer pressed on a handle until it is let go, reporting how far
 * it moved from where it was pressed, with the move itself for its modifier
 * keys, and telling when it is let go.
 */
export function followPointer(event, onMove, onEnd = () => {}) {
    const handle = event.currentTarget
    const startX = event.clientX
    const startY = event.clientY
    const move = moved => onMove(moved.clientX - startX, moved.clientY - startY, moved)
    const stop = () => {
        handle.removeEventListener('pointermove', move)
        handle.removeEventListener('pointerup', stop)
        handle.removeEventListener('pointercancel', stop)
        onEnd()
    }

    event.preventDefault()
    handle.setPointerCapture(event.pointerId)
    handle.addEventListener('pointermove', move)
    handle.addEventListener('pointerup', stop)
    handle.addEventListener('pointercancel', stop)
}
