import { router } from '@inertiajs/vue3'
import { LOCATION_SEARCH_KEYS, formatWbNumber, hasAnyPermission, hasPermission } from '@/Utilities/Utilities'
import { showError } from '@/Utilities/notification.js'

const linkedLocationText = record => LOCATION_SEARCH_KEYS.map(key => record.linked_location?.[key])

/**
 * Het adres zoals ServiceOrder::scopeLocationMatchesText het doorzoekt: de gekoppelde
 * locatie, het los getypte uitvoeringsadres, het adres van elke afspraak, en alleen
 * zonder eigen adres dat van het project.
 */
function addressSearchText(serviceorder) {
    const has_own_address = Boolean(serviceorder.location_id || serviceorder.execution_location)
    return [
        ...linkedLocationText(serviceorder),
        serviceorder.execution_location,
        ...(serviceorder.events || []).flatMap(event => [...linkedLocationText(event), event.location]),
        has_own_address ? null : serviceorder.project?.location,
    ].join(' ')
}

function executingUserNames(serviceorder) {
    return [
        ...(serviceorder.executing_users || []),
        ...(serviceorder.events || []).flatMap(event => event.executing_users || []),
    ].map(user => user.name).join(' ')
}

/**
 * Spiegelt ServiceOrder::scopeMatchesSearch, zodat een werkbonlijst in de browser
 * vindt wat elke andere werkbonzoekopdracht vindt.
 */
export const SERVICE_ORDER_SEARCH_KEYS = [
    'title',
    'description',
    'external_purchaseorder_no',
    'external_invoice_no',
    serviceorder => serviceorder.customer?.name,
    serviceorder => serviceorder.customer?.city,
    addressSearchText,
    serviceorder => serviceorder.service_order_stage?.name,
    executingUserNames,
    serviceorder => formatWbNumber(serviceorder.id),
]

export function serviceOrderIsPlannable(serviceorder) {
    const stage = serviceorder?.service_order_stage
    return !!stage?.is_plannable_state && !stage?.is_planned_state
}

/** Of iemand deze werkbon vanaf zijn pagina of een lijst naar de planner kan brengen. */
export function mayPlanServiceOrder(serviceorder) {
    return hasPermission('serviceorder.plan') && serviceOrderIsPlannable(serviceorder)
}

/**
 * Spiegelt ServiceOrderPolicy::list. Wélke werkbonnen iemand te zien krijgt heeft de
 * backend al gefilterd, dus wie er hier een voor zich heeft mag hem ook openen.
 */
export function canReadServiceOrders() {
    return hasAnyPermission(['serviceorder.read', 'serviceorder.read_own'])
}

/**
 * Spiegelt ServiceOrderPolicy::delete: een werkbon die naar de administratie is
 * verstuurd blijft staan, wat iemand verder ook mag.
 */
export function canDeleteServiceOrder(serviceorder) {
    return hasPermission('serviceorder.delete') && !serviceorder.sent_to_administration
}

/**
 * Het menu achter de rechtermuisknop op een werkbonkaart in de planner, in de lijst
 * met ongeplande werkbonnen en onder een projectbalk: openen en verwijderen. Wat
 * iemand niet mag staat er niet in; mag iemand niets, dan is de lijst leeg en houdt
 * het menu van de browser zijn plek. Het verwijderen zelf laat het menu aan wie
 * het opent: die weet wat er daarna opnieuw opgehaald moet worden.
 *
 * @param {Object} serviceorder
 * @param {(serviceorder: Object) => void} onDelete
 */
export function plannerServiceOrderMenu(serviceorder, onDelete) {
    const items = []

    if (canReadServiceOrders()) {
        items.push({ label: 'Openen', onClick: () => router.visit(`/serviceorders/${serviceorder.id}`) })
    }

    if (canDeleteServiceOrder(serviceorder)) {
        items.push({ label: 'Verwijderen', divided: items.length > 0, onClick: () => onDelete(serviceorder) })
    }

    return items.length ? [{ label: `Werkbon #${serviceorder.id}`, disabled: true }, ...items] : []
}

const DELETE_CONFIRMATION = 'Weet je zeker dat je deze werkbon wilt verwijderen? Alle keuringen en gegevens worden ook verwijderd.'

/**
 * Eén plek voor het verwijderen: dezelfde vraag vooraf en dezelfde route, of het nu
 * vanuit de werkbonlijst of vanuit een contextmenu gebeurt. Die route is de weg langs
 * de signaallaag — een eigen call eromheen laat de luisteraars achter, en daarmee de
 * foto's, de activiteiten en de voorraad van een werkbon die niet meer bestaat.
 *
 * @param {Object} serviceorder
 * @param {Object} visit_options Inertia-opties, bijvoorbeeld welke props terug moeten komen.
 */
export function deleteServiceOrder(serviceorder, visit_options = {}) {
    if (!confirm(DELETE_CONFIRMATION)) return

    router.delete(`/serviceorders/${serviceorder.id}`, {
        preserveScroll: true,
        ...visit_options,
    })
}

/**
 * Eén plek voor het verzetten van de fase: dezelfde PATCH en dezelfde
 * foutafhandeling, of het nu vanuit de werkbonlijst of het contextmenu gebeurt.
 * De backend bepaalt of de verplaatsing mag; een afwijzing komt terug als flash.
 */
export function patchServiceOrderStage(serviceorder, stage_id) {
    router.patch(`/serviceorders/${serviceorder.id}`, {
        customer_id: serviceorder.customer_id ?? serviceorder.customer?.id,
        service_order_stage_id: stage_id,
    }, {
        preserveScroll: true,
        preserveState: true,
        onError: (errors) => {
            showError(errors.service_order_stage_id || Object.values(errors)[0])
        },
    })
}
