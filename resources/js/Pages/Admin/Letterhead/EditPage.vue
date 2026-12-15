<template>
    <div class="p-6">
        <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold text-gray-900 dark:text-white">Briefpapier</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400">{{ COPY[kind].intro }}</p>
            </div>
            <div class="flex items-center gap-3">
                <SegmentedToggle :model-value="kind" :options="kinds" @update:model-value="switchKind" />
                <span v-if="form.isDirty" class="text-sm text-gray-500 dark:text-slate-400">Niet opgeslagen</span>
                <button type="button" :class="SECONDARY" :disabled="previewing" @click="openPreview">
                    <Eye class="size-4" /> Voorbeeld
                </button>
                <button type="button" :disabled="form.processing || !form.isDirty" @click="save"
                    class="rounded-md bg-lavoro-blue px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">
                    Opslaan
                </button>
            </div>
        </header>

        <PageNotice v-if="!designed" :icon="Info" title="Nog niet ontworpen"
            :text="`Tot je opslaat, zien ${COPY[kind].who} eruit zoals altijd. Dit is een startpunt dat daar zo dicht mogelijk bij komt; met Voorbeeld zie je vooraf hoe het wordt.`" />

        <div class="flex flex-col gap-6 xl:flex-row xl:items-start">
            <div class="min-w-0 flex-1 overflow-x-auto rounded-xl bg-gray-100 py-8 ring-1 ring-gray-200 dark:bg-slate-800 dark:ring-slate-700"
                :class="isPdf ? 'px-4' : 'px-16'"
                @click="editor.select(null)">
                <div class="mx-auto bg-white shadow-sm" :class="isPdf ? 'rounded-sm' : 'rounded-lg'" :style="sheetStyle">
                    <template v-for="section in sections" :key="section">
                        <div v-if="section === 'footer' && isPdf" class="my-6 border-t border-dashed border-gray-200" />
                        <div class="relative" :style="sectionStyle(form.layout[section])">
                            <button type="button" class="absolute -left-14 top-2 rounded px-1.5 py-0.5 text-xs font-medium"
                                :class="editor.selectedId === form.layout[section].id ? 'bg-lavoro-blue text-white' : 'text-gray-500 hover:bg-white'"
                                @click.stop="editor.toggle(form.layout[section].id)">
                                {{ SECTIONS[section] }}
                            </button>
                            <LayoutNode :node="form.layout[section]" :path="'layout.' + section" />
                        </div>
                        <div v-if="section === 'header'" class="border-y border-dashed border-gray-200 px-8 text-center text-sm text-gray-400"
                            :class="isPdf ? 'my-6 py-32' : 'py-10'">
                            {{ COPY[kind].body }}
                        </div>
                    </template>
                </div>
            </div>

            <aside class="w-full shrink-0 space-y-4 xl:w-80">
                <section :class="PANEL">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-slate-100">Toevoegen</h2>
                    <p :class="HINT">Sleep naar {{ partsInASentence }}: tussen twee elementen, of naast een element om ze naast elkaar te zetten.</p>
                    <div v-for="(palette, heading) in PALETTE" :key="heading" class="space-y-1.5">
                        <h3 class="text-xs font-medium uppercase tracking-wide text-gray-400">{{ heading }}</h3>
                        <div class="grid grid-cols-3 gap-2">
                            <div v-for="item in palette" :key="item.type" draggable="true"
                                class="flex cursor-grab flex-col items-center gap-1 rounded-md border border-gray-200 px-2 py-3 text-xs font-medium text-gray-700 hover:border-lavoro-blue hover:text-lavoro-blue dark:border-slate-700 dark:text-slate-300"
                                @dragstart="editor.startDrag($event, { kind: 'new', type: item.type })" @dragend="editor.endDrag()">
                                <component :is="item.icon" class="size-5" />
                                {{ item.label }}
                            </div>
                        </div>
                    </div>
                </section>

                <NodeInspector v-if="selected" :key="selected.node.id" :node="selected.node" :parent="selected.parent" :section="selected.section" />
                <p v-else :class="HINT" class="px-1">Klik op een element, of op {{ partNames }}, om het in te stellen.</p>
                <p v-for="message in generalErrors" :key="message" class="px-1 text-xs text-red-600 dark:text-red-400">{{ message }}</p>
            </aside>
        </div>

        <ModalDialog v-model:open="preview.open" title="Voorbeeld" max-width-class="sm:max-w-4xl">
            <iframe v-if="preview.url" :src="preview.url" v-bind="isPdf ? {} : { sandbox: 'allow-same-origin' }"
                title="Voorbeeld" class="h-[75vh] w-full rounded border border-gray-200 dark:border-slate-700" />
        </ModalDialog>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, reactive, ref, toRaw } from 'vue'
