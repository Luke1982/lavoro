import { onBeforeUnmount, onMounted, watch } from 'vue'
import { useBottomBars } from '@/Composables/useBottomBars.js'

/** Room between a column and the edge of the screen it sticks to. */
const GAP = 16

/** Below this the columns stand under each other and nothing sticks. */
const SIDE_BY_SIDE = '(min-width: 768px)'

/**
 * De kortste van twee kolommen naast elkaar loopt mee met de richting waarin
 * je scrolt. Naar beneden schuift hij mee tot zijn onderkant in beeld is en
 * blijft dan onderaan staan; terug naar boven laat hij los, schuift mee tot
 * zijn bovenkant weer in beeld is en blijft dan bovenaan staan. Past hij
 * helemaal op het scherm, dan staat hij gewoon bovenaan vast.
 *
 * Dat gaat met position: sticky en niet met een verschuiving per beweging, zodat
 * de browser het zelf vloeiend tekent. Alleen als de richting omdraait verandert
 * er iets: het lege blok boven de kolom wordt zo hoog als de kolom op dat moment
 * al opgeschoven is, en de kolom plakt voortaan aan de andere kant. Daardoor
 * springt hij niet. Een marge kan dat niet: die hoort bij de kolom zelf, en dan
 * mag hij er bij het plakken aan de bovenkant niet meer overheen. Elke kolom
 * heeft daarom een leeg blok direct voor zich, in dezelfde cel.
 *
 * De kolom telt niet mee bij het vasthouden van de scrollpositie, anders scrolt
 * de browser bij elke omslag een stuk terug. De bovenkant houdt rekening met de
 * balk bovenin op een tablet, de onderkant met de balken onderin.
 *
 * Een kolom die (nog) niet op de pagina staat telt niet mee; verschijnt hij
 * later, dan wordt hij vanaf dan gevolgd.
 *
 * @param {import('vue').Ref<HTMLElement|null>} first
 * @param {import('vue').Ref<HTMLElement|null>} second
 */
export function useStickyColumns(first, second) {
    const { floor } = useBottomBars()
    const sideBySide = window.matchMedia(SIDE_BY_SIDE)

    let column = null
    let neighbour = null
    let direction = 0
    let lastY = window.scrollY
    let observer = null

    const spacer = element => element.previousElementSibling

    const headerOffset = () =>
        parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--app-header-offset')) || 0

    const fits = () =>
        column.offsetHeight + headerOffset() + floor.value + GAP * 2 <= window.innerHeight

    function release() {
        if (column) {
            Object.assign(column.style, { position: '', top: '', bottom: '', overflowAnchor: '' })
            spacer(column).style.height = ''
        }

        column = neighbour = null
    }

    /** Stays put at the top: the whole column is on the screen. */
    function pinToTop() {
        spacer(column).style.height = ''
        Object.assign(column.style, { top: `calc(var(--app-header-offset, 0px) + ${GAP}px)`, bottom: 'auto' })
    }

    /** Moves along until its bottom is on the screen, then stays there. */
    function followDown() {
        Object.assign(column.style, {
            top: `${window.innerHeight - column.offsetHeight - floor.value - GAP}px`,
            bottom: 'auto',
        })
    }

    /** Moves along until its top is on the screen, then stays there. */
    function followUp() {
        Object.assign(column.style, {
            top: 'auto',
            bottom: `calc(${window.innerHeight - column.offsetHeight - GAP}px - var(--app-header-offset, 0px))`,
        })
    }

    /** Holds the column where it is now, then lets it stick on the side the page moves towards. */
    function settle() {
        if (!column) {
            return
        }

        if (fits()) {
            pinToTop()

            return
        }

        const room = neighbour.offsetHeight - column.offsetHeight
        const shifted = column.getBoundingClientRect().top - spacer(column).getBoundingClientRect().top

        spacer(column).style.height = `${Math.min(room, Math.max(0, shifted))}px`

        if (direction < 0) {
            followUp()
        } else {
            followDown()
        }
    }

    function choose() {
        const [a, b] = [first.value, second.value]

        if (!sideBySide.matches || !a?.offsetHeight || !b?.offsetHeight) {
            release()

            return
        }

        const [shorter, taller] = a.offsetHeight <= b.offsetHeight ? [a, b] : [b, a]

        if (shorter !== column) {
            release()
            column = shorter
            Object.assign(column.style, { position: 'sticky', overflowAnchor: 'none' })
        }

        neighbour = taller
        settle()
    }

    function onScroll() {
        const moved = Math.sign(window.scrollY - lastY)

        lastY = window.scrollY

        if (column && moved !== 0 && moved !== direction) {
            direction = moved
            settle()
        }
    }

    watch(floor, settle)

    onMounted(() => {
        observer = new ResizeObserver(choose)
        watch([first, second], (elements, previous = []) => {
            previous.forEach(element => element && observer.unobserve(element))
            elements.forEach(element => element && observer.observe(element))
            choose()
        }, { immediate: true, flush: 'post' })
        window.addEventListener('scroll', onScroll, { passive: true })
        window.addEventListener('resize', choose)
        sideBySide.addEventListener('change', choose)
    })

    onBeforeUnmount(() => {
        observer.disconnect()
        window.removeEventListener('scroll', onScroll)
        window.removeEventListener('resize', choose)
        sideBySide.removeEventListener('change', choose)
        release()
    })
}
