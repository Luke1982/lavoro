import { computed, ref, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'

/**
 * Het belletje: wat er te lezen valt, wat er nog ongelezen van is, en het
 * doorstrepen daarvan.
 *
 * De teller komt bij het laden van elke pagina mee als eigenschap, zodat het
 * cijfer meteen goed staat zonder eerst iets op te halen. Zodra er iets geopend
 * of doorgestreept wordt, neemt het antwoord van de server het over: die weet het
 * beter dan een pagina die al even openstaat.
 */
const items = ref([])
const total = ref(0)

/** Ook gedeeld: anders wijst het ene belletje een tabblad aan en toont het andere de rijen van een ander. */
const filter = ref('alles')
const loading = ref(false)
const server_unread = ref(null)

const FILTERS = {
    alles: {},
    ongelezen: { unread: 1 },
    belangrijk: { important: 1 },
}

/**
 * `list` is de lijst die het wegstrepen bijwerkt: die van het belletje, of de
 * rijen van de pagina Meldingen. De teller is in beide gevallen dezelfde, dus wat
 * op die pagina gelezen wordt, telt meteen ook op het belletje.
 */
export function useNotifications(list = items) {
    const page = usePage()

    const unreadCount = computed(() => server_unread.value ?? page.props.nav?.unread_notifications ?? 0)

    /**
     * Het antwoord van de server is het meest recent — tot de volgende pagina een
     * nieuwer getal meebrengt. Zonder dit bleef een teller van tien minuten geleden
     * winnen van wat er sindsdien is binnengekomen.
     */
    watch(() => page.props.nav?.unread_notifications, () => { server_unread.value = null })

    async function load(name = filter.value) {
        filter.value = name
        loading.value = true

        try {
            const { data } = await axios.get('/usernotifications/feed', { params: FILTERS[name] ?? {} })
            items.value = data.notifications.data
            total.value = data.notifications.total ?? data.notifications.data.length
            server_unread.value = data.unread_count
        } catch (error) {
            console.error('Kon meldingen niet ophalen:', error)
        } finally {
            loading.value = false
        }
    }

    /**
     * Openen haalt altijd opnieuw op. Dat is juist waarvoor het belletje bestaat:
     * zien wat er sinds daarnet is binnengekomen. De oude lijst blijft ondertussen
     * staan, dus het knippert niet — hij wordt pas vervangen als er iets terug is.
     */
    async function open() {
        await load()
    }

    async function acknowledge(notification) {
        const read = notification.read_at !== null
        const url = '/usernotifications/' + notification.id + '/read'

        try {
            const { data } = read ? await axios.delete(url) : await axios.patch(url)
            const index = list.value.findIndex((item) => item.id === notification.id)
            if (index !== -1) list.value[index] = data.notification
            server_unread.value = data.unread_count
        } catch (error) {
            console.error('Kon melding niet bijwerken:', error)
        }
    }

    function acknowledgeAll() {
        return acknowledgeMany('/usernotifications/read-all', {}, () => true)
    }

    function acknowledgeSelected(ids) {
        return acknowledgeMany('/usernotifications/read-selected', { ids }, (item) => ids.includes(item.id))
    }

    /** Zegt of het gelukt is, zodat een selectie die niet doorkwam blijft staan. */
    async function acknowledgeMany(url, payload, appliesTo) {
        try {
            const { data } = await axios.post(url, payload)
            const now = new Date().toISOString()
            list.value = list.value.map((item) => (appliesTo(item) ? { ...item, read_at: item.read_at ?? now } : item))
            server_unread.value = data.unread_count

            return true
        } catch (error) {
            console.error('Kon meldingen niet markeren:', error)

            return false
        }
    }

    /**
     * Aanklikken doet allebei: de melding is gezien én je gaat erheen. Openen
     * zonder wegstrepen zou betekenen dat je hem daarna nog een keer moet
     * opruimen.
     */
    async function follow(notification) {
        if (!notification.read_at) await acknowledge(notification)
        if (notification.url) router.visit(notification.url)
    }

    return { items, total, loading, filter, unreadCount, load, open, acknowledge, acknowledgeAll, acknowledgeSelected, follow }
}
