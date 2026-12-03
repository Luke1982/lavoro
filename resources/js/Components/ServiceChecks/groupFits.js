/**
 * Whether a keurpunt with these product types can sit in this keurpuntgroep: a
 * group tied to no product type takes any keurpunt, one tied to some takes the
 * keurpunten that share at least one of them.
 */
export function groupFits(group, productTypeIds) {
    const groupTypeIds = (group?.product_types || []).map((type) => type.id)
    if (!groupTypeIds.length) return true
    return (productTypeIds || []).some((id) => groupTypeIds.includes(id))
}
