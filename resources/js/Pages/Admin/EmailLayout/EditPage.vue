<template>
    <div class="p-6">
        <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-semibold text-gray-900 dark:text-white">Opmaak e-mails</h1>
                <p class="text-sm text-gray-500 dark:text-slate-400">
                    De kop en de voet van elke e-mail aan een klant: afspraakbevestigingen, werkbonnen, keuringen en offertes.
                </p>
            </div>
            <div class="flex items-center gap-3">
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

        <div class="flex flex-col gap-6 xl:flex-row xl:items-start">
            <div class="min-w-0 flex-1 overflow-x-auto rounded-xl bg-gray-100 px-16 py-8 ring-1 ring-gray-200 dark:bg-slate-800 dark:ring-slate-700"
                @click="editor.select(null)">
                <div class="mx-auto w-[600px] rounded-lg bg-white shadow-sm">
                    <template v-for="(label, section) in SECTIONS" :key="section">
                        <div v-if="section === 'footer'" class="border-y border-dashed border-gray-200 px-8 py-10 text-center text-sm text-gray-400">
                            Hier komt de tekst van de e-mail zelf
                        </div>
                        <div class="relative" :style="sectionStyle(form.layout[section])">
                            <button type="button" class="absolute -left-14 top-2 rounded px-1.5 py-0.5 text-xs font-medium"
                                :class="editor.selectedId === form.layout[section].id ? 'bg-lavoro-blue text-white' : 'text-gray-500 hover:bg-white'"
                                @click.stop="editor.toggle(form.layout[section].id)">
                                {{ label }}
                            </button>
                            <LayoutNode :node="form.layout[section]" :path="'layout.' + section" />
                        </div>
                    </template>
                </div>
            </div>

            <aside class="w-full shrink-0 space-y-4 xl:w-80">
                <section :class="PANEL">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-slate-100">Toevoegen</h2>
                    <p :class="HINT">Sleep naar de kop of de voet: tussen twee elementen, of naast een element om ze naast elkaar te zetten.</p>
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
                <p v-else :class="HINT" class="px-1">Klik op een element, of op Kop of Voet, om het in te stellen.</p>
                <p v-for="message in generalErrors" :key="message" class="px-1 text-xs text-red-600 dark:text-red-400">{{ message }}</p>
            </aside>
        </div>

        <ModalDialog v-model:open="preview.open" title="Voorbeeld" max-width-class="sm:max-w-3xl">
            <iframe :srcdoc="preview.html" sandbox="allow-same-origin" title="Voorbeeld van een e-mail"
                class="h-[70vh] w-full rounded border border-gray-200 dark:border-slate-700" />
        </ModalDialog>
    </div>
</template>

<script setup>
import { computed, reactive, ref, toRaw } from 'vue'
import axios from 'axios'
import { useForm, usePage } from '@inertiajs/vue3'
import { Building2, Columns3, Eye, Group, Image, Minus, MoveVertical, Rows3, Type } from '@lucide/vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'
import LayoutNode from '@/Components/EmailLayout/LayoutNode.vue'
import NodeInspector from '@/Components/EmailLayout/NodeInspector.vue'
import { HINT, PANEL, SECONDARY } from '@/Components/EmailLayout/styles'
import { provideEmailLayoutEditor } from '@/Composables/useEmailLayoutEditor'
import { BLOCK_LABELS, GROUP_LABELS, SECTIONS, locate } from '@/Utilities/emailLayout'

const props = defineProps({
    layout: { type: Object, required: true },
    images: { type: Array, required: true },
    placeholders: { type: Array, required: true },
    values: { type: Object, required: true },
    logoUrl: { type: String, default: null },
})

const PALETTE = {
    Blokken: [
        { type: 'text', label: BLOCK_LABELS.text, icon: Type },
        { type: 'logo', label: BLOCK_LABELS.logo, icon: Building2 },
        { type: 'image', label: BLOCK_LABELS.image, icon: Image },
        { type: 'divider', label: BLOCK_LABELS.divider, icon: Minus },
        { type: 'spacer', label: BLOCK_LABELS.spacer, icon: MoveVertical },
    ],
    Indeling: [
        { type: 'group', label: GROUP_LABELS.group, icon: Group },
        { type: 'row', label: GROUP_LABELS.row, icon: Columns3 },
        { type: 'column', label: GROUP_LABELS.column, icon: Rows3 },
    ],
}

const page = usePage()
const form = useForm({ layout: structuredClone(toRaw(props.layout)) })

const editor = provideEmailLayoutEditor(form.layout, {
    images: reactive(Object.fromEntries(props.images.map(image => [image.id, image]))),
    values: props.values,
    placeholders: props.placeholders,
    logoUrl: props.logoUrl,
    errors: () => form.errors,
})

const selected = computed(() => editor.selectedId && locate(form.layout, editor.selectedId))

/** The header and footer set the text for everything in them, as the mail does. */
const sectionStyle = root => ({ color: root.color, fontSize: root.font_size + 'px', fontFamily: 'Arial, Helvetica, sans-serif', lineHeight: 1.5 })

/** Messages that belong to no element on the screen. */
const generalErrors = computed(() => Object.entries(form.errors)
    .filter(([key]) => !locatable(key))
    .map(([, message]) => message))

const locatable = key => /^layout\.(header|footer)(\.children\.\d+)*\./.test(key)

function save() {
    form.put('/email-layout', { preserveScroll: true })
}

const previewing = ref(false)
const preview = reactive({ open: false, html: '' })

async function openPreview() {
    previewing.value = true
    form.clearErrors()
    try {
        const { data } = await axios.post('/email-layout/preview', { layout: form.layout })
        preview.html = data.html
        preview.open = true
    } catch (e) {
        if (e.response?.status === 422) {
            form.setError(Object.fromEntries(Object.entries(e.response.data.errors).map(([key, messages]) => [key, messages[0]])))
        } else {
            page.props.flash.error = 'Kon het voorbeeld niet maken'
        }
    } finally {
        previewing.value = false
    }
}
</script>