import axios from 'axios'
import { router, useForm } from '@inertiajs/vue3'
import { Building2, Columns3, Eye, Group, Image, Info, Minus, MoveVertical, Rows3, Table, TriangleAlert, Type } from '@lucide/vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue'
import PageNotice from '@/Components/UI/PageNotice.vue'
import LayoutNode from '@/Components/Letterhead/LayoutNode.vue'
import NodeInspector from '@/Components/Letterhead/NodeInspector.vue'
import { HINT, PANEL, SECONDARY } from '@/Components/Letterhead/styles'
import { provideLetterheadEditor } from '@/Composables/useLetterheadEditor'
import { BLOCK_LABELS, GROUP_LABELS, SECTIONS, SECTIONS_IN_A_SENTENCE, locate, sectionsOf } from '@/Utilities/letterhead'
import { showError } from '@/Utilities/notification.js'

const props = defineProps({
    kind: { type: String, required: true },
    kinds: { type: Array, required: true },
    width: { type: Number, required: true },
    /** The PDF's page: margins in mm (top, right, bottom, left); null for mails. */
    paper: { type: Object, default: null },
    /** Whether a letterhead of this kind was ever saved; until then the documents look as they always did. */
    designed: { type: Boolean, required: true },
    layout: { type: Object, required: true },
    images: { type: Array, required: true },
    placeholders: { type: Array, required: true },
    values: { type: Object, required: true },
    logoUrl: { type: String, default: null },
})

const COPY = {
    email: {
        intro: 'De kop en de voet van elke e-mail aan een klant: afspraakbevestigingen, werkbonnen, keuringen en offertes.',
        body: 'Hier komt de tekst van de e-mail zelf',
        who: 'de e-mails',
    },
    serviceorder: {
        intro: 'De kop bovenaan, het slot onder de inhoud en de voet onderaan elke pagina van de werkbon als PDF, met de gegevens van de werkbon als plaatshouders.',
        body: 'Hier komen de uitvoerders, het werk, de materialen en de foto’s',
        who: 'de werkbonnen',
    },
    quote: {
        intro: 'De kop bovenaan, het slot onder de inhoud en de voet onderaan elke pagina van de offerte als PDF, met de gegevens van de offerte als plaatshouders.',
        body: 'Hier komen de titel, de regels, de prijzen en de afspraken',
        who: 'de offertes',
    },
    servicejob: {
        intro: 'De kop bovenaan, het slot onder de inhoud (zoals de waarschuwing na een brand) en de voet onderaan elke pagina van de keuring als PDF, met de gegevens van de keuring als plaatshouders.',
        body: 'Hier komen de keurpunten en de uitkomst',
        who: 'de keuringen',
    },
}

/** A4 at 96 dots per inch, with the margins this PDF has, so what fits here fits on paper. */
const A4_WIDTH_MM = 210
const PIXELS_PER_MM = 96 / 25.4

