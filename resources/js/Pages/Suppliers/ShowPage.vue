<template>
    <div class="flex items-start justify-between gap-4">
        <BreadcrumbComponent :items="[{ label: 'Leveranciers', href: '/suppliers' }, { label: supplier.name }]" />
        <TourButton tour="leverancier" />
    </div>

    <div class="flex flex-col sm:flex-row mt-2 mb-4" data-tour="supplier.header">
        <div class="flex flex-col justify-around flex-grow items-start py-2 sm:py-6 gap-3">
            <h1 class="text-2xl font-bold">{{ supplier.name }}</h1>
            <p v-if="supplier.contact_person" class="text-sm text-gray-500 dark:text-slate-400">
                {{ supplier.contact_person }}
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left: editable fields -->
        <div class="lg:col-span-2 space-y-6">
            <BoxComponent data-tour="supplier.details">
                <SectionHeader :icon="BuildingOfficeIcon" title="Leveranciersgegevens"
                    subtitle="Adres, contactgegevens en voorwaarden van deze leverancier." chapter="details" />
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="flex flex-col gap-6">
                        <EditableTextField v-model="form.name" type="input" label="Naam"
                            :error="form.errors.name" @revert="form.clearErrors('name')" />
                        <EditableTextField v-model="form.email" type="input" inputType="email" label="E-mail"
                            :error="form.errors.email" @revert="form.clearErrors('email')" />
                        <EditableTextField v-model="form.phone" type="input" label="Telefoon"
                            :error="form.errors.phone" @revert="form.clearErrors('phone')" />
                        <EditableTextField v-model="form.mobile" type="input" label="Mobiel"
                            :error="form.errors.mobile" @revert="form.clearErrors('mobile')" />
                        <EditableTextField v-model="form.website" type="input" label="Website"
                            :error="form.errors.website" @revert="form.clearErrors('website')" />
                        <EditableTextField v-model="form.contact_person" type="input" label="Contactpersoon"
                            :error="form.errors.contact_person" @revert="form.clearErrors('contact_person')" />
                    </div>
                    <div class="flex flex-col gap-6">
                        <EditableTextField v-model="form.address" type="input" label="Adres"
                            :error="form.errors.address" @revert="form.clearErrors('address')" />
                        <EditableTextField v-model="form.postal_code" type="input" label="Postcode"
                            :error="form.errors.postal_code" @revert="form.clearErrors('postal_code')" />
                        <EditableTextField v-model="form.city" type="input" label="Plaats"
                            :error="form.errors.city" @revert="form.clearErrors('city')" />
                        <EditableTextField v-model="form.country" type="input" label="Land"
                            :error="form.errors.country" @revert="form.clearErrors('country')" />
                        <EditableTextField v-model="form.iban" type="input" label="IBAN"
                            :error="form.errors.iban" @revert="form.clearErrors('iban')" />
                        <EditableTextField v-model="form.vat_number" type="input" label="BTW-nummer"
                            :error="form.errors.vat_number" @revert="form.clearErrors('vat_number')" />
                        <EditableTextField v-model="form.kvk_number" type="input" label="KVK-nummer"
                            :error="form.errors.kvk_number" @revert="form.clearErrors('kvk_number')" />
                    </div>
                </div>
            </BoxComponent>
        </div>

        <!-- Right: linked records -->
        <div class="space-y-6">
            <!-- Linked products -->
            <BoxComponent data-tour="supplier.products">
                <SectionHeader :icon="CubeIcon" title="Gekoppelde producten" data-tour="supplier.products.title"
                    subtitle="Producten die bij deze leverancier ingekocht worden." chapter="products" border />
                <SupplierLinkList :rows="supplier.products" empty="Nog geen producten gekoppeld."
                    v-slot="{ row: product, index }">
                    <SupplierLinkRow :data-tour="index === 0 ? 'supplier.product' : null"
                        :title="`${product.brand.name} ${product.model}`" :href="`/products/${product.id}`"
                        :url="`/products/${product.id}/suppliers/${supplier.id}`" :link="product.pivot"
                        :can-update="hasPermission('product.update')" />
                </SupplierLinkList>
            </BoxComponent>

            <!-- Linked materials -->
            <BoxComponent data-tour="supplier.materials">
                <SectionHeader :icon="SwatchIcon" title="Gekoppeld materiaal"
                    subtitle="Materialen die bij deze leverancier ingekocht worden." chapter="materials" border />
                <SupplierLinkList :rows="supplier.materials" empty="Nog geen materiaal gekoppeld." v-slot="{ row: material }">
                    <SupplierLinkRow :title="material.name" :href="`/materials/${material.id}`"
                        :url="`/materials/${material.id}/suppliers/${supplier.id}`" :link="material.pivot"
                        :can-update="hasPermission('material.update')" />
                </SupplierLinkList>
            </BoxComponent>

            <BoxComponent data-tour="supplier.timeline">
                <SectionHeader :icon="TimelineIcon" title="Tijdlijn"
                    subtitle="Alles wat er met deze leverancier gebeurd is, op volgorde." chapter="timeline" />
                <TimelineComponent :activities="supplier.activities ?? []" subject-type="App\Models\Supplier" />
            </BoxComponent>
        </div>
    </div>
</template>

<script setup>
import { BuildingOfficeIcon, CubeIcon, SwatchIcon } from '@heroicons/vue/24/outline';
import { TimelineIcon } from '@lucide/vue';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import BoxComponent from '@/Components/BoxComponent.vue';
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue';
import EditableTextField from '@/Components/UI/EditableTextField.vue';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import SupplierLinkList from '@/Components/Suppliers/SupplierLinkList.vue';
import SupplierLinkRow from '@/Components/Suppliers/SupplierLinkRow.vue';
import BreadcrumbComponent from '@/Components/UI/BreadcrumbComponent.vue';
import TourButton from '@/Components/Tour/TourButton.vue';
import { hasPermission } from '@/Utilities/Utilities';

const props = defineProps({
    supplier: { type: Object, required: true },
})

const form = useForm({
    name:           props.supplier.name,
    email:          props.supplier.email,
    phone:          props.supplier.phone,
    mobile:         props.supplier.mobile,
    website:        props.supplier.website,
    contact_person: props.supplier.contact_person,
    address:        props.supplier.address,
    postal_code:    props.supplier.postal_code,
    city:           props.supplier.city,
    country:        props.supplier.country,
    iban:           props.supplier.iban,
    vat_number:     props.supplier.vat_number,
    kvk_number:     props.supplier.kvk_number,
})

watch([
    () => form.name,
    () => form.email,
    () => form.phone,
    () => form.mobile,
    () => form.website,
    () => form.contact_person,
    () => form.address,
    () => form.postal_code,
    () => form.city,
    () => form.country,
    () => form.iban,
    () => form.vat_number,
    () => form.kvk_number,
], () => {
    form.patch(`/suppliers/${props.supplier.id}`, { preserveScroll: true })
})
</script>
