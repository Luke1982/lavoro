<template>
    <div class="flex items-start justify-between gap-4">
        <BreadcrumbComponent
            :items="[{ label: 'Producten', href: '/products' }, { label: `${product.brand.name} ${product.model}` }]" />
        <TourButton tour="product" />
    </div>
    <div class="flex flex-col sm:flex-row mt-6 mb-4">
        <BoxComponent class="w-full h-auto sm:w-70 sm:min-h-70 mr-8 flex items-center justify-around"
            v-if="product.main_image?.[0]">
            <img :src="imageFileUrl(product.main_image[0])" alt="Productafbeelding"
                class="object-cover rounded w-full">
        </BoxComponent>
        <div class="flex flex-col justify-around flex-grow items-start pt-2 sm:py-10 gap-3" data-tour="product.header">
            <div class="flex-col sm:flex-row flex items-start sm:items-center">
                <div class="flex mb-2 sm:mb-0">
                    <span class="text-2xl font-bold mr-2">
                        {{ product.brand.name }}</span>
                    <EditableTextField v-model="form.model" type="input" :decoration="false" :error="form.errors.model"
                        @revert="form.clearErrors('model')">
                        <template #display>
                            <span class="text-2xl font-bold">
                                {{ form.model }}
                            </span>
                        </template>
                    </EditableTextField>
                </div>
                <div class="flex gap-2">
                    <BadgeComponent :color="product.active ? 'green' : 'red'">
                        {{ product.active ? 'Actief' : 'Inactief' }}
                    </BadgeComponent>
                    <BadgeComponent class="block sm:hidden" color="blue" :hasDot="false">{{ product.product_type.name }}
                    </BadgeComponent>
                </div>
            </div>
            <div class="hidden sm:block">
                <BadgeComponent color="blue" :hasDot="false">{{ product.product_type.name }}
                </BadgeComponent>
            </div>
            <div class="flex gap-0 sm:gap-15 flex-wrap">
                <TitleValueIconComponent class="w-1/2 sm:w-auto" :icon="HashIcon" title="Artikelnummer"
                    :value="product.part_no || '—'" />
                <TitleValueIconComponent class="w-1/2 sm:w-auto" :icon="FingerPrintIcon" title="Merk"
                    :value="product.brand.name" />
                <TitleValueIconComponent class="w-1/2 sm:w-auto" :icon="EuroIcon" title="Verkoopprijs"
                    :value="product.retail_price ? `${Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' }).format(product.retail_price)}` : '—'" />
                <TitleValueIconComponent class="w-1/2 sm:w-auto" :icon="ClockIcon" title="Aangemaakt op"
                    :value="nlDate(product.created_at)" />
                <TitleValueIconComponent class="w-1/2 sm:w-auto" :icon="CalendarIcon" title="Laatst bijgewerkt op"
                    :value="nlDate(product.updated_at)" />
                <TitleValueIconComponent v-if="product.start_sell" class="w-1/2 sm:w-auto" :icon="CalendarArrowUpIcon"
                    title="Verkocht sinds" :value="nlDate(product.start_sell)" />
                <TitleValueIconComponent v-if="product.end_sell" class="w-1/2 sm:w-auto" :icon="CalendarArrowDownIcon"
                    title="Einde verkoop" :value="nlDate(product.end_sell)" />
            </div>
        </div>
    </div>
    <ChaptersComponent v-model="activeChapter">
        <ChapterHeaders data-tour="product.tabs">
            <ChapterHeader v-for="(chapter, index) in chapters" :key="index" :index="index">
                {{ chapter }}
            </ChapterHeader>
        </ChapterHeaders>
        <ChapterContents>
            <!-- Chapter 0: Productinformatie -->
            <template #chapter-0>
                <TwoThirdsOneThird>
                    <template #main>
                        <BoxComponent data-tour="product.details">
                            <SectionHeader :icon="CubeIcon" title="Productinformatie"
                                subtitle="Type, garantie en prijsstelling van dit product." chapter="details" />
                            <div class="grid grid-cols-1 md:grid-cols-2">
                                <!-- Left column -->
                                <div class="flex flex-col gap-6 md:pr-8">
                                    <EditableTextField v-model="form.description" type="textarea" label="Beschrijving"
                                        :error="form.errors.description" @revert="form.clearErrors('description')" />
                                    <EditableTextField type="combobox" v-model="form.product_type_id"
                                        :options="productTypes" label="Producttype" :error="form.errors.product_type_id"
                                        @revert="form.clearErrors('product_type_id')">
                                        <template #display>{{productTypes.find(t => t.id === form.product_type_id)?.name
                                            ??
                                            product.product_type.name}}</template>
                                    </EditableTextField>
                                    <EditableTextField v-model="form.warranty" type="input" label="Garantie"
                                        :error="form.errors.warranty" @revert="form.clearErrors('warranty')" />
                                    <div v-if="hasPermission('product.view_prices')">
                                        <EditableTextField v-model="form.retail_price" type="input" inputType="currency"
                                            label="Verkoopprijs" :error="form.errors.retail_price"
                                            @revert="form.clearErrors('retail_price')" />
                                    </div>
                                    <EditableTextField v-if="ledgerAccounts" type="combobox" v-model="form.ledger_account_id"
                                        :options="ledgerAccounts" label="Grootboekrekening"
                                        :error="form.errors.ledger_account_id"
                                        @revert="form.clearErrors('ledger_account_id')">
                                        <template #display>{{ ledgerAccounts.find(a => a.id === form.ledger_account_id)?.name ?? '—' }}</template>
                                    </EditableTextField>
                                    <div data-tour="product.bundle">
                                        <h3 class="text-xs font-semibold mb-1 text-slate-500 dark:text-slate-400">Bundel</h3>
                                        <div class="flex items-center gap-3">
                                            <SwitchComponent v-model="form.bundle" />
                                            <span class="text-sm text-gray-600 dark:text-slate-400">
                                                <template v-if="form.bundle">Dit is een gebundeld product (geen
                                                    serienummer vereist)</template>
                                                <template v-else>Normaal product</template>
                                            </span>
                                        </div>
                                        <p v-if="form.errors.bundle" class="text-sm text-red-600 dark:text-red-400 mt-1">{{
                                            form.errors.bundle }}</p>
                                    </div>
                                </div>
                                <!-- Right column -->
                                <div class="flex flex-col gap-6 md:pl-8 md:border-l md:border-gray-200/70 dark:md:border-slate-700/70">
                                    <EditableTextField v-model="form.typical_certificate_days" type="input" data-tour="product.certificate"
                                        label="Typische certificeringstermijn (dagen)"
                                        :error="form.errors.typical_certificate_days"
                                        @revert="form.clearErrors('typical_certificate_days')">
                                        <template #label-suffix>
                                            <InformationCircleIcon
                                                class="inline h-4 w-4 text-gray-400 ml-1 cursor-pointer" v-tooltip="{
                                                    html: true,
                                                    content: `<span class='block w-80'>Het standaard aantal dagen waarmee de keuringsdatum van een machine vooruitgeschoven wordt bij een succesvolle keuring. Laat dit leeg om de termijn van het type (${product.product_type.name}, ${product.product_type.typical_certificate_days ?? 0} dagen) te gebruiken. Als je hier iets invult overschrijft dat de waarde die op het type is ingesteld.</span>`
                                                }" />
                                        </template>
                                    </EditableTextField>
                                    <EditableTextField v-model="form.part_no" type="input" label="Artikelnummer"
                                        :error="form.errors.part_no" @revert="form.clearErrors('part_no')" />
                                    <div v-if="hasPermission('product.view_prices')">
                                        <EditableTextField v-model="form.purchase_price" type="input"
                                            inputType="currency" label="Inkoopprijs" :error="form.errors.purchase_price"
                                            @revert="form.clearErrors('purchase_price')" />
                                    </div>
                                    <div :class="{ 'pb-4 border-b-1 border-b-gray-200/70 dark:border-b-slate-700/70': !form.bundle }">
                                        <h3 class="text-xs font-semibold mb-1 text-slate-500 dark:text-slate-400">Actief</h3>
                                        <div class="flex items-center gap-3">
                                            <SwitchComponent v-model="form.active" />
                                            <span class="text-sm text-gray-600 dark:text-slate-400">
                                                <template v-if="form.active">Product is actief</template>
                                                <template v-else>Product is inactief</template>
                                            </span>
                                        </div>
                                        <p v-if="form.errors.active" class="text-sm text-red-600 dark:text-red-400 mt-1">{{
                                            form.errors.active }}</p>
                                    </div>
                                    <div v-if="!form.bundle" data-tour="product.registable">
                                        <h3 class="text-xs font-semibold mb-1 text-slate-500 dark:text-slate-400">Registreerbaar</h3>
                                        <div class="flex items-center gap-3">
                                            <SwitchComponent v-model="form.registable" />
                                            <span class="text-sm text-gray-600 dark:text-slate-400">
                                                <template v-if="form.registable">Machines van dit product krijgen een
                                                    serienummer</template>
                                                <template v-else>Machines van dit product hebben geen
                                                    serienummer</template>
                                            </span>
                                        </div>
                                        <p v-if="form.errors.registable" class="text-sm text-red-600 dark:text-red-400 mt-1">{{
                                            form.errors.registable }}</p>
                                    </div>
                                </div>
                            </div>
                            <CustomFieldsComponent v-if="customFields.length" model-type="product"
                                :model-id="product.id" :custom-fields="customFields"
                                :can-edit="hasPermission('customfield.update')" class="mt-6" />
                            <ModuleBlocks :blocks="moduleBlocks" class="mt-6" />
                            <!-- Attribute values -->
                            <div v-if="productAttributes.length" data-tour="product.attributes" class="mt-6 border-t border-gray-100 dark:border-slate-800 pt-4">
                                <SectionHeader :icon="TagIcon" title="Kenmerken"
                                    subtitle="Eigenschappen waarop dit product te onderscheiden is." chapter="attributes" />
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div v-for="attr in productAttributes" :key="attr.id">
                                        <EditableTextField type="combobox"
                                            :model-value="selectedValues[attr.id] ?? null" :label="attr.name"
                                            :options="attr.values.map(v => ({ id: v.id, name: v.value }))"
                                            @update:model-value="(val) => setAttributeValue(attr.id, val)">
                                            <template #display>
                                                {{attr.values.find(v => v.id === selectedValues[attr.id])?.value ??
                                                    '—'}}
                                            </template>
                                        </EditableTextField>
                                    </div>
                                </div>
                            </div>
                        </BoxComponent>
                    </template>
                    <template #sidebar>
                        <BoxComponent class="mt-4 md:mt-0" data-tour="product.images">
                            <ImageUploadComponent :existing="product.images" :imageable-id="product.id"
                                imageable-type="\App\Models\Product" />
                            <button v-if="hasPermission('image.upload') && hasPermission('image.update')" @click="openGoogleImagesDialog"
                                class="mt-2 w-full flex items-center justify-center gap-2 text-sm text-blue-600 dark:text-blue-400 border border-blue-300 dark:border-blue-700 rounded-md px-3 py-2 hover:bg-blue-50 dark:hover:bg-blue-900/20">
                                <MagnifyingGlassIcon class="h-4 w-4" />
                                Zoek op Google Afbeeldingen
                            </button>
                        </BoxComponent>
                        <BoxComponent class="mt-4" data-tour="product.timeline">
                            <SectionHeader :icon="HistoryIcon" title="Geschiedenis"
                                subtitle="Alles wat er met dit product gebeurd is, op volgorde." chapter="timeline" />
                            <TimelineComponent v-if="product.activities?.length" :activities="product.activities" subject-type="App\Models\Product" />
                            <p v-else class="text-sm text-gray-400 dark:text-slate-500">Nog niets gebeurd.</p>
                        </BoxComponent>
                    </template>
                </TwoThirdsOneThird>
            </template>

            <!-- Chapter 1: Machines -->
            <template #chapter-1>
                <div>
                    <BoxComponent v-if="hasPermission('asset.read') || hasPermission('asset.create')" data-tour="product.machines">
                        <SectionHeader :icon="PuzzlePieceIcon" title="Machines"
                            subtitle="De machines die op dit product gebaseerd zijn." chapter="assets" border>
                            <template v-if="hasPermission('asset.create')" #actions>
                                <button @click="addAssetDrawerOpen = true"
                                    class="text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-200 cursor-pointer"
                                    v-tooltip="'Nieuwe machine toevoegen'">
                                    <PlusIcon class="size-4" />
                                </button>
                            </template>
                        </SectionHeader>
                        <AssetListComponent v-if="product.assets.length" :assets="product.assets" class="mt-2" />
                        <p v-else class="text-sm text-gray-400 italic mt-3">Geen machines gekoppeld.</p>
                    </BoxComponent>
                </div>
            </template>

            <!-- Chapter 2: Gerelateerde producten -->
            <template #chapter-2>
                <div>
                    <BoxComponent v-if="hasPermission('productable.read')" data-tour="product.relations">
                        <SectionHeader :icon="LinkIcon" title="Gerelateerde producten"
                            subtitle="Onderdelen en toebehoren die bij dit product horen." chapter="products" border>
                            <template v-if="hasPermission('productable.create') && eligibleChildProducts.length"
                                #actions>
                                <button @click="addingRelation = !addingRelation" data-tour="product.relations.add"
                                    class="flex size-9 items-center justify-center rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-lavoro-blue dark:text-blue-400 shadow-sm hover:bg-gray-50 dark:hover:bg-slate-800 cursor-pointer"
                                    v-tooltip="'Gerelateerd product toevoegen'">
                                    <PlusIcon class="size-4" />
                                </button>
                            </template>
                        </SectionHeader>
                        <!-- Add form -->
                        <div v-auto-animate>
                            <div v-if="addingRelation"
                                class="mt-3 mb-3 p-3 border border-gray-200 dark:border-slate-700 rounded-md bg-gray-50 dark:bg-slate-800 space-y-2">
                                <div class="flex gap-2 flex-wrap">
                                    <div class="flex-1 min-w-40">
                                        <label class="block text-xs text-gray-500 dark:text-slate-400 mb-1">Gerelateerd product</label>
                                        <ComboBox :options="eligibleChildProducts"
                                            v-model="newRelation.child_product_id" placeholder="Selecteer product" />
                                    </div>
                                    <div class="flex-1 min-w-32">
                                        <label class="block text-xs text-gray-500 dark:text-slate-400 mb-1">Relatietype</label>
                                        <ComboBox :options="productRelations" v-model="newRelation.product_relation_id"
                                            placeholder="Selecteer type" />
                                    </div>
                                    <div class="w-20">
                                        <label class="block text-xs text-gray-500 dark:text-slate-400 mb-1">Aantal</label>
                                        <input type="number" min="1" v-model.number="newRelation.quantity"
                                            :disabled="newRelation.flex_quantity"
                                            class="block w-full border-0 rounded-md bg-white dark:bg-slate-900 py-1.5 pl-2 text-gray-900 dark:text-slate-100 ring-1 ring-inset ring-gray-300 dark:ring-slate-600 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 disabled:bg-gray-100 disabled:text-gray-400 dark:disabled:bg-slate-800 sm:text-sm sm:leading-6" />
                                    </div>
                                    <div class="flex flex-col">
                                        <label class="block text-xs text-gray-500 dark:text-slate-400 mb-1"
                                            v-tooltip="'Het aantal wordt pas ingevuld als de bundel verkocht wordt, bijvoorbeeld het aantal zonnepanelen bij één omvormer.'">
                                            Vrij aantal
                                        </label>
                                        <SwitchComponent v-model="newRelation.flex_quantity" />
                                    </div>
                                    <div class="flex flex-col">
                                        <label class="block text-xs text-gray-500 dark:text-slate-400 mb-1">Verplicht</label>
                                        <SwitchComponent v-model="newRelation.is_required" />
                                    </div>
                                </div>
                                <div class="flex gap-2 justify-end">
                                    <button @click="addingRelation = false"
                                        class="px-3 py-1 bg-gray-200 dark:bg-slate-700 text-gray-700 dark:text-slate-300 rounded text-xs hover:bg-gray-300 dark:hover:bg-slate-600">
                                        Annuleren
                                    </button>
                                    <button @click="submitNewRelation"
                                        class="px-3 py-1 bg-blue-600 text-white rounded text-xs hover:bg-blue-700">
                                        Opslaan
                                    </button>
                                </div>
                            </div>
                        </div>
                        <PageNotice v-if="inactiveRequiredParts.length" tone="warning" :icon="TriangleAlertIcon"
                            :title="inactiveRequiredParts.length > 1 ? 'Verplichte onderdelen zijn inactief' : 'Een verplicht onderdeel is inactief'"
                            :text="inactiveRequiredWarning" class="mt-3" />
                        <p v-if="!childProducts.length && !parentProducts.length && !addingRelation"
                            class="text-sm text-gray-400 italic mt-3">
                            Geen gerelateerde producten.
                        </p>
                        <!-- What this product is made of -->
                        <table v-if="childProducts.length" class="w-full text-sm mt-3">
                            <thead>
                                <tr class="text-xs text-gray-500 dark:text-slate-400 bg-gray-50 dark:bg-slate-800/60">
                                    <th class="w-28 text-left py-2 pl-3 font-medium rounded-l-md">Onderdelen</th>
                                    <th class="text-left py-2 font-medium">Product</th>
                                    <th class="text-left py-2 font-medium">Type</th>
                                    <th class="w-20 text-center py-2 font-medium">Aantal</th>
                                    <th class="w-20 text-center py-2 font-medium">Serienr.</th>
                                    <th class="w-20 text-center py-2 font-medium">Verplicht</th>
                                    <th class="w-16 py-2 pr-3 rounded-r-md"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template v-for="rel in childProducts" :key="rel.productable_id">
                                    <tr v-if="editingId === rel.productable_id" class="border-b border-gray-100 dark:border-slate-800 bg-gray-50 dark:bg-slate-800">
                                        <td class="py-2 pl-6"><BoxIcon class="size-5 text-lavoro-blue dark:text-blue-400" /></td>
                                        <td class="py-2 pr-2">{{ rel.name }}</td>
                                        <td class="py-2 pr-2">
                                            <ComboBox :options="productRelations" v-model="editForm.product_relation_id"
                                                placeholder="Selecteer type" />
                                        </td>
                                        <td class="py-2 pr-2">
                                            <div class="flex items-center gap-2">
                                                <input type="number" min="1" v-model.number="editForm.quantity"
                                                    :disabled="editForm.flex_quantity"
                                                    class="block w-16 flex-none border-0 rounded-md bg-white dark:bg-slate-900 py-1 pl-2 text-gray-900 dark:text-slate-100 ring-1 ring-inset ring-gray-300 dark:ring-slate-600 focus:ring-2 focus:ring-inset focus:ring-indigo-600 disabled:bg-gray-100 disabled:text-gray-400 dark:disabled:bg-slate-800 sm:text-sm" />
                                                <SwitchComponent v-model="editForm.flex_quantity"
                                                    v-tooltip="'Vrij aantal: pas invullen bij verkoop'" />
                                            </div>
                                        </td>
                                        <td class="py-2 text-center">
                                            <YesNoMark :value="rel.requires_serial" />
                                        </td>
                                        <td class="py-2 text-center">
                                            <SwitchComponent v-model="editForm.is_required" />
                                        </td>
                                        <td class="py-2 pr-3 text-right">
                                            <div class="flex justify-end gap-1">
                                                <button @click="cancelEdit"
                                                    class="px-2 py-0.5 bg-gray-200 dark:bg-slate-700 text-gray-700 dark:text-slate-300 rounded text-xs hover:bg-gray-300 dark:hover:bg-slate-600">Annuleren</button>
                                                <button @click="saveEdit"
                                                    class="px-2 py-0.5 bg-blue-600 text-white rounded text-xs hover:bg-blue-700">Opslaan</button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-else class="border-b border-gray-100 dark:border-slate-800">
                                        <td class="py-2 pl-6"><BoxIcon class="size-5 text-lavoro-blue dark:text-blue-400" /></td>
                                        <td class="py-2 pr-2">
                                            <RelatedProductName :relation="rel" />
                                        </td>
                                        <td class="py-2 text-gray-700 dark:text-slate-300">
                                            {{ relationName(rel) }}
                                        </td>
                                        <td class="py-2 text-center font-semibold">
                                            <span v-if="rel.flex_quantity" class="text-xs text-indigo-600 dark:text-indigo-400">Vrij</span>
                                            <span v-else>{{ rel.quantity }}</span>
                                        </td>
                                        <td class="py-2 text-center">
                                            <YesNoMark :value="rel.requires_serial" />
                                        </td>
                                        <td class="py-2 text-center">
                                            <YesNoMark :value="rel.is_required" />
                                        </td>
                                        <td class="py-2 pr-3 text-right">
                                            <div class="flex justify-end gap-2">
                                                <button v-if="hasPermission('productable.update')"
                                                    @click="startEdit(rel)" class="text-gray-400 hover:text-gray-600 dark:hover:text-slate-400">
                                                    <PencilIcon class="size-4" />
                                                </button>
                                                <button v-if="hasPermission('productable.delete')"
                                                    @click="removeRelation(rel.productable_id)"
                                                    class="text-red-400 hover:text-red-600 dark:hover:text-red-400">
                                                    <TrashIcon class="size-4" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <p v-if="eligibleChildProducts.length === 0 && !childProducts.length"
                            class="text-xs text-gray-400 mt-1">
                            Dit producttype heeft geen subtypen, dus er kunnen geen gerelateerde producten worden
                            toegevoegd.
                        </p>
                        <!-- What this product is a part of -->
                        <table v-if="parentProducts.length" data-tour="product.relations.parents" class="w-full text-sm" :class="childProducts.length ? 'mt-6' : 'mt-3'">
                            <thead>
                                <tr class="text-xs text-gray-500 dark:text-slate-400 bg-gray-50 dark:bg-slate-800/60">
                                    <th class="w-28 text-left py-2 pl-3 font-medium rounded-l-md">Onderdeel van</th>
                                    <th class="text-left py-2 font-medium">Product</th>
                                    <th class="text-left py-2 font-medium">Type</th>
                                    <th class="w-20 text-center py-2 font-medium">Aantal</th>
                                    <th class="w-24 text-center py-2 pr-3 font-medium rounded-r-md">Verplicht</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="rel in parentProducts" :key="rel.productable_id" class="border-b border-gray-100 dark:border-slate-800">
                                    <td class="py-2 pl-6"><BoxIcon class="size-5 text-lavoro-blue dark:text-blue-400" /></td>
                                    <td class="py-2 pr-2">
                                        <RelatedProductName :relation="rel" />
                                    </td>
                                    <td class="py-2 text-gray-700 dark:text-slate-300">
                                        {{ relationName(rel) }}
                                    </td>
                                    <td class="py-2 text-center font-semibold">
                                        <span v-if="rel.flex_quantity" class="text-xs text-indigo-600 dark:text-indigo-400">Vrij</span>
                                        <span v-else>{{ rel.quantity }}</span>
                                    </td>
                                    <td class="py-2 pr-3 text-center">
                                        <YesNoMark :value="rel.is_required" />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </BoxComponent>
                    <BoxComponent v-if="hasPermission('productable.read') && shownTree.length" class="mt-4" data-tour="product.tree">
                        <SectionHeader :icon="NetworkIcon" color="blue" title="Productboom" border
                            :subtitle="treeSubtitle" />
                        <ul class="mt-3 space-y-3 text-sm">
                            <ProductTreeNode v-for="root in shownTree" :key="root.key" :node="root" />
                        </ul>
                    </BoxComponent>
                </div>
            </template>

            <!-- Chapter 3: Documenten -->
            <template #chapter-3>
                <div data-tour="product.documents">
                    <DocumentUploadComponent :existing="product.documents" :documentable-id="product.id"
                        documentable-type="\App\Models\Product" />
                </div>
            </template>

            <!-- Chapter 4: Leveranciers -->
            <template #chapter-4>
                <div>
                    <SupplierLinks data-tour="product.suppliers" :base="`/products/${product.id}/suppliers`" :links="productSuppliers"
                        :all-suppliers="allSuppliers" :suppliers-use-ajax="suppliersUseAjax"
                        :can-update="hasPermission('product.update')" subtitle="Bij wie dit product ingekocht kan worden." />
                </div>
            </template>

            <!-- Montage (wie het product mag wijzigen), dan Offertes (alleen met de module offertes) -->
            <template v-if="installationMaterials" #chapter-5>
                <ProductMaterialDefaults :product-id="product.id" :defaults="installationMaterials" purpose="installation"
                    :optional-parts="optionalChildProducts" :all-materials="allMaterials"
                    :materials-use-ajax="materialsUseAjax" data-tour="product.installation" />
            </template>
            <template v-if="materialDefaults" #[`chapter-${quotesChapter}`]>
                <ProductMaterialDefaults :product-id="product.id" :defaults="materialDefaults"
                    :prompts="materialDefaultPrompts" :source="product.quote_materials" :sources="quoteMaterialSources"
                    :all-materials="allMaterials" :materials-use-ajax="materialsUseAjax" data-tour="product.quotes" />
            </template>
        </ChapterContents>
    </ChaptersComponent>

    <!-- Google Images dialog -->
    <div v-if="googleDialog.open" class="fixed inset-0 bg-black bg-opacity-60 flex items-center justify-center z-50"
        @click.self="googleDialog.open = false">
        <div class="bg-white dark:bg-slate-800 rounded-lg shadow-xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-base font-semibold">Afbeelding via Google importeren</h2>
                <button @click="googleDialog.open = false" class="text-gray-400 hover:text-gray-600 dark:hover:text-slate-400">✕</button>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-400 mb-3">
                Google Afbeeldingen wordt geopend in een nieuw tabblad. Klik met de rechtermuisknop op een afbeelding en
                kies
                <strong>"Afbeeldingsadres kopiëren"</strong> (URL) of <strong>"Afbeelding kopiëren"</strong> (plak
                direct
                hieronder met Ctrl+V).
            </p>
            <a :href="googleDialog.searchUrl" target="_blank" rel="noopener noreferrer"
                class="inline-flex items-center gap-2 text-sm text-blue-600 dark:text-blue-400 underline mb-4">
                <MagnifyingGlassIcon class="h-4 w-4" />
                Open Google Afbeeldingen: {{ product.brand.name }} {{ product.model }}
            </a>
            <div class="mt-2">
                <label class="block text-xs text-gray-500 dark:text-slate-400 mb-1">Afbeeldings-URL of geplakte afbeelding</label>
                <div class="relative">
                    <input v-model="googleDialog.url" type="text"
                        placeholder="https://... of Ctrl+V om een gekopieerde afbeelding te plakken"
                        class="w-full rounded-md border-gray-300 dark:border-slate-600 text-sm focus:ring-indigo-500 focus:border-indigo-500 pr-10"
                        @paste.prevent="handleImagePaste" />
                    <span v-if="googleDialog.pastedPreview"
                        class="absolute right-2 top-1/2 -translate-y-1/2 text-green-500 text-xs font-semibold">✓
                        afbeelding</span>
                </div>
                <div v-if="googleDialog.pastedPreview" class="mt-2">
                    <img :src="googleDialog.pastedPreview" class="max-h-20 rounded border border-gray-200 dark:border-slate-700"
                        alt="Voorbeeld" />
                </div>
            </div>
            <div v-if="googleDialog.error" class="text-red-500 text-xs mt-2">{{ googleDialog.error }}</div>
            <div class="flex justify-end gap-2 mt-4">
                <button @click="googleDialog.open = false"
                    class="px-3 py-1.5 text-sm bg-gray-100 dark:bg-slate-800 text-gray-700 dark:text-slate-300 rounded-md hover:bg-gray-200 dark:hover:bg-slate-700">Annuleren</button>
                <button @click="importGoogleImage" :disabled="!googleDialog.url || googleDialog.importing"
                    class="px-3 py-1.5 text-sm bg-lavoro-blue text-white rounded-md hover:opacity-90 disabled:opacity-50">
                    {{ googleDialog.importing ? 'Bezig…' : 'Importeren' }}
                </button>
            </div>
        </div>
    </div>

    <AssetCreateDrawer v-model="addAssetDrawerOpen" :product="machineOption" :all-customers="allCustomers"
        :customers-use-ajax="customersUseAjax" :bundle-parts-by-product="bundlePartsByProduct" />
