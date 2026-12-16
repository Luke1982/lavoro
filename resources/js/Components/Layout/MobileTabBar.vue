<template>
    <div class="lg:hidden">
        <!-- De achtergrond dimt zodat de knoppen die opkomen het enige zijn wat telt. -->
        <Transition enter-active-class="transition-opacity duration-200 ease-out" enter-from-class="opacity-0"
            enter-to-class="opacity-100" leave-active-class="transition-opacity duration-150 ease-in"
            leave-from-class="opacity-100" leave-to-class="opacity-0">
            <div v-if="creating" class="fixed inset-0 z-40 bg-slate-950/75" @click="creating = false">
            </div>
        </Transition>

        <!--
            De keuzes stijgen op vanaf de knop, één voor één en met de laatste
            bovenaan: van onder naar boven gelezen staat wat het dichtst bij je
            duim zit ook het dichtst bij de knop die je net indrukte.

            Ze schieten iets voorbij hun plek en veren terug, en draaien
            onderweg recht. Bij het weggaan wippen ze eerst een tikje omhoog, als
            aanloop, en duiken dan de balk weer in.
        -->
        <TransitionGroup tag="ul" class="fixed inset-x-0 bottom-28 z-[45] h-0"
            enter-active-class="transition-[translate,scale,rotate,opacity] will-change-[translate,scale,rotate,opacity] duration-500 ease-[cubic-bezier(0.34,1.9,0.64,1)] motion-reduce:transition-none"
            enter-from-class="translate-y-[26rem] scale-50 -rotate-12 opacity-0"
            leave-active-class="transition-[translate,scale,rotate,opacity] will-change-[translate,scale,rotate,opacity] duration-300 ease-[cubic-bezier(0.6,-0.28,0.735,0.045)] motion-reduce:transition-none"
            leave-to-class="translate-y-[26rem] scale-50 rotate-12 opacity-0">
            <!--
                Tussen de donkere laag en de balk in: ze schuiven onder de balk
                vandaan het scherm in, alsof ze eronder lagen te wachten.

                Elk item staat op een vaste plek boven de knop in plaats van in een
                rij die meegroeit. Anders schuift de hele stapel op zodra er een
                bijkomt, en dat schokkerige opschuiven is wat je ziet flikkeren.

                Die plek is de hele breedte van het scherm, dus alleen de knop
                zelf vangt een tik: naast de knop raak je de donkere laag, en
                die sluit de keuzes.
            -->
            <li v-for="(action, index) in (creating ? visibleActions : [])" :key="action.id"
                class="pointer-events-none absolute inset-x-0 flex justify-center" :style="{
                    bottom: ((visibleActions.length - 1 - index) * 3.75) + 'rem',
                    transitionDelay: ((visibleActions.length - 1 - index) * 60) + 'ms',
                }">
                <button type="button" @click="start(action)"
                    class="pointer-events-auto flex items-center gap-x-3 rounded-full bg-sidebar-card py-2.5 pr-5 pl-2.5 shadow-lg ring-1 ring-sidebar-border">
                    <span class="flex size-9 items-center justify-center rounded-full bg-lavoro-blue text-white">
                        <component :is="navIcon(action.icon)" class="size-5" />
                    </span>
                    <span class="text-sm font-semibold text-sidebar-text">{{ action.label }}</span>
                </button>
            </li>
        </TransitionGroup>

        <!--
            Een zwevende kaart en geen strook tegen de onderrand: zo staat het in
            het ontwerp, met ruimte eronder voor de streep van het toestel.

            Leg hem opzij en hij gaat het scherm uit. Zodra de beweging zijwaarts
            blijkt zit de balk aan de vinger vast: hij loopt precies mee, alleen
            over de breedte, zodat het aanvoelt alsof je hem echt wegschuift.

            touch-pan-y laat het verticaal scrollen aan de browser en houdt de
            zijwaartse beweging hier, anders neemt de een de ander over.
        -->
        <nav ref="navEl"
            class="fixed inset-x-0 bottom-0 z-50 touch-pan-y px-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"
            :class="[tuckClass, dragging ? '' : 'transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]', tucked ? 'pointer-events-none' : '']"
            :style="dragStyle" :inert="tucked !== null" aria-label="Hoofdnavigatie" @pointerdown="onPointerDown"
            @pointermove="onPointerMove" @pointerup="onPointerUp" @pointercancel="onPointerUp"
            @click.capture="onClickCapture">
            <ul data-tour="app.tabbar" class="flex items-end justify-around rounded-2xl bg-sidebar-card px-2 pt-2 pb-2 shadow-[0_8px_30px_rgba(2,6,23,0.45)] ring-1 ring-sidebar-border">
                <li v-for="tab in shownTabs" :key="tab.id" class="flex-1">
                    <!-- De grote knop steekt boven de kaart uit, met zijn naam eronder. -->
                    <button v-if="tab.variant === 'fab'" type="button" data-tour="app.tabbar.create"
                        :aria-expanded="onlyScanner ? null : creating"
                        :class="[TAB_CLASS, 'text-lavoro-blue dark:text-blue-400']" @click="pressFab">
                        <!--
                            Het kruisje draait en niet de cirkel: een gedraaide
                            cirkel draait zijn schaduw mee en meet hoger, en dan
                            schuift wat boven de balk zweeft mee omhoog.
                        -->
                        <span ref="fabEls"
                            class="-mt-8 flex size-14 items-center justify-center rounded-full bg-lavoro-blue text-white shadow-lg">
                            <component :is="onlyScanner ? ScanBarcode : Plus"
                                class="size-7 transition-transform duration-300 ease-[cubic-bezier(0.34,1.9,0.64,1)] motion-reduce:transition-none"
                                :class="creating ? 'rotate-[135deg]' : ''" />
                        </span>
                        <span class="text-[11px] leading-none">{{ onlyScanner ? 'Scannen' : tab.label }}</span>
                    </button>

                    <!--
                        Een tabblad is een link naar een pagina, of een knop die
                        iets op deze pagina opent: het menu of het bakje. Ze zien
                        er hetzelfde uit en tonen allebei een getal als dat er is.
                    -->
                    <component v-else :is="tab.href ? Link : 'button'" :href="tab.href"
                        :type="tab.href ? null : 'button'" :aria-expanded="tab.href ? null : tab.active"
                        :data-tray-dock="tab.action === 'tray' ? '' : null"
                        :data-tab="tab.id"
                        :class="[TAB_CLASS, tab.active ? 'text-lavoro-blue dark:text-blue-400' : 'text-sidebar-muted']"
                        @click="tab.action && act(tab.action)">
                        <span class="relative flex">
                            <component :is="navIcon(tab.icon)" class="size-6" />
                            <span v-if="tab.badgeValue"
                                class="absolute -top-1.5 -right-2 flex min-w-4 items-center justify-center rounded-full bg-lavoro-blue px-1 text-[10px] font-semibold text-white">
                                {{ tab.badgeValue > 99 ? '99+' : tab.badgeValue }}
                            </span>
                        </span>
                        <span class="text-[11px] leading-none">{{ tab.label }}</span>
                    </component>
                </li>
            </ul>
        </nav>

        <!--
            Het lipje aan de kant waar de balk heen ging. Het staat tegen de rand
            en is rond aan de kant van het scherm, zodat het eruitziet als iets dat
            half buiten beeld ligt en teruggetrokken kan worden.
        -->
        <Transition enter-active-class="transition duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] delay-150"
            :enter-from-class="tucked === 'left' ? '-translate-x-full opacity-0' : 'translate-x-full opacity-0'"
            enter-to-class="translate-x-0 opacity-100" leave-active-class="transition duration-150 ease-in"
            leave-from-class="translate-x-0 opacity-100"
            :leave-to-class="tucked === 'left' ? '-translate-x-full opacity-0' : 'translate-x-full opacity-0'">
            <button v-if="tucked" ref="handleEl" type="button" aria-label="Menubalk terughalen" @click="tucked = null"
                class="fixed bottom-[max(1.25rem,env(safe-area-inset-bottom))] z-50 flex h-12 w-9 items-center justify-center bg-sidebar-card text-sidebar-muted shadow-[0_8px_30px_rgba(2,6,23,0.45)] ring-1 ring-sidebar-border"
                :class="tucked === 'left' ? 'left-0 rounded-r-2xl' : 'right-0 rounded-l-2xl'">
                <component :is="tucked === 'left' ? ChevronRight : ChevronLeft" class="size-5" />
            </button>
        </Transition>

        <CreateDrawer v-model="drawerOpen" :action="drawerAction" />
        <VanScanner v-model:open="scanning" />
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { ChevronLeft, ChevronRight, Plus, ScanBarcode } from '@lucide/vue'
import CreateDrawer from '@/Components/Layout/CreateDrawer.vue'
import VanScanner from '@/Components/Vehicles/VanScanner.vue'
import { navIcon } from '@/Navigation/icons.js'
import { useMenu } from '@/Composables/useMenu.js'
import { useTabBar } from '@/Composables/useTabBar.js'
import { useSwipe } from '@/Composables/useSwipe.js'
import { useTray } from '@/Composables/useTray.js'
import { useTour } from '@/Composables/useTour'

