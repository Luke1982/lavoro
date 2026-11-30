<template>
    <div class="divide-y divide-gray-200 dark:divide-slate-700">
        <Field>
            <template #label>Titel <span class="text-red-500">*</span></template>
            <TextInput v-model="form.title" placeholder="Naam locatie" :has-error="Boolean(form.errors.title)"
                :error-message="form.errors.title" />
        </Field>
        <Field label="Locatiecode">
            <TextInput v-model="form.location_code" placeholder="Locatiecode"
                :has-error="Boolean(form.errors.location_code)" :error-message="form.errors.location_code" />
        </Field>
        <Field>
            <template #label>Adres <span class="text-red-500">*</span></template>
            <TextInput v-model="form.address" placeholder="Straatnaam 1" :has-error="Boolean(form.errors.address)"
                :error-message="form.errors.address" />
        </Field>
        <Field label="Postcode / Plaats">
            <div class="grid grid-cols-2 gap-2">
                <TextInput v-model="form.postal_code" placeholder="1234AB"
                    :has-error="Boolean(form.errors.postal_code)" :error-message="form.errors.postal_code" />
                <TextInput v-model="form.city" placeholder="Plaats" :has-error="Boolean(form.errors.city)"
                    :error-message="form.errors.city" />
            </div>
        </Field>
    </div>
</template>

<script setup>
import TextInput from '@/Components/UI/TextInput.vue'
import Field from '@/Components/UI/DrawerField.vue'

/** The fields of a new location, wherever one is made. */
const form = defineModel('form', { type: Object, required: true })
</script>
