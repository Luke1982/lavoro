<template>
    <BoxComponent>
        <SectionHeader :icon="BuildingOfficeIcon" title="Leveranciers" :subtitle="subtitle" chapter="suppliers" border>
            <template v-if="canUpdate" #actions>
                <button type="button" @click="toggleAdding" :aria-expanded="adding" :aria-label="toggleLabel"
                    v-tooltip="toggleLabel"
                    class="rounded-md bg-lavoro-blue p-2 text-white cursor-pointer transition-opacity hover:opacity-90">
                    <PlusIcon class="size-5 transition-transform duration-200" :class="{ 'rotate-45': adding }" />
                </button>
            </template>
        </SectionHeader>

        <FoldPanel :open="adding">
            <form @submit.prevent="link"
                class="mt-3 space-y-4 rounded-md border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-800/50 p-4">
                <div>
                    <label class="block text-sm font-medium leading-6 text-gray-900 dark:text-gray-300 mb-2">Leverancier</label>
                    <ComboBox v-model="form.supplier_id" :options="available" placeholder="Kies een leverancier…"
                        :has-external-searching="suppliersUseAjax" :searching="searching" @change="search"
                        :has-error="Boolean(form.errors.supplier_id)" :error-message="form.errors.supplier_id" />
                </div>
                <TextInput :id="articleNumberId" v-model="form.article_number" label="Artikelnummer (optioneel)"
                    :has-error="Boolean(form.errors.article_number)" :error-message="form.errors.article_number" />
                <div class="flex items-center gap-3">
                    <SwitchComponent v-model="form.is_preferred" />
                    <span class="text-sm text-gray-600 dark:text-slate-400">Voorkeursleverancier</span>
                </div>
                <div class="flex gap-2">
                    <button type="submit" :disabled="!form.supplier_id || form.processing"
                        class="px-3 py-1.5 bg-lavoro-blue hover:opacity-90 text-white text-sm rounded-md transition-opacity disabled:opacity-50">
                        Koppelen
                    </button>
                    <button type="button" @click="adding = false"
                        class="px-3 py-1.5 text-sm text-gray-500 dark:text-slate-400 hover:text-gray-700 dark:hover:text-slate-300">
                        Annuleren
                    </button>
                </div>
            </form>
        </FoldPanel>

        <SupplierLinkList :rows="links" empty="Nog geen leveranciers gekoppeld." v-slot="{ row: supplier }">
            <SupplierLinkRow :title="supplier.name" :href="`/suppliers/${supplier.id}`" :url="`${base}/${supplier.id}`"
                :link="supplier" :can-update="canUpdate" />
        </SupplierLinkList>
    </BoxComponent>
</template>

<script setup>
import { computed, ref, useId } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { BuildingOfficeIcon, PlusIcon } from '@heroicons/vue/24/outline'
import BoxComponent from '@/Components/BoxComponent.vue'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import FoldPanel from '@/Components/UI/FoldPanel.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import TextInput from '@/Components/UI/TextInput.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import SupplierLinkList from '@/Components/Suppliers/SupplierLinkList.vue'
import SupplierLinkRow from '@/Components/Suppliers/SupplierLinkRow.vue'
import { useComboSearch } from '@/Composables/useComboSearch'

/**
 * The suppliers a product or material can be bought from, each with the article
 * number it has there and whether it is a preferred supplier, and a form that
 * folds open to link one more.
 */
const props = defineProps({
    base: { type: String, required: true },
    links: { type: Array, default: () => [] },
    allSuppliers: { type: Array, default: () => [] },
    suppliersUseAjax: { type: Boolean, default: false },
    canUpdate: { type: Boolean, default: false },
    subtitle: { type: String, default: '' },
})

const { options, searching, search } = useComboSearch('suppliers', props.allSuppliers, props.suppliersUseAjax)

const available = computed(() => options.value.filter(supplier => !props.links.some(linked => linked.id === supplier.id)))

const adding = ref(false)
const toggleLabel = computed(() => adding.value ? 'Annuleren' : 'Leverancier koppelen')
const form = useForm({ supplier_id: null, article_number: '', is_preferred: false })
const articleNumberId = useId()

/** The form is emptied as it opens, while nothing of it is on screen, never as it folds shut. */
function toggleAdding() {
    if (!adding.value) {
        form.reset()
        form.clearErrors()
    }
    adding.value = !adding.value
}

function link() {
    form.post(props.base, { preserveScroll: true, onSuccess: () => { adding.value = false } })
}
</script>