/**
 * De balk onderaan op een telefoon. Welke knoppen erin staan en wat de grote
 * knop opent komt uit menu.json, net als de rest van het menu.
 */
const props = defineProps({
    /** Het menu zelf staat elders open; de balk laat alleen zien dát het openstaat. */
    menuOpen: { type: Boolean, default: false },
})

const emit = defineEmits(['menu'])

/** The tabs the rondleiding door Lavoro points at, found by their id in menu.json. */
const tabElement = (id) => navEl.value?.querySelector('[data-tab="' + id + '"]')

useTour('lavoro', {}, {
    spots: {
        'app.tabbar.menu': () => tabElement('menu'),
        'app.tray': () => tabElement('bakje'),
        'app.profile': () => tabElement('profiel'),
    },
})

/**
 * Elk tabblad is dezelfde kolom, wat het ook voor element is. Een anchor lijnt
 * zijn tekst links uit en een button in het midden, dus zonder dit staat het ene
 * woord onder zijn pictogram en het andere er scheef naast.
 */
const TAB_CLASS = 'flex w-full flex-col items-center gap-y-1 py-2'

const { mobileTabs: tabs, fabActions: visibleActions } = useMenu()
const { state: tray } = useTray()

/**
 * Een knop die iets op de pagina opent is actief zolang dat openstaat. Het
 * bakje telt wat erop ligt, zoals meldingen hun ongelezen berichten tellen.
 */
