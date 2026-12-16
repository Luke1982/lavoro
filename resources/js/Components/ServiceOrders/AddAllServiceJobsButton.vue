<template>
    <button v-if="waiting.length" type="button" @click="confirming = true"
        class="inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700 sm:py-2"
        title="Allemaal keuren">
        <LayersIcon class="size-4" />
        <span class="hidden sm:inline">Allemaal keuren</span>
    </button>

    <ModalDialog v-model:open="confirming" title="Keuringen aanmaken?" max-width-class="sm:max-w-md">
        <p class="text-sm text-gray-600 dark:text-slate-300">
            {{ waiting.length === 1 ? 'Eén machine' : `${waiting.length} machines` }} van deze klant
            {{ waiting.length === 1 ? 'krijgt' : 'krijgen' }} een keuring op deze werkbon. Onderdelen krijgen er een
            gecombineerde keuring bij. Machines die al een keuring op deze werkbon hebben, slaan we over.
        </p>
        <template #footer>
            <div class="flex justify-end gap-3">
                <button type="button" class="text-sm text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-300" @click="confirming = false">
                    Annuleren
                </button>
                <button type="button" :disabled="sending" @click="create"
                    class="rounded-md bg-lavoro-blue px-4 py-1.5 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50">
                    Keuringen aanmaken
                </button>
            </div>
        </template>
    </ModalDialog>
</template>

<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { Layers as LayersIcon } from '@lucide/vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'

/**
 * Keuringen for every active machine of the werkbon's customer at once. The
 * button is there only while some of them still have no keuring on this
 * werkbon, and nothing happens before it is confirmed.
 */
const props = defineProps({
    serviceOrderId: { type: Number, required: true },
    /** The customer's machines with their parts, as the werkbon page has them. */
    assets: { type: Array, default: () => [] },
    /** Machines that already have a keuring on this werkbon. */
    presentAssetIds: { type: Array, default: () => [] },
})

const confirming = ref(false)
const sending = ref(false)

const waiting = computed(() => props.assets.filter(asset => !asset.parent_asset_id && asset.status === 'Actief'
    && !props.presentAssetIds.includes(asset.id)))

function create() {
    sending.value = true
    router.post(`/serviceorders/${props.serviceOrderId}/servicejobs`, { location_id: null }, {
        preserveScroll: true,
        onFinish: () => {
            sending.value = false
            confirming.value = false
        },
    })
}
</script>
