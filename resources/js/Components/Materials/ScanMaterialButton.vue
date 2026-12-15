<template>
    <button type="button" @click="open = true"
        class="inline-flex items-center justify-center shrink-0 size-9 rounded-md border border-lavoro-blue text-lavoro-blue hover:bg-lavoro-blue hover:text-white transition-colors"
        v-tooltip="'Artikelcode scannen'" aria-label="Artikelcode scannen">
        <ScanBarcodeIcon class="size-5" />
    </button>

    <BarcodeScanner v-model:open="open" title="Materiaal scannen" :message="message" @detected="lookUp">
        <Transition v-bind="fadeUp">
            <div v-if="candidates.length" class="flex flex-col gap-2">
                <button v-for="material in candidates" :key="material.id" type="button" @click="pick(material)"
                    class="w-full text-left px-3 py-2 rounded-md border border-gray-200 dark:border-slate-600 hover:border-lavoro-blue hover:bg-lavoro-blue/5 transition-colors">
                    <span class="block text-sm text-gray-900 dark:text-slate-100">{{ material.name }}</span>
                    <span class="block text-xs text-gray-500 dark:text-slate-400">{{ material.matched_on }}</span>
                </button>
            </div>
        </Transition>
    </BarcodeScanner>
</template>

<script setup>
import { ref, watch } from 'vue'
import axios from 'axios'
import { ScanBarcode as ScanBarcodeIcon } from '@lucide/vue'
import BarcodeScanner from '@/Components/UI/BarcodeScanner.vue'
import { fadeUp } from '@/Utilities/transitions.js'
import { isOnline } from '@/Composables/useNetworkStatus.js'
import { findMaterialsByCode, syncMaterials } from '@/Offline/materials.js'

/**
 * Finds a material by scanning its barcode or QR code: the code is looked up as our own
 * article code, the manufacturer's code and every supplier's article number. One hit is
 * picked at once; several are shown to tap.
 *
 * It looks in the material list on the phone first, which needs no internet. Only when
 * that finds nothing, or the list was never downloaded on this phone, is the server
 * asked: a material made a minute ago may not be on the phone yet.
 */
const emit = defineEmits(['picked'])

const open = ref(false)
const message = ref('')
const candidates = ref([])

let lookupCount = 0

/** A lookup still under way when the scanner closes picks nothing; the next opening starts empty. */
watch(open, (opened) => {
    lookupCount++
    if (!opened) return

    message.value = ''
    candidates.value = []
    syncMaterials()
})

async function lookUp(code) {
    const mine = ++lookupCount
    candidates.value = []

    const on_phone = await findMaterialsByCode(code)
    if (mine !== lookupCount) {
        return
    }

    if (on_phone?.length) {
        show(code, on_phone)
        return
    }

    message.value = 'Zoeken naar ' + code + '…'
    const from_server = await searchServer(code)
    if (mine !== lookupCount) {
        return
    }

    if (from_server === 'offline') {
        message.value = on_phone === null
            ? 'Geen verbinding, en de materiaallijst staat nog niet op dit toestel. Probeer het als je weer verbinding hebt.'
            : 'Geen materiaal met code ' + code + ' op dit toestel. Zonder verbinding kan Lavoro niet verder zoeken.'
    } else if (from_server === null) {
        message.value = 'Zoeken lukt nu niet. Probeer het opnieuw.'
    } else {
        show(code, from_server)
    }
}

function show(code, found) {
    if (found.length === 0) {
        message.value = 'Geen materiaal met code ' + code + '.'
    } else if (found.length === 1) {
        pick(found[0])
    } else {
        message.value = found.length + ' materialen met code ' + code + '. Tik op het juiste.'
        candidates.value = found
    }
}

/** The server's answer, 'offline' when it cannot be reached, or null when it refused. */
async function searchServer(code) {
    if (!isOnline()) {
        return 'offline'
    }

    try {
        const { data } = await axios.get('/combo/materials/code', { params: { code } })

        return data
    } catch (error) {
        return error.response ? null : 'offline'
    }
}

function pick(material) {
    emit('picked', material)
    open.value = false
}
</script>
