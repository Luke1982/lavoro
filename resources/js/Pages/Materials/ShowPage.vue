<template>
    <div class="flex items-start justify-between gap-4">
        <BreadcrumbComponent :items="[{ label: 'Materialen', href: '/materials' }, { label: material.name }]" />
        <TourButton tour="materiaal" />
    </div>

    <div class="flex flex-col sm:flex-row mt-2 mb-4" data-tour="material.header">
        <div class="flex flex-col justify-around flex-grow items-start py-2 sm:py-6 gap-3">
            <h1 class="text-2xl font-bold flex items-center gap-3">
                {{ material.name }}
                <BadgeComponent v-if="material.is_active" color="green">Actief</BadgeComponent>
                <BadgeComponent v-else color="gray">Inactief</BadgeComponent>
                <BadgeComponent v-if="material.is_service" color="blue">Dienst</BadgeComponent>
            </h1>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Left: editable fields -->
        <div class="lg:col-span-2 space-y-6">
            <BoxComponent data-tour="material.details">
                <SectionHeader :icon="CubeIcon" title="Materiaalgegevens"
                    subtitle="Codes, prijzen en voorraad van dit materiaal." chapter="details" />
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Left column -->
                    <div class="flex flex-col gap-6">
                        <EditableTextField v-model="form.name" type="input" label="Naam"
                            :error="form.errors.name" @revert="form.clearErrors('name')" />
                        <EditableTextField v-model="form.description" type="textarea" label="Omschrijving"
                            :error="form.errors.description" @revert="form.clearErrors('description')" />
                        <EditableTextField v-model="form.code" type="input" label="Code"
                            :error="form.errors.code" @revert="form.clearErrors('code')" />
                        <EditableTextField v-model="form.vendor_code" type="input" label="Leverancierscode"
                            :error="form.errors.vendor_code" @revert="form.clearErrors('vendor_code')" />
                        <div data-tour="material.divisable">
                            <h3 class="text-xs font-semibold mb-1 text-slate-500 dark:text-slate-400">Deelbaar</h3>
                            <div class="flex items-center gap-3">
                                <SwitchComponent v-model="form.divisable" />
                                <span class="text-sm text-gray-600 dark:text-slate-400">
                                    <template v-if="form.divisable">Materiaal is deelbaar</template>
                                    <template v-else>Materiaal is niet deelbaar</template>
                                </span>
                            </div>
                        </div>
                        <div>
                            <h3 class="text-xs font-semibold mb-1 text-slate-500 dark:text-slate-400">Actief</h3>
                            <div class="flex items-center gap-3">
                                <SwitchComponent v-model="form.is_active" />
                                <span class="text-sm text-gray-600 dark:text-slate-400">
                                    <template v-if="form.is_active">Materiaal is actief</template>
                                    <template v-else>Materiaal is inactief</template>
                                </span>
                            </div>
                        </div>
                        <div data-tour="material.service">
                            <h3 class="text-xs font-semibold mb-1 text-slate-500 dark:text-slate-400">Dienst</h3>
                            <div class="flex items-center gap-3">
                                <SwitchComponent v-model="form.is_service" />
                                <span class="text-sm text-gray-600 dark:text-slate-400">
                                    <template v-if="form.is_service">Dit is een dienst</template>
                                    <template v-else>Dit is geen dienst</template>
                                </span>
                            </div>
                        </div>
                    </div>
                    <!-- Right column -->
                    <div class="flex flex-col gap-6">
                        <EditableTextField type="combobox" v-model="form.material_category_id"
                            :options="categories" label="Categorie"
                            :error="form.errors.material_category_id"
                            @revert="form.clearErrors('material_category_id')">
                            <template #display>{{ categories.find(c => c.id === form.material_category_id)?.name ?? '—' }}</template>
                        </EditableTextField>
                        <EditableTextField type="combobox" v-model="form.material_usage_unit_id"
                            :options="usageUnits" label="Eenheid"
                            :error="form.errors.material_usage_unit_id"
                            @revert="form.clearErrors('material_usage_unit_id')">
                            <template #display>{{ usageUnits.find(u => u.id === form.material_usage_unit_id)?.name ?? '—' }}</template>
                        </EditableTextField>
                        <EditableTextField v-if="ledgerAccounts" type="combobox" v-model="form.ledger_account_id"
                            :options="ledgerAccounts" label="Grootboekrekening"
                            :error="form.errors.ledger_account_id"
                            @revert="form.clearErrors('ledger_account_id')">
                            <template #display>{{ ledgerAccounts.find(a => a.id === form.ledger_account_id)?.name ?? '—' }}</template>
                        </EditableTextField>
                        <EditableTextField v-model="form.price" type="input" inputType="currency" label="Verkoopprijs"
                            :error="form.errors.price" @revert="form.clearErrors('price')" />
                        <div v-if="hasPermission('material.see_financials')">
