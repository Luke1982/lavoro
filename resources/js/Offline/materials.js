import { hasPermission } from '@/Utilities/Utilities.js'
import { keptCodeList } from './codes.js'

/**
 * The material list on the phone (OfflineMaterials on the server), for whoever
 * may read materials. A material is found by its article code, the
 * manufacturer's code and every supplier's article number, as
 * FindMaterialsByCodeAction finds it on the server.
 */
const list = keptCodeList({
    table: 'materials',
    address: '/offline/materials',
    mayKeep: () => hasPermission('material.read'),
    ownCodes: (material) => ({ Artikelcode: material.code, Leverancierscode: material.vendor_code }),
})

export const syncMaterials = list.sync
export const forgetMaterialsOf = list.forget
export const findMaterialsByCode = list.find
export const materialById = list.byId

/**
 * Materials whose name or code contains what was typed, for the material field
 * when the server cannot be reached. Active ones first, at most `limit`.
 */
export function searchMaterials(query, limit = 25) {
    const wanted = String(query ?? '').trim().toLowerCase()
    if (!wanted) return Promise.resolve([])

    const contains = (value) => value !== null && value !== undefined && String(value).toLowerCase().includes(wanted)

    return list.search((material) => contains(material.name) || contains(material.code) || contains(material.vendor_code), limit)
}
