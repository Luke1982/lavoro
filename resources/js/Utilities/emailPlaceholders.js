/**
 * How a placeholder sits in the HTML of a standard e-mail: its token as text,
 * in a span the editor recognises and shows as a grey block. The server fills
 * the token in; the span only matters to the editor.
 */
export const PLACEHOLDER_CLASS = 'standard-email-placeholder'

export function placeholderHtml(token) {
    return `<span class="${PLACEHOLDER_CLASS}" data-id="${token}">${token}</span>`
}

const TOKEN = /\{\{([a-z_]+)\}\}/g
const CHIP = new RegExp(`<span class="${PLACEHOLDER_CLASS}"[^>]*>(.*?)</span>`, 'g')

const escapeHtml = value => String(value ?? '')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')

/** Stored text keeps its tokens as plain text; the editor shows each as a grey block again. */
export function chipPlaceholders(html) {
    return (html || '').replace(CHIP, '$1').replace(TOKEN, token => placeholderHtml(token))
}

/** The text as it will read, with the values filled in the way the server fills them: escaped, line breaks kept. */
export function fillPlaceholders(html, values) {
    return (html || '').replace(CHIP, '$1')
        .replace(TOKEN, (token, name) => name in values ? escapeHtml(values[name]).replace(/\n/g, '<br>') : token)
}

/** The names of the placeholders a text holds, chip or token alike. */
export function placeholdersIn(html) {
    return [...(html || '').replace(CHIP, '$1').matchAll(TOKEN)].map(match => match[1])
}
