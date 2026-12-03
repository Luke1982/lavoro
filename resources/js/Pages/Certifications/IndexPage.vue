<template>
    <IndexHeaderComponent title="Certificeringen" subtitle="Waarvoor gebruikers gecertificeerd kunnen zijn, zoals ISO of NEN"
        :show-search="false" add-label="Voeg certificering toe" :can-add="canCreate" @add="showNew = true" />

    <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="rows.length">
            <div
                class="hidden md:grid grid-cols-12 font-bold text-sm border-b-lavoro-darkergray dark:border-b-slate-600 rounded-t-lavoro-sm p-4 bg-lavoro-lightgray dark:bg-slate-800/50">
                <div class="col-span-2">Naam</div>
                <div class="col-span-3">Omschrijving</div>
                <div class="col-span-3">Vereist voor</div>
                <div class="col-span-3">Gecertificeerd</div>
                <div class="col-span-1 text-right">Acties</div>
            </div>
            <div v-for="certification in rows" :key="certification.id" role="row"
                class="grid grid-cols-12 items-start gap-y-2 p-4 text-sm border-b-lavoro-gray-150 dark:border-b-slate-800 border-b-2">
                <div class="col-span-10 md:col-span-2 md:pr-4">
                    <EditableTextField type="input" :decoration="false" :readonly="!canUpdate" :model-value="certification.name"
                        :error="errors[certification.id]?.name" @revert="clearErrors(certification)"
                        @update="(name) => save(certification, { name })" />
                </div>
                <div class="col-span-2 md:col-span-1 md:order-last flex justify-end">
                    <button v-if="canDelete" type="button" aria-label="Verwijder deze certificering"
                        v-tooltip="'Verwijder deze certificering'"
                        class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2 flex cursor-pointer"
                        @click="destroy(certification)">
                        <TrashIcon class="h-5 w-5 text-red-500" />
                    </button>
                </div>
                <div class="col-span-12 md:col-span-3 md:pr-4">
                    <EditableTextField type="input" :decoration="false" :readonly="!canUpdate"
                        :model-value="certification.description ?? ''"
                        :error="errors[certification.id]?.description" @revert="clearErrors(certification)"
                        @update="(description) => save(certification, { description })">
                        <template #display>
                            <span v-if="certification.description" class="font-normal text-gray-600 dark:text-slate-400">{{ certification.description }}</span>
                            <span v-else class="font-normal italic text-gray-400 dark:text-slate-500">Geen omschrijving</span>
                        </template>
                    </EditableTextField>
                </div>
                <component :is="canUpdate ? 'button' : 'div'" :type="canUpdate ? 'button' : undefined"
                    class="col-span-12 md:col-span-3 md:mr-4 flex flex-wrap content-start gap-1.5 rounded-lavoro-sm text-left"
                    :class="canUpdate ? '-m-1 p-1 cursor-pointer hover:bg-gray-50 dark:hover:bg-slate-800/60' : ''"
                    :aria-label="canUpdate ? 'Kies waarvoor ' + certification.name + ' vereist is' : undefined"
                    @click="canUpdate && editRequirements(certification)">
                    <span v-for="type in certification.product_types" :key="'t' + type.id"
                        class="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">
                        <ShapesIcon class="size-3" /> {{ type.name }}
                    </span>
                    <span v-for="product in certification.products" :key="'p' + product.id"
                        class="inline-flex items-center gap-1 rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-700 dark:bg-sky-900/40 dark:text-sky-300">
                        <PackageIcon class="size-3" /> {{ product.name }}
                    </span>
                    <span v-if="!certification.product_types.length && !certification.products.length"
                        class="text-xs italic text-gray-400 dark:text-slate-500">Geen machines</span>
                </component>
                <div class="col-span-12 md:col-span-3 flex flex-wrap gap-1.5">
                    <component :is="canOpenUsers ? Link : 'span'" v-for="holder in certification.users" :key="holder.id"
                        :href="canOpenUsers ? `/users/${holder.id}/edit` : undefined"
                        class="rounded-full px-2 py-0.5 text-xs" :class="holder.validity.classes" v-tooltip="holder.validity.tooltip">
                        {{ holder.name }}
                    </component>
                    <span v-if="!certification.users.length" class="text-xs italic text-gray-400 dark:text-slate-500">Niemand</span>
                </div>
            </div>
        </div>
        <div v-else class="p-6 text-center">
            <div class="text-gray-400">
                <AwardIcon class="h-12 w-12 mx-auto mb-3" />
                <p class="text-sm">Nog geen certificeringen</p>
            </div>
        </div>
    </BoxComponent>

    <DrawerComponent v-model="showNew" title="Nieuwe certificering"
        subtitle="Wie ervoor gecertificeerd is, en tot wanneer, zet je op de pagina van de gebruiker."
        @closed="resetForm(newForm)">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Naam</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newForm.name" type="text" placeholder="bijv. NEN 3140"
                        :hasError="Boolean(newForm.errors.name)" :errorMessage="newForm.errors.name" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Omschrijving</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newForm.description" type="text"
                        :hasError="Boolean(newForm.errors.description)" :errorMessage="newForm.errors.description" />
                </div>
            </div>
        </div>
        <template #footer>
            <DrawerFooter label="Aanmaken" :processing="newForm.processing" @cancel="showNew = false" @submit="submitNew" />
        </template>
    </DrawerComponent>

    <DrawerComponent v-model="showRequirements" :title="'Vereist voor ' + (requirementsFor?.name ?? '')" max-width-class="max-w-xl"
        subtitle="Wie een keuring doet op een machine van deze producttypes of producten, heeft deze certificering nodig. Een producttype geldt ook voor de types eronder."
        @closed="forgetRequirements">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <div class="px-4 sm:px-6 py-4">
                <label class="block text-sm font-bold text-gray-900 dark:text-slate-200 mb-2">Producttypes</label>
                <ComboBox v-model="requirementsForm.product_type_ids" :options="productTypes" multiple
                    placeholder="Kies producttypes…" />
                <p v-if="requirementsForm.errors.product_type_ids" class="mt-1 text-xs text-red-600 dark:text-red-400">
                    {{ requirementsForm.errors.product_type_ids }}
                </p>
            </div>
            <div class="px-4 sm:px-6 py-4">
                <label class="block text-sm font-bold text-gray-900 dark:text-slate-200 mb-2">Producten</label>
                <ComboBox v-model="requirementsForm.product_ids" :options="productOptions" multiple
                    has-external-searching :searching="productSearching" @change="searchProducts"
                    placeholder="Zoek op merk of model…" />
                <p v-if="requirementsForm.errors.product_ids" class="mt-1 text-xs text-red-600 dark:text-red-400">
                    {{ requirementsForm.errors.product_ids }}
                </p>
            </div>
        </div>
        <template #footer>
            <DrawerFooter label="Opslaan" :processing="requirementsForm.processing" @cancel="showRequirements = false"
                @submit="submitRequirements" />
        </template>
    </DrawerComponent>