</template>

<script setup>
import BoxComponent from '@/Components/BoxComponent.vue';
import TwoThirdsOneThird from '@/Layouts/TwoThirdsOneThird.vue';
import ImageUploadComponent from '@/Components/ImageUploadComponent.vue';
import DocumentUploadComponent from '@/Components/DocumentUploadComponent.vue';
import ChaptersComponent from '@/Components/Chapters/ChaptersComponent.vue';
import ChapterHeaders from '@/Components/Chapters/ChapterHeaders.vue';
import ChapterHeader from '@/Components/Chapters/ChapterHeader.vue';
import ProductMaterialDefaults from '@/Components/Products/ProductMaterialDefaults.vue';
import SupplierLinks from '@/Components/Suppliers/SupplierLinks.vue';
import ProductTreeNode from '@/Components/Products/ProductTreeNode.vue';
import RelatedProductName from '@/Components/Products/RelatedProductName.vue';
import YesNoMark from '@/Components/UI/YesNoMark.vue';
import PageNotice from '@/Components/UI/PageNotice.vue';
import ChapterContents from '@/Components/Chapters/ChapterContents.vue';
import { CubeIcon, PuzzlePieceIcon, InformationCircleIcon, LinkIcon, TrashIcon, PlusIcon, PencilIcon, MagnifyingGlassIcon, FingerPrintIcon, TagIcon } from '@heroicons/vue/24/outline';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import SwitchComponent from '@/Components/UI/SwitchComponent.vue';
import { computed, ref, reactive, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import axios from 'axios';
import ComboBox from '@/Components/UI/ComboBox.vue';
import AssetListComponent from '@/Components/AssetListComponent.vue';
import EditableTextField from '@/Components/UI/EditableTextField.vue';
import AssetCreateDrawer from '@/Components/Assets/AssetCreateDrawer.vue';
import CustomFieldsComponent from '@/Components/CustomFieldsComponent.vue';
import ModuleBlocks from '@/Components/ModuleBlocks.vue';
import { hasPermission, nlDate } from '@/Utilities/Utilities';
import BadgeComponent from '@/Components/UI/BadgeComponent.vue';
import TourButton from '@/Components/Tour/TourButton.vue'
import { remembered, temporarily, useTour } from '@/Composables/useTour'
import { exampleProductTree } from '@/Tours/examples'
import BreadcrumbComponent from '@/Components/UI/BreadcrumbComponent.vue';
import TitleValueIconComponent from '@/Components/UI/TitleValueIconComponent.vue';
import { CalendarArrowDownIcon, CalendarArrowUpIcon, CalendarIcon, ClockIcon, EuroIcon, HashIcon, HistoryIcon, BoxIcon, NetworkIcon, TriangleAlertIcon } from '@lucide/vue';
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue';
import { imageFileUrl } from '@/Utilities/imageFiles.js';

const props = defineProps({
    product: {
        type: Object,
        required: true
    },
    allCustomers: {
        type: Array,
        required: true
    },
    customersUseAjax: { type: Boolean, default: false },
    customFields: {
        type: Array,
        default: () => [],
    },
    /** What the customer's branch modules add to this page; see ModuleBlocks. */
    moduleBlocks: { type: Array, default: () => [] },
    productTypes: { type: Array, default: () => [] },
    ledgerAccounts: { type: Array, default: null },
    productRelations: { type: Array, default: () => [] },
    eligibleChildProducts: { type: Array, default: () => [] },
    childProducts: { type: Array, default: () => [] },
    parentProducts: { type: Array, default: () => [] },
    productTree: { type: Array, default: () => [] },
    bundlePartsByProduct: { type: Object, default: () => ({}) },
    productAttributes: { type: Array, default: () => [] },
    selectedAttributeValues: { type: Object, default: () => ({}) },
    productSuppliers: { type: Array, default: () => [] },
    allSuppliers: { type: Array, default: () => [] },
    suppliersUseAjax: { type: Boolean, default: false },
    /** Null for whoever may not change the product; the Montage chapter is then left out. */
    installationMaterials: { type: Array, default: null },
    /** Null without the quotes module or the right to set them; the chapter is then left out. */
    materialDefaults: { type: Array, default: null },
    materialDefaultPrompts: { type: Array, default: () => [] },
    quoteMaterialSources: { type: Array, default: () => [] },
    /** The material picker's catalogue, for either chapter: whole when short, else searched. */
    allMaterials: { type: Array, default: () => [] },
    materialsUseAjax: { type: Boolean, default: false },
    machineOption: { type: Object, required: true },
});


const form = useForm({
    description: props.product.description,
    id: props.product.id,
    model: props.product.model,
    brand_id: props.product.brand.id,
    product_type_id: props.product.product_type.id,
    start_sell: props.product.start_sell,
    end_sell: props.product.end_sell,
    typical_certificate_days: props.product.typical_certificate_days,
    retail_price: props.product.retail_price,
    purchase_price: props.product.purchase_price,
    part_no: props.product.part_no,
    bundle: props.product.bundle ?? false,
    registable: props.product.registable ?? true,
    active: props.product.active ?? true,
    warranty: props.product.warranty,
    ledger_account_id: props.product.ledger_account_id,
});

const chapters = [
    'Overzicht',
    `Machines (${props.product.assets.length})`,
    `Gerelateerde producten (${props.childProducts.length + props.parentProducts.length})`,
    `Documenten (${props.product.documents.length})`,
    `Leveranciers (${props.productSuppliers.length})`,
    ...(props.installationMaterials ? [`Montage (${props.installationMaterials.length})`] : []),
    ...(props.materialDefaults ? [`Offertes (${props.materialDefaults.length})`] : []),
]

const quotesChapter = props.installationMaterials ? 6 : 5

/** A material needed to install this product may be left out when one of these comes along. */
const optionalChildProducts = computed(() => props.childProducts.filter(rel => !rel.is_required))

const activeChapter = ref(0)
const exampleTree = ref(null)
const shownTree = computed(() => exampleTree.value ?? props.productTree)
const treeSubtitle = computed(() => {
    if (exampleTree.value) return 'Een voorbeeld: dit product zit nog in geen productboom.'

    return shownTree.value.length > 1
        ? `Dit product zit in ${shownTree.value.length} productbomen, elk vanaf het bovenste product.`
        : 'De hele boom waar dit product in zit, vanaf het bovenste product.'
})

/**
 * The product rondleiding opens the tab it talks about, and turns back to the tab
 * that was open once the chapter ends. A product in no product tree gets a made-up
 * one while the rondleiding shows the tree; it is never saved.
 */
const openTab = (index) => {
    activeChapter.value = index
}

useTour('product', {
    rememberChapter: () => remembered(activeChapter),
    openOverview: () => openTab(0),
    openMachines: () => openTab(1),
    openRelations: () => openTab(2),
    openDocuments: () => openTab(3),
    openSuppliers: () => openTab(4),
    openInstallation: () => openTab(5),
    openQuotes: () => openTab(quotesChapter),
    showExampleTree: () => props.productTree.length ? null : temporarily(exampleTree, exampleProductTree(props.product)),
})
watch([
    () => form.model,
    () => form.description,
    () => form.typical_certificate_days,
    () => form.retail_price,
    () => form.purchase_price,
    () => form.part_no,
    () => form.product_type_id,
    () => form.bundle,
    () => form.registable,
    () => form.active,
    () => form.warranty,
    () => form.ledger_account_id,
], () => {
    form.patch(`/products/${props.product.id}`, { preserveScroll: true });
});

const addAssetDrawerOpen = ref(false);

const selectedValues = reactive({ ...props.selectedAttributeValues })

function setAttributeValue(attribute_id, value_id) {
    selectedValues[attribute_id] = value_id
    router.post('/productattributevalueables', {
        product_id: props.product.id,
        product_attribute_id: attribute_id,
        product_attribute_value_id: value_id,
    }, { preserveScroll: true })
}

const addingRelation = ref(false)
const newRelation = reactive({
    child_product_id: null,
    product_relation_id: null,
    quantity: 1,
    flex_quantity: false,
    is_required: false,
})



function submitNewRelation() {
    router.post('/productables', {
        product_id: props.product.id,
        child_product_id: newRelation.child_product_id,
        product_relation_id: newRelation.product_relation_id,
        quantity: newRelation.quantity,
        flex_quantity: newRelation.flex_quantity,
        is_required: newRelation.is_required,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            addingRelation.value = false
            newRelation.child_product_id = null
            newRelation.product_relation_id = null
            newRelation.quantity = 1
            newRelation.flex_quantity = false
            newRelation.is_required = false
        },
    })
}