<EditableTextField v-model="form.cost_price" type="input" inputType="currency" label="Inkoopprijs"
                            :error="form.errors.cost_price" @revert="form.clearErrors('cost_price')" />
                        </div>
                        <EditableTextField v-model="form.stock" type="input" data-tour="material.stock"
                            :label="vehicleStocks.length ? 'Voorraad magazijn' : 'Voorraad'"
                            :error="form.errors.stock" @revert="form.clearErrors('stock')" />
                        <EditableTextField v-if="vehicleStocks.length" readonly label="In voertuigen">
                            <template #display>
                                <span v-for="stock in vehicleStocks" :key="stock.vehicle_id" class="block">
                                    {{ stock.vehicle_name }}: {{ stock.quantity.toLocaleString('nl-NL') }}
                                </span>
                            </template>
                        </EditableTextField>
                        <EditableTextField v-model="form.min_stock" type="input" label="Min. voorraad"
                            :error="form.errors.min_stock" @revert="form.clearErrors('min_stock')" />
                        <EditableTextField v-model="form.max_stock" type="input" label="Max. voorraad"
                            :error="form.errors.max_stock" @revert="form.clearErrors('max_stock')" />
                    </div>
                </div>
            </BoxComponent>

            <MaterialUnits :material="{ ...material, material_usage_unit_id: form.material_usage_unit_id, price: form.price }"
                :units="units" :usage-units="usageUnits" :can-update="hasPermission('material.update')" />
        </div>

        <div class="space-y-6">
            <SupplierLinks data-tour="material.suppliers" :base="`/materials/${material.id}/suppliers`" :links="materialSuppliers"
                :all-suppliers="allSuppliers" :suppliers-use-ajax="suppliersUseAjax"
                :can-update="hasPermission('material.update')"
                subtitle="Bij wie dit materiaal ingekocht kan worden." />

            <BoxComponent data-tour="material.timeline">
                <SectionHeader :icon="TimelineIcon" title="Tijdlijn"
                    subtitle="Alles wat er met dit materiaal gebeurd is, op volgorde." chapter="timeline" />
                <TimelineComponent :activities="activities" subject-type="App\Models\Material" />
            </BoxComponent>
        </div>
    </div>
</template>

<script setup>
import { CubeIcon } from '@heroicons/vue/24/outline';
import { TimelineIcon } from '@lucide/vue';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import BoxComponent from '@/Components/BoxComponent.vue';
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue';
import EditableTextField from '@/Components/UI/EditableTextField.vue';
import SwitchComponent from '@/Components/UI/SwitchComponent.vue';
import SupplierLinks from '@/Components/Suppliers/SupplierLinks.vue';
import MaterialUnits from '@/Components/Materials/MaterialUnits.vue';
import BadgeComponent from '@/Components/UI/BadgeComponent.vue';
import BreadcrumbComponent from '@/Components/UI/BreadcrumbComponent.vue';
import TourButton from '@/Components/Tour/TourButton.vue';
import { hasPermission } from '@/Utilities/Utilities';

const props = defineProps({
    material:          { type: Object, required: true },
    categories:        { type: Array, default: () => [] },
    usageUnits:        { type: Array, default: () => [] },
    ledgerAccounts:    { type: Array, default: null },
    materialSuppliers: { type: Array, default: () => [] },
    allSuppliers:      { type: Array, default: () => [] },
    suppliersUseAjax:  { type: Boolean, default: false },
    activities:        { type: Array, default: () => [] },
    vehicleStocks:     { type: Array, default: () => [] },
    units:             { type: Array, default: () => [] },
});

const form = useForm({
    name:                    props.material.name,
    description:             props.material.description,
    code:                    props.material.code,
    vendor_code:             props.material.vendor_code,
    price:                   props.material.price,
    cost_price:              props.material.cost_price,
    material_category_id:    props.material.material_category_id,
    material_usage_unit_id:  props.material.material_usage_unit_id,
    ledger_account_id:       props.material.ledger_account_id,
    divisable:               props.material.divisable ?? false,
    is_active:               props.material.is_active ?? true,
    is_service:              props.material.is_service ?? false,
    stock:                   props.material.stock,
    min_stock:               props.material.min_stock,
    max_stock:               props.material.max_stock,
})

watch([
    () => form.name,
    () => form.description,
    () => form.code,
    () => form.vendor_code,
    () => form.price,
    () => form.cost_price,
    () => form.material_category_id,
    () => form.material_usage_unit_id,
    () => form.ledger_account_id,
    () => form.divisable,
    () => form.is_active,
    () => form.is_service,
    () => form.stock,
    () => form.min_stock,
    () => form.max_stock,
], () => {
    form.patch(`/materials/${props.material.id}`, { preserveScroll: true })
})
</script>
