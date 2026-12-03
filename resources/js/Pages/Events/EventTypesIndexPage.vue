<template>
    <IndexHeaderComponent title="Afspraaktypes" subtitle="Beheer van afspraaktypes"
        :show-search="false" add-label="Voeg type toe" @add="showDrawer = true" />

    <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="eventTypes.length">
            <div
                class="hidden md:grid grid-cols-12 font-bold text-sm border-b-lavoro-darkergray dark:border-b-slate-600 rounded-t-lavoro-sm p-4 bg-lavoro-lightgray dark:bg-slate-800/50">
                <div class="col-span-1">Kleur</div>
                <div class="col-span-4">Naam</div>
                <div class="col-span-6">Beschrijving</div>
                <div class="col-span-1 text-right">Acties</div>
            </div>
            <div v-for="eventType in eventTypes" :key="eventType.id" role="row"
                class="grid grid-cols-12 items-center gap-y-1 p-4 text-sm border-b-lavoro-gray-150 dark:border-b-slate-800 border-b-2">
                <div class="col-span-2 md:col-span-1 flex items-center">
                    <ColorSwatchPicker :model-value="eventType.color" @update:modelValue="(color) => save(eventType, { color })" />
                </div>
                <div class="col-span-8 md:col-span-4 md:pr-4">
                    <EditableTextField type="input" :decoration="false" :model-value="eventType.name"
                        :error="errors[eventType.id]?.name" @revert="clearErrors(eventType)"
                        @update="(name) => save(eventType, { name })" />
                </div>
                <div class="row-start-2 col-start-3 col-span-10 md:row-start-auto md:col-start-auto md:col-span-6 md:pr-4">
                    <EditableTextField type="input" :decoration="false" :model-value="eventType.description ?? ''"
                        :error="errors[eventType.id]?.description" @revert="clearErrors(eventType)"
                        @update="(description) => save(eventType, { description })">
                        <template #display>
                            <span v-if="eventType.description" class="font-normal text-gray-600 dark:text-slate-400">{{ eventType.description }}</span>
                            <span v-else class="font-normal italic text-gray-400 dark:text-slate-500">Geen beschrijving</span>
                        </template>
                    </EditableTextField>
                </div>
                <div class="col-span-2 md:col-span-1 flex justify-end">
                    <button type="button" aria-label="Verwijder dit afspraaktype" v-tooltip="'Verwijder dit afspraaktype'"
                        class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2 flex cursor-pointer"
                        @click="destroy(eventType)">
                        <TrashIcon class="h-5 w-5 text-red-500" />
                    </button>
                </div>
            </div>
        </div>
        <div v-else class="p-6 text-center">
            <div class="text-gray-400">
                <CalendarDaysIcon class="h-12 w-12 mx-auto mb-3" />
                <p class="text-sm">Nog geen afspraaktypes</p>
            </div>
        </div>
    </BoxComponent>

    <DrawerComponent v-model="showDrawer" title="Nieuw afspraaktype"
        subtitle="Vul de gegevens in voor het nieuwe afspraaktype.">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Naam</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newTypeForm.name" type="text" :hasError="Boolean(newTypeForm.errors.name)"
                        :errorMessage="newTypeForm.errors.name" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Beschrijving</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newTypeForm.description" type="text"
                        :hasError="Boolean(newTypeForm.errors.description)"
                        :errorMessage="newTypeForm.errors.description" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-start">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200 pt-1">Kleur</label>
                <div class="sm:col-span-2">
                    <ColorPickerComponent v-model="newTypeForm.color" />
                </div>
            </div>
        </div>
        <template #footer>
            <div class="flex justify-end gap-2">
                <button type="button" @click="closeDrawer"
                    class="px-4 py-2 text-sm font-medium bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700">
                    Annuleren
                </button>
                <button type="button" @click="submitNewType" :disabled="newTypeForm.processing"
                    class="px-4 py-2 text-sm font-medium bg-lavoro-blue text-white rounded-md hover:opacity-90 disabled:opacity-60 disabled:cursor-not-allowed">
                    Aanmaken
                </button>
            </div>
        </template>
    </DrawerComponent>
</template>
<script setup>
import IndexHeaderComponent from '@/Components/UI/IndexHeaderComponent.vue';
import DrawerComponent from '@/Components/UI/DrawerComponent.vue';
import BoxComponent from '@/Components/BoxComponent.vue';
import TextInput from '@/Components/UI/TextInput.vue';
import EditableTextField from '@/Components/UI/EditableTextField.vue';
import ColorPickerComponent from '@/Components/UI/ColorPickerComponent.vue';
import ColorSwatchPicker from '@/Components/UI/ColorSwatchPicker.vue';
import { CalendarDaysIcon, TrashIcon } from '@lucide/vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useRowEdits } from '@/Composables/useRowEdits';

const { eventTypes } = defineProps({
    eventTypes: {
        type: Array,
        default: () => []
    }
})

const { errors, save, destroy, clearErrors } = useRowEdits('/eventtypes', ['name', 'description', 'color'], 'Weet je zeker dat je dit afspraaktype wilt verwijderen?')

const showDrawer = ref(false)
const newTypeForm = useForm({ name: '', description: '', color: '#3b82f6' })

function submitNewType() {
    newTypeForm.post('/eventtypes', {
        preserveScroll: true,
        onSuccess: () => {
            showDrawer.value = false
            newTypeForm.reset()
        },
    })
}

function closeDrawer() {
    showDrawer.value = false
    newTypeForm.reset()
    newTypeForm.clearErrors()
}
</script>