const PALETTE = {
    Blokken: [
        { type: 'text', label: BLOCK_LABELS.text, icon: Type },
        { type: 'logo', label: BLOCK_LABELS.logo, icon: Building2 },
        { type: 'image', label: BLOCK_LABELS.image, icon: Image },
        { type: 'divider', label: BLOCK_LABELS.divider, icon: Minus },
        { type: 'spacer', label: BLOCK_LABELS.spacer, icon: MoveVertical },
        { type: 'table', label: BLOCK_LABELS.table, icon: Table },
        { type: 'notice', label: BLOCK_LABELS.notice, icon: TriangleAlert },
    ],
    Indeling: [
        { type: 'group', label: GROUP_LABELS.group, icon: Group },
        { type: 'row', label: GROUP_LABELS.row, icon: Columns3 },
        { type: 'column', label: GROUP_LABELS.column, icon: Rows3 },
    ],
}

const form = useForm({ layout: structuredClone(toRaw(props.layout)) })

const editor = provideLetterheadEditor(form.layout, {
    images: reactive(Object.fromEntries(props.images.map(image => [image.id, image]))),
    values: props.values,
    placeholders: props.placeholders,
    logoUrl: props.logoUrl,
    errors: () => form.errors,
})

const isPdf = computed(() => props.kind !== 'email')
const sections = sectionsOf(form.layout)

/** The parts as a choice: "Kop, Slot of Voet" on the buttons, "de kop, het slot of de voet" in a sentence. */
const either = names => names.slice(0, -1).join(', ') + ' of ' + names.at(-1)
const partNames = either(sections.map(section => SECTIONS[section]))
const partsInASentence = either(sections.map(section => SECTIONS_IN_A_SENTENCE[section]))

const sheetStyle = computed(() => {
    if (!isPdf.value) return { width: props.width + 'px' }
    const [top, right, bottom, left] = props.paper.margins.map(mm => Math.round(mm * PIXELS_PER_MM) + 'px')
    return { width: Math.round(A4_WIDTH_MM * PIXELS_PER_MM) + 'px', padding: `${top} ${right} ${bottom} ${left}` }
})

const selected = computed(() => editor.selectedId && locate(form.layout, editor.selectedId))

/** The header and footer set the text for everything in them, as the mail does. */
const sectionStyle = root => ({ color: root.color, fontSize: root.font_size + 'px', fontFamily: 'Arial, Helvetica, sans-serif', lineHeight: 1.5 })

/** Messages that belong to no element on the screen. */
const generalErrors = computed(() => Object.entries(form.errors)
    .filter(([key]) => !locatable(key))
    .map(([, message]) => message))

const locatable = key => /^layout\.(header|closing|footer)(\.children\.\d+)*\./.test(key)

function save() {
    form.put(`/letterheads/${props.kind}`, { preserveScroll: true })
}

function switchKind(kind) {
    if (form.isDirty && !confirm('Je wijzigingen zijn nog niet opgeslagen. Toch wisselen?')) return
    router.visit(`/letterheads/${kind}`)
}

const previewing = ref(false)
const preview = reactive({ open: false, url: null })

/** The server makes the real thing, a mail or a PDF, and it is shown as it comes. */
async function openPreview() {
    previewing.value = true
    form.clearErrors()
    try {
        const { data } = await axios.post(`/letterheads/${props.kind}/preview`, { layout: form.layout }, { responseType: 'blob' })
        if (preview.url) URL.revokeObjectURL(preview.url)
        preview.url = URL.createObjectURL(data)
        preview.open = true
    } catch (e) {
        if (e.response?.status === 422) {
            const { errors } = JSON.parse(await e.response.data.text())
            form.setError(Object.fromEntries(Object.entries(errors).map(([key, messages]) => [key, messages[0]])))
        } else {
            showError('Kon het voorbeeld niet maken')
        }
    } finally {
        previewing.value = false
    }
}

onBeforeUnmount(() => preview.url && URL.revokeObjectURL(preview.url))
</script>
