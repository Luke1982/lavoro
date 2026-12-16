import { usePage } from '@inertiajs/vue3'
import { keptCodeList } from './codes.js'

/**
 * The product codes on the phone (OfflineProducts on the server), for whoever
 * may scan, and beside them the open tasks of this login that deliver a
 * product, so a scanned product leads to its task without internet too. A
 * product is found by its own article number and every supplier's, as
 * FindProductsByCodeAction finds it on the server.
 */
const list = keptCodeList({
    table: 'products',
    address: '/offline/products',
    mayKeep: () => Boolean(usePage().props.auth?.can?.scan),
    ownCodes: (product) => ({ Artikelnummer: product.part_no }),
    alongside: (data) => ({ deliveries: data.deliveries }),
})

export const syncProducts = list.sync
export const forgetProductsOf = list.forget

/**
 * The products on the phone with this code, each with the tasks that deliver
 * it, in the shape the server's lookup gives; null when the list was never
 * downloaded on this phone.
 */
export async function findProductsByCode(code) {
    const [found, kept] = await Promise.all([list.find(code), list.kept()])
    if (found === null) return null

    const deliveries = kept?.deliveries ?? []

    return found.map((product) => ({
        ...product,
        deliveries: deliveries.filter((delivery) => delivery.product_ids.includes(product.id)),
    }))
}