const shownTabs = computed(() => tabs.value.map((tab) => ({
    ...tab,
    active: { menu: props.menuOpen, tray: tray.open }[tab.action] ?? tab.active,
    badgeValue: tab.action === 'tray' ? tray.items.length : tab.badgeValue,
})))

/** Wat een knop in de balk doet die geen pagina opent. */
const act = (action) => {
    if (action === 'menu') emit('menu')
    if (action === 'tray') tray.open = !tray.open
}

const creating = ref(false)
const drawerOpen = ref(false)
const drawerAction = ref(null)
const scanning = ref(false)
const page = usePage()

/**
 * Wie alleen mag scannen (een voertuig rijdt en verder niets aanmaakt), krijgt
 * de scanner op de grote knop zelf, in plaats van een waaier met één keuze.
 */
const onlyScanner = computed(() => visibleActions.value.length === 1 && visibleActions.value[0].action === 'scan')

const pressFab = () => {
    if (onlyScanner.value) scanning.value = true
    else creating.value = !creating.value
}

/** De keuze sluit de waaier en opent de la voor dat soort record, of de scanner. */
const start = (action) => {
    creating.value = false
    if (action.action === 'scan') {
        scanning.value = true
        return
    }
    drawerAction.value = action
    drawerOpen.value = true
}

/** Wie ergens heen gaat, is klaar met kiezen. */
watch(() => page.url, () => { creating.value = false })

/**
 * De balk opzij vegen.
 *
 * Waar hij ligt staat in useTabBar en niet hier: een knop die onderin zweeft,
 * zoals het afronden van een werkbon, schuift mee de vrijgekomen ruimte in.
 *
 * De richting wordt onthouden en niet alleen het feit dat hij weg is, want het
 * lipje hoort te staan waar je hem heen duwde.
 */
const { tucked, clearance, handleWidth } = useTabBar()

const navEl = ref(null)
const handleEl = ref(null)
/** De grote knop steekt boven de balk uit. Hij staat in de lus van tabbladen, dus Vue geeft hem als lijst. */
const fabEls = ref([])

const { dragging, dragStyle, onPointerDown, onPointerMove, onPointerUp, onClickCapture } = useSwipe(navEl, (side) => {
    tucked.value = side
    creating.value = false
})

/**
 * Hoe hoog de balk boven zijn eigen onderlijn uitsteekt, tot de top van de
 * grote knop gemeten. De onderlijn is de marge voor de streep van het toestel;
 * wat erboven zweeft staat op dezelfde lijn en schuift precies zoveel omhoog.
 * Opzij geveegd telt alleen het lipje nog, dus wat zweeft zakt mee naar
 * beneden. Verborgen, zoals op een computer, is dat niets.
 */
function measure() {
    const nav = navEl.value
    const reaching = tucked.value ? [handleEl.value] : [nav, ...fabEls.value]

    handleWidth.value = tucked.value ? (handleEl.value?.offsetWidth ?? 0) : 0

    if (!nav || nav.getClientRects().length === 0 || !reaching.every(Boolean)) {
        clearance.value = 0
        return
    }

    const top = Math.min(...reaching.map(element => element.getBoundingClientRect().top))

    const baseline = parseFloat(getComputedStyle(nav).paddingBottom) || 0

    clearance.value = Math.max(0, Math.round(window.innerHeight - baseline - top))
}

let resize_observer = null

watch(tucked, measure, { flush: 'post' })

onMounted(() => {
    measure()
    window.addEventListener('resize', measure)

    if (typeof ResizeObserver !== 'undefined' && navEl.value) {
        resize_observer = new ResizeObserver(measure)
        resize_observer.observe(navEl.value)
    }
})

onBeforeUnmount(() => {
    window.removeEventListener('resize', measure)
    resize_observer?.disconnect()
    clearance.value = 0
    handleWidth.value = 0
})

const tuckClass = computed(() => {
    if (dragging.value) return ''
    if (tucked.value === 'left') return '-translate-x-[110%]'
    if (tucked.value === 'right') return 'translate-x-[110%]'

    return 'translate-x-0'
})
</script>
