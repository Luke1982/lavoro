import axios from 'axios'

const KEEP_MS = 60_000
const overviews = new Map()

/**
 * Het overzicht van een project zoals de planner het naast een projectbalk toont.
 * Wie met de muis over de balken gaat vraagt het niet bij elke beweging opnieuw:
 * een minuut lang komt het uit wat er al was, tot de planner zijn projecten
 * opnieuw ophaalt omdat er iets aan veranderd is.
 */
export async function loadProjectOverview(projectId) {
    const kept = overviews.get(projectId)
    if (kept && Date.now() - kept.at < KEEP_MS) return kept.data

    const { data } = await axios.get(`/api/projects/${projectId}/overview`)
    overviews.set(projectId, { data, at: Date.now() })

    return data
}

export function forgetProjectOverviews() {
    overviews.clear()
}