function removeRelation(productableId) {
    router.delete(`/productables/${productableId}`, { preserveScroll: true })
}

const editingId = ref(null)
const editForm = reactive({ product_relation_id: null, quantity: 1, flex_quantity: false, is_required: false })

/** Required parts are made with every new machine of this product, inactive or not. */
const inactiveRequiredParts = computed(() => props.childProducts.filter(rel => rel.is_required && !rel.active))

const inactiveRequiredWarning = computed(() => {
    const several = inactiveRequiredParts.value.length > 1
    const names = new Intl.ListFormat('nl').format(inactiveRequiredParts.value.map(rel => rel.name))

    return several
        ? `${names} worden nog wel bij elke nieuwe machine van dit product meegemaakt. Maak ze weer actief, zet ze op optioneel of haal ze eraf.`
        : `${names} wordt nog wel bij elke nieuwe machine van dit product meegemaakt. Maak het weer actief, zet het op optioneel of haal het eraf.`
})

function relationName(rel) {
    return props.productRelations.find(relation => relation.id === rel.product_relation_id)?.name ?? '—'
}

function startEdit(rel) {
    editingId.value = rel.productable_id
    editForm.product_relation_id = rel.product_relation_id
    editForm.quantity = rel.quantity
    editForm.flex_quantity = rel.flex_quantity
    editForm.is_required = rel.is_required
}