</template>
<script setup>
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue';
import DrawerComponent from '@/Components/UI/DrawerComponent.vue';
import DrawerFooter from '@/Components/UI/DrawerFooter.vue';
import BoxComponent from '@/Components/BoxComponent.vue';
import TextInput from '@/Components/UI/TextInput.vue';
import ComboBox from '@/Components/UI/ComboBox.vue';
import EditableTextField from '@/Components/UI/EditableTextField.vue';
import { AwardIcon, PackageIcon, ShapesIcon, TrashIcon } from '@lucide/vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useRowEdits } from '@/Composables/useRowEdits';
import { useComboSearch } from '@/Composables/useComboSearch';
import { hasPermission, nlDate } from '@/Utilities/Utilities';
import { certificationValidity } from '@/Utilities/certificationValidity';

const props = defineProps({
    certifications: { type: Array, default: () => [] },
    productTypes: { type: Array, default: () => [] },
})

const canCreate = hasPermission('certification.create')
const canUpdate = hasPermission('certification.update')
const canDelete = hasPermission('certification.delete')
const canOpenUsers = hasPermission('user.read')

const { errors, save, destroy, clearErrors } = useRowEdits('/certifications', ['name', 'description'], 'Weet je zeker dat je deze certificering wilt verwijderen? Wie hem heeft verliest hem, en geen keuring vraagt er nog om.')

const rows = computed(() => props.certifications.map(certification => ({
    ...certification,
    users: certification.users.map(holder => ({ ...holder, validity: validity(holder.valid_until) })),
})))

function validity(validUntil) {
    const { label, classes } = certificationValidity(validUntil)

    return { classes, tooltip: validUntil ? label + ' (tot ' + nlDate(validUntil) + ')' : label }
}

/** A form is emptied once its drawer is off screen, never while it slides away. */
function resetForm(form) {
    form.reset()
    form.clearErrors()
}

const showNew = ref(false)
const newForm = useForm({ name: '', description: '' })

function submitNew() {
    newForm.post('/certifications', { preserveScroll: true, onSuccess: () => { showNew.value = false } })
}

const showRequirements = ref(false)
const requirementsFor = ref(null)
const requirementsForm = useForm({ product_type_ids: [], product_ids: [] })
const { options: productOptions, searching: productSearching, search: searchProducts } = useComboSearch('products', [], true)

function editRequirements(certification) {
    requirementsFor.value = certification
    productOptions.value = certification.products
    requirementsForm.defaults({
        product_type_ids: certification.product_types.map(type => type.id),
        product_ids: certification.products.map(product => product.id),
    })
    requirementsForm.reset()
    showRequirements.value = true
}

function forgetRequirements() {
    resetForm(requirementsForm)
    requirementsFor.value = null
}

function submitRequirements() {
    requirementsForm.put(`/certifications/${requirementsFor.value.id}/requirements`, {
        preserveScroll: true,
        onSuccess: () => { showRequirements.value = false },
    })
}
</script>
