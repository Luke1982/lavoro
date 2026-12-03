<template>
    <IndexHeaderComponent title="Planrollen" subtitle="Beheer van rollen die gebruikers op afspraken vervullen"
        :show-search="false" add-label="Voeg rol toe" @add="showDrawer = true" />

    <BoxComponent padding="px-0 py-0 xl:px-0 xl:pt-0 xl:pb-0 sm:px-0 sm:pb-0 px-0 py-0">
        <div v-if="roles.length">
            <div
                class="hidden md:grid grid-cols-12 font-bold text-sm border-b-lavoro-darkergray dark:border-b-slate-600 rounded-t-lavoro-sm p-4 bg-lavoro-lightgray dark:bg-slate-800/50">
                <div class="col-span-1">Kleur</div>
                <div class="col-span-10">Naam</div>
                <div class="col-span-1 text-right">Acties</div>
            </div>
            <div v-for="userRole in roles" :key="userRole.id" role="row"
                class="grid grid-cols-12 items-center gap-y-1 p-4 text-sm border-b-lavoro-gray-150 dark:border-b-slate-800 border-b-2">
                <div class="col-span-2 md:col-span-1 flex items-center">
                    <ColorSwatchPicker :model-value="userRole.color" @update:modelValue="(color) => save(userRole, { color })" />
                </div>
                <div class="col-span-8 md:col-span-10 md:pr-4">
                    <EditableTextField type="input" :decoration="false" :model-value="userRole.name"
                        :error="errors[userRole.id]?.name" @revert="clearErrors(userRole)"
                        @update="(name) => save(userRole, { name })" />
                </div>
                <div class="col-span-2 md:col-span-1 flex justify-end">
                    <button type="button" aria-label="Verwijder deze planrol" v-tooltip="'Verwijder deze planrol'"
                        class="border-1 border-lavoro-darkergray dark:border-slate-600 rounded-full p-2 flex cursor-pointer"
                        @click="destroy(userRole)">
                        <TrashIcon class="h-5 w-5 text-red-500" />
                    </button>
                </div>
            </div>
        </div>
        <div v-else class="p-6 text-center">
            <div class="text-gray-400">
                <UsersIcon class="h-12 w-12 mx-auto mb-3" />
                <p class="text-sm">Nog geen planrollen</p>
            </div>
        </div>
    </BoxComponent>

    <DrawerComponent v-model="showDrawer" title="Nieuwe planrol"
        subtitle="Vul de gegevens in voor de nieuwe rol.">
        <div class="divide-y divide-gray-200 dark:divide-slate-700">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-center">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200">Naam</label>
                <div class="sm:col-span-2">
                    <TextInput v-model="newRoleForm.name" type="text" :hasError="Boolean(newRoleForm.errors.name)"
                        :errorMessage="newRoleForm.errors.name" />
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 px-4 sm:px-6 py-4 sm:items-start">
                <label class="text-sm font-bold text-gray-900 dark:text-slate-200 pt-1">Kleur</label>
                <div class="sm:col-span-2">
                    <ColorPickerComponent v-model="newRoleForm.color" />
                </div>
            </div>
        </div>
        <template #footer>
            <div class="flex justify-end gap-2">
                <button type="button" @click="closeDrawer"
                    class="px-4 py-2 text-sm font-medium bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700">
                    Annuleren
                </button>
                <button type="button" @click="submitNewRole" :disabled="newRoleForm.processing"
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
import { TrashIcon, UsersIcon } from '@lucide/vue';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useRowEdits } from '@/Composables/useRowEdits';

const { roles } = defineProps({
    roles: {
        type: Array,
        default: () => []
    }
})

const { errors, save, destroy, clearErrors } = useRowEdits('/userroles', ['name', 'color'], 'Weet je zeker dat je deze planrol wilt verwijderen?')

const showDrawer = ref(false)
const newRoleForm = useForm({ name: '', color: '#536bb2' })

function submitNewRole() {
    newRoleForm.post('/userroles', {
        preserveScroll: true,
        onSuccess: () => {
            showDrawer.value = false
            newRoleForm.reset()
        },
    })
}

function closeDrawer() {
    showDrawer.value = false
    newRoleForm.reset()
    newRoleForm.clearErrors()
}
</script>
