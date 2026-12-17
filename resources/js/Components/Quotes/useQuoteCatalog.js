import { computed, ref } from 'vue'
import axios from 'axios'
import { debounce } from 'lodash'
import { nlCurrency } from '@/Utilities/Utilities'

/**
 * Zoeken in wat je kunt aanbieden, terwijl je typt: producten en materialen, of
 * alleen één van de twee. De keuzes staan klaar voor een ComboBox, met de prijs
 * erbij en bij een product hoeveel materialen er standaard meekomen en hoeveel
 * optionele onderdelen het heeft; elke keuze draagt ook het hele resultaat, voor
 * CatalogOption.
 */
export function useQuoteCatalog(quoteId, only = null) {
    const results = ref([])
    const searching = ref(false)

    const options = computed(() => results.value.map(item => ({
        id: item.key,
        name: (only ? '' : (item.type === 'product' ? 'Product: ' : 'Materiaal: '))
            + `${item.name}, ${nlCurrency(item.price)}`
            + alongWith(item),
        item,
    })))

    /** What a product brings along, after its price: " (+2 materialen, +1 optioneel onderdeel)". */
    function alongWith(item) {
        const optionalParts = item.parts?.filter(part => !part.is_required).length ?? 0
        const along = [
            item.defaults?.length ? `+${item.defaults.length} materialen` : null,
            optionalParts ? `+${optionalParts} ${optionalParts > 1 ? 'optionele onderdelen' : 'optioneel onderdeel'}` : null,
        ].filter(Boolean)

        return along.length ? ` (${along.join(', ')})` : ''
    }

    const search = debounce(async (q) => {
        if (!q) return
        searching.value = true
        try {
            results.value = (await axios.get(`/quotes/${quoteId}/catalog`, { params: { q, only } })).data
        } finally {
            searching.value = false
        }
    }, 200)

    const find = (key) => results.value.find(item => item.key === key) ?? null

    return { options, searching, search, find }
}
