const ENTITIES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }

/** Text that goes into HTML as text: typed by people, so never trusted as markup. */
export function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ENTITIES[character])
}
