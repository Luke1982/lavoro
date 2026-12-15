/** De merken uit de lijst van de server, op volgorde. */
export function brandsOf(catalog) {
    return catalog.map(entry => entry.brand)
}

/** De modellen van een merk uit de lijst van de server, hoofdletters maken niet uit. */
export function modelsOf(catalog, brand) {
    if (!brand) return []

    const wanted = brand.toLocaleLowerCase('nl')

    return catalog.find(entry => entry.brand.toLocaleLowerCase('nl') === wanted)?.models ?? []
}