function cancelEdit() {
    editingId.value = null
}

function saveEdit() {
    router.patch(`/productables/${editingId.value}`, {
        product_relation_id: editForm.product_relation_id,
        quantity: editForm.quantity,
        flex_quantity: editForm.flex_quantity,
        is_required: editForm.is_required,
    }, {
        preserveScroll: true,
        onSuccess: () => { editingId.value = null },
    })
}

const googleDialog = reactive({
    open: false,
    url: '',
    error: null,
    importing: false,
    searchUrl: '',
    pastedPreview: null,
})

function openGoogleImagesDialog() {
    const query = encodeURIComponent(`${props.product.brand.name} ${props.product.model}`)
    googleDialog.searchUrl = `https://www.google.com/search?q=${query}&tbm=isch`
    googleDialog.open = true
    googleDialog.url = ''
    googleDialog.error = null
    googleDialog.importing = false
    googleDialog.pastedPreview = null
}

function handleImagePaste(event) {
    const items = event.clipboardData?.items ?? []
    for (const item of items) {
        if (item.type.startsWith('image/')) {
            const file = item.getAsFile()
            const reader = new FileReader()
            reader.onload = (e) => {
                googleDialog.url = e.target.result
                googleDialog.pastedPreview = e.target.result
            }
            reader.readAsDataURL(file)
            return
        }
    }
    // Fallback: plain text URL pasted
    const text = event.clipboardData?.getData('text') ?? ''
    googleDialog.url = text
    googleDialog.pastedPreview = null
}

async function importGoogleImage() {
    googleDialog.importing = true
    googleDialog.error = null

    try {
        await axios.post('/images/import-from-url', {
            url: googleDialog.url,
            imageable_id: props.product.id,
            imageable_type: '\\App\\Models\\Product',
            name: `${props.product.brand.name} ${props.product.model}`,
        })
        googleDialog.open = false
        router.reload({ preserveScroll: true })
    } catch (e) {
        googleDialog.importing = false
        googleDialog.error = e.response?.data?.message ?? 'De afbeelding kon niet worden geïmporteerd.'
    }
}

</script>
