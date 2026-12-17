<template>
    <div v-if="!isMonteurView" class="flex flex-wrap items-center gap-x-2">
        <div class="min-w-0 flex-1">
            <Link href="/serviceorders" class="text-slate-400 text-sm font-medium inline">Werkbonnen</Link>
            <ChevronRightIcon class="size-4 text-gray-400 mx-2 inline" />
            <span class="text-slate-800 dark:text-slate-200 font-bold text-sm inline">Werkbon #{{ serviceOrder.id }}<template
                    v-if="serviceOrder.order_date"> van {{ nlDate(serviceOrder.order_date) }}</template>
                voor {{ serviceOrder.customer.name }}</span>
        </div>
        <TourButton tour="werkbon" class="shrink-0" />
        <div class="hidden shrink-0 min-[1400px]:block">
            <ButtonGroup>
                <ServiceOrderTypeMenu v-if="mayChangeType" v-model="form.type" :options="typeOptions"
                    data-tour="werkbon.type" />
                <PlanInPlannerButton :serviceorder="serviceOrder" variant="button" />
                <RunMacroMenu :macros="shownMacros" @run="runMacro" />
                <PillButton v-if="canMakeQuotes()" title="Offerte maken"
                    class="text-gray-700 hover:bg-gray-50 dark:text-slate-200 dark:hover:bg-slate-700"
                    @click="quoteDrawerOpen = true">
                    <FilePen class="size-5" />
                    Offerte maken
                </PillButton>
                <PillButton v-if="mayCopy" title="Werkbon kopiëren" data-tour="werkbon.copy"
                    @click="copyDialogOpen = true">
                    <CopyIcon class="size-5" />
                </PillButton>
                <PillButton v-if="mayDelete" title="Werkbon verwijderen"
                    class="text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-slate-700" @click="deleteServiceOrder">
                    <TrashIcon class="size-5" />
                </PillButton>
            </ButtonGroup>
        </div>
        <DropdownMenu v-if="hasActions" ref="moreMenu" class="shrink-0 min-[1400px]:hidden" placement="bottom-end"
            width-class="w-64" title="Meer acties" :button-class="moreButtonClass">
            <template #button>
                <EllipsisHorizontalIcon class="size-5" />
            </template>
            <ServiceOrderTypeMenu v-if="mayChangeType" v-model="form.type" :options="typeOptions" section
                data-tour="werkbon.type" />
            <RunMacroMenu :macros="shownMacros" section @run="runMacro" />
            <DropdownMenuSection>
                <PlanInPlannerButton :serviceorder="serviceOrder" variant="menu" />
                <DropdownMenuItem v-if="canMakeQuotes()" @click="quoteDrawerOpen = true">
                    <FilePen class="size-4" />
                    Offerte maken
                </DropdownMenuItem>
                <DropdownMenuItem v-if="mayCopy" data-tour="werkbon.copy" @click="copyDialogOpen = true">
                    <CopyIcon class="size-4" />
                    Werkbon kopiëren
                </DropdownMenuItem>
                <DropdownMenuItem v-if="mayDelete" danger @click="deleteServiceOrder">
                    <TrashIcon class="size-4" />
                    Werkbon verwijderen
                </DropdownMenuItem>
            </DropdownMenuSection>
        </DropdownMenu>
        <RunMacroDialog ref="macroDialog" :service-order-id="serviceOrder.id" :macros="shownMacros" :locations="macroLocations" />
        <QuoteCreateDrawer v-if="canMakeQuotes()" v-model="quoteDrawerOpen"
            :origin="{ kind: 'serviceorder', id: serviceOrder.id }" />
    </div>
    <div class="flex flex-col sm:flex-row sm:flex-wrap items-start sm:items-center gap-2" data-tour="werkbon.top"
        :class="isMonteurView ? 'mx-auto mb-4 max-w-3xl' : 'my-4'">
        <template v-if="!isMonteurView">
            <h1 class="shrink-0 text-2xl font-bold">
                Werkbon #{{ serviceOrder.id }}
            </h1>
            <input v-if="mayEditTitle" :value="form.title" placeholder="Titel toevoegen" aria-label="Titel van de werkbon"
                data-tour="werkbon.title" maxlength="255"
                class="-ml-2 field-sizing-content min-w-40 max-w-full rounded-md border-0 bg-transparent px-2 py-0.5 text-2xl font-bold text-gray-600 ring-0 transition placeholder:font-normal placeholder:text-gray-300 hover:ring-1 hover:ring-gray-200 focus:bg-white focus:ring-2 focus:ring-lavoro-blue sm:ml-0 sm:max-w-xl dark:text-slate-300 dark:placeholder:text-slate-600 dark:hover:ring-slate-700 dark:focus:bg-slate-900"
                @change="saveTitle" @keydown.enter="$event.target.blur()" />
            <span v-else-if="serviceOrder.title" class="text-2xl font-bold text-gray-600 dark:text-slate-300">
                {{ serviceOrder.title }}
            </span>
            <BadgeComponent color="blue" :hasDot="false" v-if="serviceOrder.service_order_stage" class="max-md:hidden">
                {{ serviceOrder.service_order_stage.name }}
            </BadgeComponent>
            <BadgeComponent color="purple" :hasDot="false" v-if="serviceOrder.maintenance_contract_id"
                :url="`/maintenancecontracts/${serviceOrder.maintenance_contract_id}`">
                Onderhoudscontract {{ serviceOrder.maintenance_contract_id }}
            </BadgeComponent>
            <BadgeComponent color="orange" v-if="missingTimes.length"
                :tooltip="'Deze uitvoerders hebben nog geen tijden ingevuld'">
                Tijden ontbreken: {{ missingTimes.join(', ') }}
            </BadgeComponent>
        </template>
        <div class="flex w-full sm:w-auto sm:ml-auto items-stretch gap-2">
            <TourButton v-if="isMonteurView" tour="werkbon" />
            <SegmentedToggle v-model="view" :options="viewOptions" class="flex-1 sm:flex-none" data-tour="werkbon.view" />
        </div>
    </div>
    <MechanicView v-if="isMonteurView" :service-order="shownServiceOrder" :events="eventWidgetEvents"
        :map-location="mapLocation" :materials="combinedMaterials" :freeform-materials="combinedFreeformMaterials"
        :all-materials="allMaterials" :materials-use-ajax="materialsUseAjax" :material-categories="materialCategories"
        :material-usage-units="materialUsageUnits" :hidden-task-count="hiddenTaskCount" :is-signed="isSigned"
        :closed-stage-id="closedStageId" :planned-after-today="plannedAfterToday"
        @times-updated="missingTimes = $event" @open-signoff="showCloseModal = true"
        @close-service-order="closeViaStage" />
    <ChaptersComponent v-else v-model="chapter">
        <template v-if="chapterHeaders.length > 1">
            <span class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-2 block sm:hidden pb-2">Sectie</span>
            <ChapterHeaders data-tour="werkbon.chapters">
                <ChapterHeader v-for="(header, index) in chapterHeaders" :key="index" :index="index">
                    {{ header }}
                </ChapterHeader>
            </ChapterHeaders>
        </template>
        <ChapterContents>
            <template #chapter-0>
                <TwoThirdsOneThird>
                    <template #main>
                        <BoxComponent class="mb-4 hidden sm:block">
                            <div v-if="stages.length > 1" class="mb-4" data-tour="werkbon.stages"
                                :class="{ 'pointer-events-none opacity-60': serviceOrder.is_closed && !hasPermission('serviceorder.reopen') }">
                                <StepsProgressBar :steps="stages" :model-value="serviceOrder.service_order_stage_id"
                                    @update:modelValue="onStageChange" />
                            </div>
                        </BoxComponent>
                        <div v-if="stages.length > 1" class="mb-4 block sm:hidden" data-tour="werkbon.stages"
                            :class="{ 'pointer-events-none opacity-60': serviceOrder.is_closed && !hasPermission('serviceorder.reopen') }">
                            <span class="text-xs text-slate-500 dark:text-slate-400 font-medium mt-2 block sm:hidden pb-2">Fase</span>
                            <StepsProgressBar :steps="stages" :model-value="serviceOrder.service_order_stage_id"
                                @update:modelValue="onStageChange" />
                        </div>
                        <BoxComponent data-tour="werkbon.details">
                            <SectionHeader :icon="DocumentTextIcon" title="Details"
                                subtitle="Klant, project en referenties van deze werkbon." chapter="details" />
                            <div class="grid grid-cols-1 md:grid-cols-2">
                                <!-- Left column -->
                                <div class="flex flex-col gap-6 md:pr-8" v-auto-animate>
                                    <EditableTextField
                                        :disabled="serviceOrder.is_closed || !hasPermission('serviceorder.update')"
                                        type="combobox" label="Klant" v-model="form.customer_id"
                                        :options="internalCustomers">
                                        <template #display>
                                            <component :is="hasPermission('customer.read') ? Link : 'span'"
                                                :href="`/customers/${selectedCustomer.id}`" :class="{
                                                    'underline text-lavoro-blue dark:text-blue-400': hasPermission('customer.read')
                                                }">{{ selectedCustomer.name }}</component>
                                        </template>
                                    </EditableTextField>
                                    <EditableTextField
                                        :disabled="serviceOrder.is_closed || !hasPermission('serviceorder.update')"
                                        type="combobox" label="Project" v-model="form.project_id"
                                        :options="internalProjects">
                                        <template #display>
                                            <component v-if="selectedProject"
                                                :is="hasPermission('project.read') ? Link : 'span'"
                                                :href="`/projects/${selectedProject.id}`" :class="{
                                                    'underline text-lavoro-blue dark:text-blue-400': hasPermission('project.read')
                                                }">{{ projectLabel(selectedProject) }}</component>
                                            <span v-else class="text-gray-400">—</span>
                                        </template>
                                    </EditableTextField>
                                    <EditableTextField :disabled="!hasPermission('serviceorder.update')"
                                        label="Extern factuurnummer" v-model="form.external_invoice_no"
                                        @update="val => { form.external_invoice_no = val; }"
                                        placeholder="Extern factuurnummer" />
                                    <!-- Never hidden when there is nothing to pick: the box says why itself.
                                         Hiding it was how a refused request came out as a werkbon with no
                                         Locatie row at all, and nothing to say that one was missing. -->
                                    <EditableTextField
                                        :disabled="serviceOrder.is_closed || !hasPermission('serviceorder.update')"
                                        type="combobox" label="Locatie" v-model="form.location_id"
                                        :options="locationOptions" :error="form.errors.location_id"
                                        :empty-message="locationMessage" clearable
                                        :picker="LocationPicker"
                                        :picker-props="{ customerId: form.customer_id, onCreated: addLocation }"
                                        @update="onLocationChange" @revert="form.clearErrors('location_id')">
                                        <template #display>
                                            <Link v-if="selectedLocation" :href="`/locations/${selectedLocation.id}`"
                                                class="underline text-lavoro-blue dark:text-blue-400">{{ selectedLocationLabel }}</Link>
                                            <span v-else class="text-gray-400 dark:text-slate-500">Geen locatie (vrije
                                                invoer)</span>
                                        </template>
                                    </EditableTextField>
                                </div>
                                <!-- Right column -->
                                <div class="flex flex-col gap-6 md:pl-8 md:border-l md:border-gray-200/70 dark:md:border-slate-700/70" v-auto-animate>
                                    <EditableTextField
                                        :disabled="serviceOrder.is_closed || !hasPermission('serviceorder.update')"
                                        inputType="date" label="Datum opdracht" v-model="form.order_date"
                                        placeholder="Datum opdracht" />
                                    <EditableTextField
                                        :disabled="serviceOrder.is_closed || !hasPermission('serviceorder.update')"
                                        label="Externe referentie" v-model="form.external_purchaseorder_no"
                                        @update="val => { form.external_purchaseorder_no = val; }"
                                        placeholder="Externe referentie" />
                                    <CustomerContactField v-model="form.contact_id" label="Contactpersoon"
                                        :contacts="contacts" :customer-contactname="serviceOrder.customer?.contactname"
                                        :disabled="serviceOrder.is_closed || !hasPermission('serviceorder.update')"
                                        :error="form.errors.contact_id" @revert="form.clearErrors('contact_id')" />
                                    <EditableTextField v-if="!form.location_id"
                                        :disabled="serviceOrder.is_closed || !hasPermission('serviceorder.update')"
                                        label="Uitvoeringslocatie" v-model="form.execution_location"
                                        @update="val => { form.execution_location = val; }"
                                        placeholder="Uitvoeringslocatie" />
                                </div>
                            </div>
                        </BoxComponent>
                        <TaskInstancesWidget v-if="hasPermission('serviceordertaskinstance.read')" data-tour="werkbon.tasks"
                            :service-order-id="serviceOrder.id" :instances="shownServiceOrder.task_instances"
                            :available-tasks="availableTasks" :task-checks="taskChecks" :task-checklists="taskChecklists"
                            :products="products" :user-roles="userRoles"
                            :is-closed="serviceOrder.is_closed" :type="serviceOrder.type"
                            :all-materials="allMaterials" :materials-use-ajax="materialsUseAjax"
                            :material-categories="materialCategories" :material-usage-units="materialUsageUnits"
                            :bundle-parts-by-product="bundlePartsByProduct" :optional-parts-by-product="optionalPartsByProduct"
                            :hidden-count="hiddenTaskCount"
                            class="my-4" />
                        <BoxComponent v-if="mayReadServiceJobs" class="my-4" data-tour="werkbon.inspections"
                            v-tray-drop="{ accepts: ['asset'], target: { type: 'serviceorder', id: serviceOrder.id }, label: 'een keuring op deze werkbon te zetten' }">
                            <SectionHeader :icon="BadgeCheck" title="Keuringen"
                                subtitle="Beheer en maak keuringen voor dit apparaat." chapter="inspections">
                                <template v-if="mayAddServiceJobs && !serviceOrder.is_closed"
                                    #actions>
                                    <AddAllServiceJobsButton :service-order-id="serviceOrder.id" :assets="$props.customerAssets"
                                        :present-asset-ids="presentAssetIds" />
                                    <button @click="addServiceJobsForSelectedAssets" :disabled="!selectedAssets.length || addingServiceJobs"
                                        class="px-3 sm:px-4 py-0.5 sm:py-2 rounded text-2xl sm:text-sm font-light sm:font-semibold text-white bg-lavoro-blue transition-opacity cursor-pointer hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed">
                                        + <span class="hidden sm:inline">{{ selectedAssets.length > 1 ? 'Keuringen toevoegen' : 'Keuring toevoegen' }}</span>
                                    </button>
                                </template>
                            </SectionHeader>
                            <div v-if="mayAddServiceJobs" v-auto-animate
                                class="flex flex-col sm:flex-row justify-between divide-gray-200/70 dark:divide-slate-700/70 divide-x-1 ring-1 ring-gray-200/70 dark:ring-slate-700/70 rounded-lavoro-sm">
                                <AssetSelectMenu v-model="selectedAssets" :assets="customerAssets" multiple
                                    placeholder="Kies een of meer machines"
                                    class="p-1 sm:p-4 sm:w-1/4 w-full sm:min-w-100" />
                                <p v-if="selectedAssets.length > 1"
                                    class="p-4 w-full sm:w-3/4 flex items-center justify-center text-sm font-bold text-slate-400">
                                    Meerdere geselecteerd
                                </p>
                                <template v-else>
                                    <TitleValueIconComponent :icon="CalendarDaysIcon" title="Datum ingebruikname"
                                        :value="selectedAsset?.date_in_service ?? '—'"
                                        class="p-4 w-full sm:w-1/4 justify-center" />
                                    <TitleValueIconComponent :icon="CalendarDaysIcon" title="Volgende keuring"
                                        :value="selectedAsset?.next_service_date ?? '—'"
                                        class="p-4 w-full sm:w-1/4 justify-center" />
                                    <TitleValueIconComponent :icon="ClipboardDocumentListIcon" title="Totaal keuringen"
                                        :value="selectedAsset ? String(selectedAsset.total_servicejobs) : '—'"
                                        class="p-4 w-full sm:w-1/4 justify-center" />
                                </template>
                            </div>
                            <div v-if="mayAddServiceJobs" v-auto-animate>
                                <div v-if="selectedAssets.length > 1" class="mt-3 flex flex-wrap items-center gap-1.5">
                                    <span class="mr-1 text-xs font-medium text-gray-500 dark:text-slate-400">
                                        Keuringen voor {{ selectedAssets.length }} machines:
                                    </span>
                                    <span v-for="asset in selectedAssets" :key="asset.id"
                                        v-tooltip="presentAssetIds.includes(asset.id) ? 'Heeft al een keuring op deze werkbon en wordt overgeslagen' : null"
                                        :class="[
                                            presentAssetIds.includes(asset.id)
                                                ? 'text-gray-400 ring-gray-300 line-through dark:text-slate-500 dark:ring-slate-600'
                                                : 'text-lavoro-blue ring-lavoro-blue/60 dark:text-blue-400',
                                            'inline-flex max-w-64 items-center rounded-full px-2 py-0.5 text-[11px] font-medium ring-1 ring-inset',
                                        ]">
                                        <span class="truncate">{{ [asset.name, asset.serial_number].filter(Boolean).join(' · ') }}</span>
                                    </span>
                                </div>
                            </div>
                            <ServiceJobsTable :servicejobs="serviceOrder.servicejobs" class="mt-4" />
                        </BoxComponent>
                        <BoxComponent class="my-4" data-tour="werkbon.tickets"
                            v-if="serviceOrder.tickets.length > 0 || hasPermission('ticket.add_to_serviceorder')"
                            v-tray-drop="{ accepts: ['ticket'], target: { type: 'serviceorder', id: serviceOrder.id }, label: 'op deze werkbon te zetten' }">
                            <SectionHeader :icon="ExclamationTriangleIcon" title="Storingen"
                                subtitle="Koppel een bestaande storing aan dit werk of voeg een nieuwe toe."
                                chapter="tickets">
                                <template v-if="hasPermission('ticket.create') && !serviceOrder.is_closed" #actions>
                                    <button @click="showNewTicketDrawer = true"
                                        class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-0.5 sm:py-2 rounded text-2xl sm:text-sm font-light sm:font-semibold text-white bg-lavoro-blue hover:opacity-90 transition-opacity cursor-pointer">
                                        + <span class="hidden sm:inline">Nieuwe storing aanmaken</span>
                                    </button>
                                </template>
                            </SectionHeader>

                            <div v-if="hasPermission('ticket.add_to_serviceorder') && !serviceOrder.is_closed"
                                class="mb-5">
                                <label
                                    class="flex items-center gap-1.5 text-sm font-medium text-gray-700 dark:text-slate-300 mb-2">
                                    Kies een bestaande storing
                                    <InformationCircleIcon class="w-4 h-4 text-gray-400"
                                        v-tooltip="'Selecteer een bestaande storing om deze aan de werkbon te koppelen'" />
                                </label>
                                <ComboBox :options="internalTickets" v-model="ticketToSolve"
                                    placeholder="Zoek op storing, module, serienummer of omschrijving...">
                                    <template #option="{ option, active }">
                                        <div class="flex items-start gap-3 py-1">
                                            <div
                                                :class="[active ? 'bg-white/20' : ticketPriorityIconBg(option.priority), 'flex-shrink-0 w-9 h-9 rounded-full flex items-center justify-center']">
                                                <ExclamationTriangleIcon v-if="option.priority.toLowerCase() === 'hoog'"
                                                    :class="[active ? 'text-white' : ticketPriorityIconColor(option.priority), 'w-5 h-5']" />
                                                <ExclamationCircleIcon
                                                    v-else-if="option.priority.toLowerCase() === 'normaal'"
                                                    :class="[active ? 'text-white' : ticketPriorityIconColor(option.priority), 'w-5 h-5']" />
                                                <InformationCircleIcon v-else
                                                    :class="[active ? 'text-white' : ticketPriorityIconColor(option.priority), 'w-5 h-5']" />
                                            </div>
                                            <div class="flex flex-col sm:flex-row justify-between min-w-0 flex-1">
                                                <div class="flex-1 min-w-0">
                                                    <p class="font-semibold text-sm"
                                                        :class="active ? 'text-white' : 'text-gray-900 dark:text-slate-100'">
                                                        {{ option.subject }}</p>
                                                    <p class="text-xs mt-0.5 sm:truncate"
                                                        :class="active ? 'text-lavoro-lightblue' : 'text-gray-500 dark:text-slate-400'">
                                                        {{ option.product_type }}: {{ option.asset_name }} ({{
                                                            option.serial_number }})
                                                    </p>
                                                    <p class="text-xs mt-0.5 sm:line-clamp-1"
                                                        :class="active ? 'text-lavoro-lightblue' : 'text-gray-400 dark:text-slate-500'">
                                                        {{ option.description }}</p>
                                                </div>
                                                <div
                                                    class="flex-shrink-0 text-right flex flex-col items-start sm:items-end gap-1">
                                                    <span class="text-xs whitespace-nowrap"
                                                        :class="active ? 'text-lavoro-lightblue' : 'text-gray-400 dark:text-slate-500'">Sinds
                                                        {{ nlDate(option.created_at) }}</span>
                                                    <span
                                                        :class="[active ? 'bg-white/20 text-white' : ticketPriorityBadgeClass(option.priority), 'text-xs px-2 py-0.5 rounded-full font-medium whitespace-nowrap']">
                                                        Prio {{ option.priority }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </ComboBox>
                            </div>

                            <div v-if="serviceOrder.tickets.length > 0">
                                <div class="flex items-center gap-2 mb-3">
                                    <span class="text-sm font-semibold text-gray-700 dark:text-slate-300">Gekoppelde
                                        storingen</span>
                                    <span
                                        class="inline-flex items-center justify-center min-w-5 h-5 px-1.5 rounded-full bg-lavoro-lightblue dark:bg-lavoro-darkblue/40 text-lavoro-blue dark:text-lavoro-lightblue text-xs font-bold">{{
                                            serviceOrder.tickets.length }}</span>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4" v-auto-animate>
                                    <TicketCard v-for="ticket in serviceOrder.tickets" :key="ticket.id" :ticket="ticket"
                                        :disconnect="'service_order_id'" :readonly="serviceOrder.is_closed" />
                                </div>
                            </div>

                            <div
                                class="flex flex-col sm:flex-row items-center justify-between mt-4 pt-4 border-t border-gray-200 dark:border-slate-700">
                                <div
                                    class="flex items-start sm:items-center gap-2 text-sm text-gray-600 dark:text-slate-400">
                                    <InformationCircleIcon class="size-6 sm:size-4 text-lavoro-blue dark:text-blue-400" />
                                    {{ serviceOrder.tickets.length }} storingen gekoppeld aan dit werk
                                </div>
                                <div class="flex flex-col sm:flex-row items-center gap-4 mt-2">
                                    <span v-if="ticketsLastUpdate"
                                        class="text-sm text-gray-400 dark:text-slate-500">Laatste update: {{
                                            nlDate(ticketsLastUpdate) }} om {{ nlTime(ticketsLastUpdate) }}</span>
                                    <Link href="/tickets" v-if="hasPermission('ticket.see_all')"
                                        class="inline-flex items-center gap-1.5 text-sm border border-gray-200 dark:border-slate-600 rounded-md px-3 py-1.5 text-gray-600 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-700/50 transition-colors">
                                        Storingen beheren
                                        <ArrowTopRightOnSquareIcon class="w-3.5 h-3.5" />
                                    </Link>
                                </div>
                            </div>
                        </BoxComponent>
                        <BoxComponent
                            v-if="canSeeMaterials" data-tour="werkbon.materials"
                            class="mb-4 sm:mb-0">
                            <MaterialsWidget :service-order-id="serviceOrder.id" :materials="combinedMaterials"
                                :freeform-materials="combinedFreeformMaterials" :all-materials="allMaterials"
                                :materials-use-ajax="materialsUseAjax" :categories="materialCategories"
                                :usage-units="materialUsageUnits" :is-closed="serviceOrder.is_closed"
                                :sent-to-administration="serviceOrder.sent_to_administration"
                                :type="serviceOrder.type" />
                        </BoxComponent>
                    </template>
                    <template #sidebar>
                        <BoxComponent padding="p-0" extra-classes="overflow-hidden">
                            <OpenStreetMapWidget :key="mapLocation.address"
                                :address="mapLocation.address ?? ''" :source-label="locationSourceLabel(mapLocation.source)" />
                        </BoxComponent>
                        <BoxComponent v-if="timelineItems.length" class="mt-6">
                            <SectionHeader :icon="TimelineIcon" title="Tijdlijn"
                                subtitle="Alles wat er op deze werkbon gebeurd is, op volgorde." chapter="timeline" />
                            <TimelineComponent :activities="timelineItems" subject-type="App\Models\ServiceOrder" />
                        </BoxComponent>
                        <BoxComponent v-if="eventWidgetEvents.length" class="mt-6" data-tour="werkbon.events">
                            <SectionHeader :icon="CalendarDaysIcon" title="Afspraken"
                                subtitle="Ingeplande momenten voor deze werkbon." chapter="events" />
                            <EventsWidget :service-order-id="serviceOrder.id" :events="eventWidgetEvents"
                                :user-roles="userRoles" :leading-color="defaultLeadingColor"
                                @times-updated="missingTimes = $event" />
                        </BoxComponent>
                        <CrewWidget v-if="crew" class="mt-6" :service-order-id="serviceOrder.id" :crew="crew" />
                        <ServiceOrderRemarksBox class="mt-6" data-tour="werkbon.remarks" :service-order="serviceOrder" />
                        <DocumentUploadComponent :existing="serviceOrder.documents" :shared="serviceOrder.shared_documents" :documentable-id="serviceOrder.id"
                            documentable-type="\App\Models\ServiceOrder" class="mt-6" data-tour="werkbon.documents" />
                        <ServiceOrderPhotosBox class="mt-6" data-tour="werkbon.images" :service-order="serviceOrder" />
                        <BoxComponent class="mt-6" data-tour="werkbon.signoff">
                            <SectionHeader :icon="Signature" title="Afronding en handtekening"
                                subtitle="Rond de werkbon af en laat de klant tekenen." chapter="signoff" />
                            <div class="py-2">
                                <EditableTextField type="textarea" v-model="form.description"
                                    :readonly="serviceOrder.is_closed || !hasPermission('serviceorder.close')"
                                    @update="val => { form.description = val; }" label="Eventuele opmerkingen" />
                            </div>
                            <div class="py-2">
                                <EditableTextField inputType="time" v-model="form.actual_start_time"
                                    :readonly="serviceOrder.is_closed || !hasPermission('serviceorder.close')"
                                    @update="val => { form.actual_start_time = val; }">
                                    <template #display>
                                        <span class="text-xs">{{
                                            (serviceOrder.actual_start_time || '').substring(0, 5) ||
                                            `${serviceOrder.is_closed ? `Bon gesloten, je kunt geen aankomsttijd
                                            invoeren` : `Klik hier om een aankomsttijd in te voeren`
                                            }`
                                            }}</span>
                                    </template>
                                </EditableTextField>
                            </div>
                            <div class="py-2">
                                <EditableTextField inputType="time" v-model="form.actual_end_time"
                                    :readonly="serviceOrder.is_closed || !hasPermission('serviceorder.close')"
                                    @update="val => { form.actual_end_time = val; }">
                                    <template #display>
                                        <span class="text-xs">{{
                                            (serviceOrder.actual_end_time || '').substring(0, 5) ||
                                            `${serviceOrder.is_closed ? `Bon gesloten, je kunt geen vertrektijd
                                            invoeren` : `Klik hier om een vertrektijd in te voeren`
                                            }`
                                            }}</span>
                                    </template>
                                </EditableTextField>
                            </div>
                            <div class="py-2">
                                <span class="block text-xs font-semibold text-gray-500 dark:text-slate-400 mb-1">Naam</span>
                                <span class="text-sm dark:text-slate-200">{{ serviceOrder.signed_by || 'Nog niet ondertekend' }}</span>
                            </div>
                            <div v-if="isSigned" class="py-2">
                                <img :src="serviceOrder.signature_base64" alt="Handtekening" class="max-h-24">
                            </div>
                            <button v-if="hasSignatureToClear && !serviceOrder.is_closed && hasPermission('serviceorder.reopen')"
                                type="button" @click="clearSignature"
                                class="mt-2 text-sm text-red-600 dark:text-red-400 hover:underline cursor-pointer">
                                Handtekening en naam wissen
                            </button>
                            <button v-if="hasPermission('serviceorder.close') || serviceOrder.is_closed"
                                data-tour="werkbon.signoff.open" @click="showCloseModal = true"
                                class="mt-4 w-full p-3 rounded-md ring-1 ring-gray-200 dark:ring-slate-600 text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-700 cursor-pointer font-semibold text-sm flex items-center justify-center gap-2">
                                <Signature class="w-5 h-5" />
                                {{ isSigned ? 'Bekijk overzicht' : 'Bekijk & onderteken' }}
                            </button>
                            <button
                                v-if="closedStageId !== null && isSigned && !serviceOrder.is_closed && hasPermission('serviceorder.close')"
                                data-tour="werkbon.close" @click="closeViaStage"
                                class="mt-4 w-full p-3 rounded-md bg-green-600 text-white hover:bg-green-700 cursor-pointer font-semibold text-sm flex items-center justify-center gap-2">
                                <Check class="w-5 h-5" />
                                Werkbon afsluiten
                            </button>
                            <button v-else-if="serviceOrder.is_closed && hasPermission('serviceorder.reopen')"
                                @click="reopenViaStage"
                                class="mt-4 w-full p-3 rounded-md bg-blue-500 text-white hover:bg-blue-600 cursor-pointer font-semibold text-sm">
                                Werkbon heropenen
                            </button>
                            <button
                                v-if="incompleteStageId !== null && !serviceOrder.is_closed && serviceOrder.service_order_stage_id !== incompleteStageId && hasPermission('serviceorder.mark_partially_complete')"
                                @click="markIncompleteViaStage"
                                class="mt-4 w-full p-3 rounded-md bg-amber-500 text-white hover:bg-amber-600 cursor-pointer font-semibold text-sm flex items-center justify-center gap-2">
                                Werkbon als onvolledig markeren
                            </button>
                        </BoxComponent>
                    </template>
                </TwoThirdsOneThird>
            </template>
            <template v-if="canSeeFinancials" #chapter-1>
                <TwoThirdsOneThird>
                    <template #main>
                        <div v-if="serviceOrder.sent_to_administration"
                            class="mb-4 p-3 rounded border border-amber-400 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700 text-amber-800 dark:text-amber-300 text-sm font-semibold">
                            Deze order is naar de administratie verzonden. Materialen kunnen niet meer worden aangepast.
                        </div>
                        <BoxComponent data-tour="werkbon.administration">
                            <SectionHeader :icon="Package" title="Materialen"
                                subtitle="Overzicht van gebruikte materialen voor deze bon." chapter="materials" />
                            <MaterialsFinancialOverview :materials="combinedMaterials"
                                :freeform-materials="combinedFreeformMaterials" />
                        </BoxComponent>
                        <BoxComponent class="mt-4">
                            <EditableTextField type="textarea" :disabled="!hasPermission('serviceorder.update')"
                                label="Financieel commentaar" v-model="form.financial_comments"
                                @update="val => { form.financial_comments = val; }"
                                placeholder="Financieel commentaar" />
                        </BoxComponent>
                    </template>
                    <template #sidebar>
                        <BoxComponent v-if="administrationSystems.length && hasPermission('integration.send_serviceorder')"
                            class="mb-4">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-sm text-gray-500 dark:text-slate-400">Status verzending</span>
                                <span class="px-2 py-0.5 text-xs rounded border"
                                    :class="serviceOrderPillColorClasses(serviceOrder)">
                                    {{ serviceOrderPillText(serviceOrder) }}
                                </span>
                            </div>
                            <button v-if="!serviceOrder.sent_to_administration" @click="sendToAdministration"
                                :disabled="sendForm.processing"
                                class="w-full inline-flex items-center justify-center px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700 disabled:opacity-60 text-sm font-semibold">
                                {{ sendForm.processing ? 'Bezig...' : 'Verstuur naar ' + administrationSystems.join(' en ') }}
                            </button>
                            <span v-else
                                class="w-full inline-flex items-center justify-center px-4 py-2 text-sm rounded bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-300 border border-green-300 dark:border-green-700">
                                Verzonden naar administratie
                            </span>
                        </BoxComponent>
                        <BoxComponent v-if="canSeeFinancials">
                            <SectionHeader :icon="EuroIcon" title="Financieel"
                                subtitle="Totalen en marges van deze werkbon." chapter="financial">
                                <template #actions>
                                    <button type="button" @click="showFinancial = !showFinancial"
                                        class="p-1.5 rounded text-gray-500 hover:text-gray-700 dark:text-slate-400 dark:hover:text-slate-200"
                                        v-tooltip="showFinancial ? 'Verberg prijzen' : 'Toon prijzen'">
                                        <EyeSlashIcon v-if="showFinancial" class="size-5" />
                                        <EyeIcon v-else class="size-5" />
                                    </button>
                                </template>
                            </SectionHeader>
                            <div v-if="showFinancialUi" class="text-sm">
                                <div class="flex justify-between py-1">
                                    <span class="text-gray-500 dark:text-slate-400">Subtotaal</span>
                                    <span class="dark:text-slate-200">€ {{ materialsSubtotal.toFixed(2) }}</span>
                                </div>
                                <div class="flex justify-between py-1">
                                    <span class="text-gray-500 dark:text-slate-400">BTW (21%)</span>
                                    <span class="dark:text-slate-200">€ {{ materialsVat.toFixed(2) }}</span>
                                </div>
                                <div
                                    class="flex justify-between py-2 border-t border-gray-200 dark:border-slate-700 mt-2 font-semibold">
                                    <span class="dark:text-slate-100">Totaal</span>
                                    <span class="dark:text-slate-100">€ {{ materialsTotal.toFixed(2) }}</span>
                                </div>
                            </div>
                        </BoxComponent>
                    </template>
                </TwoThirdsOneThird>
            </template>

            <template v-if="canExport" v-slot:[exportSlot]>
                <OneThirdTwoThirds
                    v-if="hasAnyPermission(['serviceorder.export_pdf', 'serviceorder.email_pdf', 'servicejob.export_pdf', 'servicejob.mail_pdf'])"
                    class="mt-5 sm:mt-0">
                    <template #narrow>
                        <BoxComponent data-tour="werkbon.export">
                            <div class="flex flex-col gap-1.5">
                                <button v-if="hasAnyPermission(['serviceorder.export_pdf', 'serviceorder.email_pdf'])"
                                    @click="selectExportItem('werkbon')"
                                    :class="['text-left px-3 py-2 rounded-md text-sm font-medium border transition-colors w-full',
                                        selectedExportItem?.type === 'werkbon'
                                            ? 'bg-lavoro-lightblue border-lavoro-blue text-lavoro-blue dark:bg-lavoro-darkblue/30 dark:border-lavoro-blue dark:text-lavoro-lightblue'
                                            : 'border-gray-200 text-gray-700 hover:bg-gray-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700']">
                                    <div class="flex items-center justify-between gap-2">
                                        <span>Werkbon</span>
                                        <span v-if="serviceOrder.sent_to_customer"
                                            class="text-xs bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400 px-1.5 py-0.5 rounded shrink-0">
                                            Verzonden
                                        </span>
                                    </div>
                                </button>

                                <template v-if="hasAnyPermission(['servicejob.export_pdf', 'servicejob.mail_pdf'])">
                                    <button v-for="job in serviceOrder.servicejobs" :key="job.id"
                                        @click="selectExportItem('job', job.id)"
                                        :class="['text-left px-3 py-2 rounded-md text-sm border transition-colors w-full',
                                            selectedExportItem?.type === 'job' && selectedExportItem?.id === job.id
                                                ? 'bg-lavoro-lightblue border-lavoro-blue text-lavoro-blue dark:bg-lavoro-darkblue/30 dark:border-lavoro-blue dark:text-lavoro-lightblue'
                                                : 'border-gray-200 text-gray-700 hover:bg-gray-50 dark:border-slate-600 dark:text-slate-300 dark:hover:bg-slate-700']">
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <div class="font-medium leading-tight">{{
                                                    job.asset?.product?.brand?.name }} {{ job.asset?.product?.model }}
                                                </div>
                                                <div class="text-xs text-gray-400 dark:text-slate-500 mt-0.5">{{
                                                    job.asset?.serial_number }}</div>
                                            </div>
                                            <span v-if="job.sent_to_customer"
                                                class="text-xs bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400 px-1.5 py-0.5 rounded shrink-0 mt-0.5">
                                                Verzonden
                                            </span>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </BoxComponent>
                    </template>
                    <template #wide>
                        <BoxComponent>
                            <template v-if="selectedExportItem">
                                <div
                                    class="mb-3 rounded-md overflow-hidden border border-gray-200 dark:border-slate-600">
                                    <iframe :src="selectedExportItem.type === 'werkbon'
                                        ? `/serviceorders/${serviceOrder.id}/export/pdf`
                                        : `/servicejobs/${selectedExportItem.id}/export/pdf`" class="w-full h-[600px]"
                                        frameborder="0" />
                                </div>
                                <div class="flex gap-2">
                                    <button type="button" @click="openExportPdf"
                                        class="flex-1 inline-flex items-center justify-center px-4 py-2.5 bg-[#FF0000] text-white rounded text-sm font-semibold hover:opacity-90 cursor-pointer">
                                        <span
                                            class="bg-white dark:bg-slate-900 text-[#FF0000] font-bold text-[10px] leading-none px-1 py-0.5 rounded mr-2">PDF</span>
                                        Genereer
                                    </button>
                                    <button @click="emailSelectedPdf" :disabled="exportEmailing"
                                        class="flex-1 inline-flex items-center justify-center px-4 py-2.5 bg-blue-600 text-white rounded text-sm font-semibold hover:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed">
                                        {{ exportEmailing ? 'Versturen...' : 'E-mail PDF' }}
                                    </button>
                                </div>
                            </template>
                            <p v-else class="text-sm text-gray-400 dark:text-slate-500">
                                Selecteer een document aan de linkerkant om een voorbeeld te bekijken.
                            </p>
                        </BoxComponent>
                    </template>
                </OneThirdTwoThirds>
            </template>
        </ChapterContents>
    </ChaptersComponent>

    <DrawerComponent v-model="showNewTicketDrawer" title="Nieuwe storing aanmaken"
        subtitle="Maak een nieuwe storing aan en koppel deze direct aan de werkbon." max-width-class="max-w-lg">
        <div class="px-4 sm:px-6 py-6 space-y-5">
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Apparaat</label>
                <AssetSelectMenu :assets="customerAssets" v-model="newTicketAsset" placeholder="Kies een apparaat..."
                    :needs-box="true" />
                <p v-if="newTicketForm.errors.asset_id" class="mt-1 text-sm text-red-600 dark:text-red-400">{{
                    newTicketForm.errors.asset_id
                    }}</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Onderwerp</label>
                <input v-model="newTicketForm.subject" type="text" placeholder="Omschrijf het probleem kort..."
                    :class="['w-full rounded-md border-0 py-1.5 px-3 text-gray-900 dark:text-white placeholder:text-gray-400 dark:placeholder:text-gray-600 ring-1 ring-inset sm:text-sm sm:leading-6 bg-white dark:bg-slate-900', newTicketForm.errors.subject ? 'ring-red-300 dark:ring-red-700 focus:ring-red-500' : 'ring-gray-300 dark:ring-slate-500 focus:ring-lavoro-blue', 'focus:ring-2 focus:ring-inset focus:outline-none']" />
                <p v-if="newTicketForm.errors.subject" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ newTicketForm.errors.subject
                    }}
                </p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Prioriteit</label>
                <ComboBox :options="ticketPriorities" v-model="newTicketForm.priority" />
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-slate-300 mb-1.5">Omschrijving</label>
                <textarea v-model="newTicketForm.description" rows="4" placeholder="Beschrijf het probleem in detail..."
                    :class="['w-full rounded-md border-0 py-1.5 px-3 text-gray-900 dark:text-white placeholder:text-gray-400 dark:placeholder:text-gray-600 ring-1 ring-inset sm:text-sm sm:leading-6 bg-white dark:bg-slate-900', newTicketForm.errors.description ? 'ring-red-300 dark:ring-red-700 focus:ring-red-500' : 'ring-gray-300 dark:ring-slate-500 focus:ring-lavoro-blue', 'focus:ring-2 focus:ring-inset focus:outline-none']"></textarea>
                <p v-if="newTicketForm.errors.description" class="mt-1 text-sm text-red-600 dark:text-red-400">{{
                    newTicketForm.errors.description }}</p>
            </div>
        </div>
        <template #footer>
            <div class="flex justify-end gap-3">
                <button @click="showNewTicketDrawer = false"
                    class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-slate-300 bg-white dark:bg-slate-800 border border-gray-300 dark:border-slate-600 rounded-md hover:bg-gray-50 dark:hover:bg-slate-700 cursor-pointer">Annuleren</button>
                <button @click="createAndAttachTicket" :disabled="newTicketForm.processing || attachForm.processing"
                    class="px-4 py-2 text-sm font-semibold text-white bg-lavoro-blue hover:opacity-90 rounded-md disabled:opacity-50 cursor-pointer disabled:cursor-not-allowed">
                    {{ newTicketForm.processing || attachForm.processing ? 'Opslaan...' : 'Opslaan' }}
                </button>
            </div>
        </template>
    </DrawerComponent>

    <CloseServiceOrderModal v-model:open="showCloseModal" :service-order="serviceOrder"
        :all-task-instances="allTaskInstances" :materials="combinedMaterials"
        :freeform-materials="combinedFreeformMaterials" :planned-after-today="plannedAfterToday"
        :may-close-unsigned="mayCloseUnsigned" @close-unsigned="closeViaStage"
        @confirm="handleSignatureConfirm" @update-work-completed="updateWorkCompleted" />

    <ModalDialog :open="showOpenTasksAlert" @update:open="showOpenTasksAlert = $event"
        title="Er staan nog taken open" max-width-class="sm:max-w-lg">
        <div class="sm:flex sm:items-start gap-4">
            <div
                class="mx-auto flex size-12 shrink-0 items-center justify-center rounded-full bg-yellow-100 dark:bg-yellow-900/30 sm:mx-0 sm:size-10">
                <ExclamationTriangleIcon class="size-6 text-yellow-600 dark:text-yellow-400" />
            </div>
            <div class="mt-3 sm:mt-0 min-w-0 flex-1 text-left">
                <p class="text-sm text-gray-500 dark:text-slate-400">
                    Deze werkbon kan niet gesloten worden zolang er taken openstaan. Rond de onderstaande taken af of
                    annuleer ze.
                </p>
                <ul class="mt-4 space-y-3">
                    <li v-for="task in openTaskInstances" :key="task.id">
                        <p class="text-sm font-semibold text-gray-800 dark:text-slate-200">{{ task.title }}</p>
                        <p v-if="!task.visible" class="mt-0.5 text-xs text-gray-500 dark:text-slate-400">
                            Staat niet in jouw takenlijst: deze taak hoort bij {{ task.roleLabel }}, en jij voert
                            deze werkbon niet in die rol uit.
                        </p>
                    </li>
                </ul>
                <p v-if="hiddenOpenTaskCount > 0" class="mt-4 text-xs text-gray-500 dark:text-slate-400">
                    Vraag een collega met de juiste rol om
                    {{ hiddenOpenTaskCount === 1 ? 'deze taak' : 'deze taken' }} af te ronden of te annuleren.
                </p>
            </div>
        </div>
        <template #footer>
            <div class="flex justify-end">
                <button type="button" @click="showOpenTasksAlert = false"
                    class="px-4 py-1.5 rounded-lavoro-sm text-sm bg-lavoro-blue text-white hover:opacity-90 cursor-pointer transition-opacity">
                    Begrepen
                </button>
            </div>
        </template>
    </ModalDialog>

    <CustomerTransferModal v-model:open="showTransferModal" context="serviceorder"
        :subject-id="serviceOrder.id" :customer-id="form.customer_id"
        :new-customer-name="selectedCustomer?.name ?? ''"
        @confirm="onTransferConfirm" @cancel="onTransferCancel" />

    <CopyServiceOrderDialog v-model:open="copyDialogOpen" :service-order="serviceOrder" :example="copyExample" />
</template>

<script setup>
import { vTrayDrop } from '@/Utilities/trayDrop.js'
import BoxComponent from '@/Components/BoxComponent.vue';
import ButtonGroup from '@/Components/UI/ButtonGroup.vue'
import PillButton from '@/Components/UI/PillButton.vue'
import DrawerComponent from '@/Components/UI/DrawerComponent.vue';
import TwoThirdsOneThird from '@/Layouts/TwoThirdsOneThird.vue';
import OneThirdTwoThirds from '@/Layouts/OneThirdTwoThirds.vue';
import ServiceJobsTable from '@/Components/ServiceJobs/ServiceJobsTable.vue';
import TicketCard from '@/Components/TicketCard.vue';
import ComboBox from '@/Components/UI/ComboBox.vue';
import CustomerTransferModal from '@/Components/UI/CustomerTransferModal.vue';
import EditableTextField from '@/Components/UI/EditableTextField.vue';
import CustomerContactField from '@/Components/Customers/CustomerContactField.vue';
import { canMakeQuotes, nlDate, nlTime, hasPermission, hasAnyPermission, projectLabel, serviceOrderPillText, serviceOrderPillColorClasses, mapAssetForSelect, taskInstanceTitle, locationSourceLabel, eventTitle } from '@/Utilities/Utilities';
import { lineTotal } from '@/Utilities/materialUnits.js';
import { openInNewTab } from '@/Utilities/download.js';
import { mayPlanServiceOrder } from '@/Utilities/serviceOrders';
import TimelineComponent from '@/Components/Timeline/TimelineComponent.vue';
import { EllipsisHorizontalIcon, EyeIcon, EyeSlashIcon, DocumentTextIcon, CalendarDaysIcon, ClipboardDocumentListIcon, ExclamationTriangleIcon, ExclamationCircleIcon, InformationCircleIcon, ArrowTopRightOnSquareIcon } from '@heroicons/vue/24/outline';
import { Check, Copy as CopyIcon, FilePen, TrashIcon } from '@lucide/vue';
import MaterialsWidget from '@/Components/Materials/MaterialsWidget.vue';
import MaterialsFinancialOverview from '@/Components/Materials/MaterialsFinancialOverview.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, watch, computed, onMounted, onBeforeUnmount } from 'vue';
import { useCustomerLocations } from '@/Composables/useCustomerLocations';
import LocationPicker from '@/Components/Locations/LocationPicker.vue';
import StepsProgressBar from '@/Components/UI/StepsProgressBar.vue'
import DocumentUploadComponent from '@/Components/DocumentUploadComponent.vue';
import OpenStreetMapWidget from '@/Components/OpenStreetMapWidget.vue';
import TaskInstancesWidget from '@/Components/ServiceOrders/TaskInstancesWidget.vue';
import AddAllServiceJobsButton from '@/Components/ServiceOrders/AddAllServiceJobsButton.vue';
import RunMacroMenu from '@/Components/Macros/RunMacroMenu.vue';
import RunMacroDialog from '@/Components/Macros/RunMacroDialog.vue';
import DropdownMenu from '@/Components/UI/DropdownMenu.vue';
import DropdownMenuItem from '@/Components/UI/DropdownMenuItem.vue';
import DropdownMenuSection from '@/Components/UI/DropdownMenuSection.vue';
import { usePillButton } from '@/Composables/useButtonGroup.js';
import CopyServiceOrderDialog from '@/Components/ServiceOrders/CopyServiceOrderDialog.vue';
import EventsWidget from '@/Components/ServiceOrders/EventsWidget.vue';
import CrewWidget from '@/Components/ServiceOrders/CrewWidget.vue';
import CloseServiceOrderModal from '@/Components/ServiceOrders/CloseServiceOrderModal.vue';
import ModalDialog from '@/Components/UI/ModalDialog.vue';
import AssetSelectMenu from '@/Components/UI/AssetSelectMenu.vue';
import ServiceOrderTypeMenu from '@/Components/ServiceOrders/ServiceOrderTypeMenu.vue';
import { ticketPriorities } from '@/Components/data/TicketData';
import TitleValueIconComponent from '@/Components/UI/TitleValueIconComponent.vue';
import { BadgeCheck, ChevronRightIcon, Euro as EuroIcon, HardHat, LayoutList, Package, Signature, TimelineIcon } from '@lucide/vue';
import SectionHeader from '@/Components/UI/SectionHeader.vue';
import BadgeComponent from '@/Components/UI/BadgeComponent.vue';
import PlanInPlannerButton from '@/Components/ServiceOrders/PlanInPlannerButton.vue';
import QuoteCreateDrawer from '@/Components/Quotes/QuoteCreateDrawer.vue';
import ChaptersComponent from '@/Components/Chapters/ChaptersComponent.vue';
import ChapterHeaders from '@/Components/Chapters/ChapterHeaders.vue';
import ChapterHeader from '@/Components/Chapters/ChapterHeader.vue';
import ChapterContents from '@/Components/Chapters/ChapterContents.vue';
import SegmentedToggle from '@/Components/UI/SegmentedToggle.vue';
import MechanicView from '@/Components/ServiceOrders/Mechanic/MechanicView.vue';
import ServiceOrderRemarksBox from '@/Components/ServiceOrders/ServiceOrderRemarksBox.vue';
import ServiceOrderPhotosBox from '@/Components/ServiceOrders/ServiceOrderPhotosBox.vue';
import { useServiceOrderView } from '@/Composables/useServiceOrderView.js';
import { useMaterialPermissions } from '@/Composables/useMaterialLines.js';
import TourButton from '@/Components/Tour/TourButton.vue';
import { useTour, announceTourPage, leaveTourPage, onceIntoChapter } from '@/Composables/useTour';
import { exampleTaskInstance, exampleTaskCompleted, exampleTaskSigned, exampleMacro } from '@/Tours/examples';
import { showError } from '@/Utilities/notification.js';

const props = defineProps({
    crew: { type: Object, default: null },
    customerAssets: { type: Array, default: () => [] },
    customerTickets: { type: Array, default: () => [] },
    serviceOrder: {
        type: Object,
        required: true
    },
    allTaskInstances: { type: Array, default: () => [] },
    combinedMaterials: { type: Array, default: () => [] },
    combinedFreeformMaterials: { type: Array, default: () => [] },
    allMaterials: {
        type: Array,
        required: true
    },
    materialsUseAjax: { type: Boolean, default: false },
    materialCategories: { type: Array, default: () => [] },
    materialUsageUnits: { type: Array, default: () => [] },
    customFields: {
        type: Array,
        default: () => [],
    },
    stages: { type: Array, default: () => [] },
    closedStageId: { type: [Number, null], default: null },
    incompleteStageId: { type: [Number, null], default: null },
    customers: { type: Array, default: () => [] },
    availableTasks: { type: Array, default: () => [] },
    taskChecks: { type: Array, default: () => [] },
    taskChecklists: { type: Array, default: () => [] },
    /** The macros this person may run here, each with what its steps ask. */
    macros: { type: Array, default: () => [] },
    macroLocations: { type: Array, default: () => [] },
    contacts: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] },
    bundlePartsByProduct: { type: Object, default: () => ({}) },
    optionalPartsByProduct: { type: Object, default: () => ({}) },
    userRoles: { type: Array, default: () => [] },
    projects: { type: Array, default: () => [] },
    administrationSystems: { type: Array, default: () => [] },
    usersMissingTimes: { type: Array, default: () => [] },
    defaultLeadingColor: { type: String, default: 'event' },
    eventWidgetEvents: { type: Array, default: () => [] },
    /** Whether an appointment of this werkbon falls on a later day, whoever executes it. */
    plannedAfterToday: { type: Boolean, default: false },
    mapLocation: { type: Object, default: () => ({ address: null, source: null }) },
    /** Whether the reader executes this werkbon, on it or on one of its appointments. */
    viewerExecutes: { type: Boolean, default: false },
    mayReadServiceJobs: { type: Boolean, default: false },
    mayAddServiceJobs: { type: Boolean, default: false },
    /** How remarks and photos are laid out, in both views: separate, tabbed or unified (useAudienceLayout). */
    remarksAndPhotosLayout: { type: String, default: 'separate' },
});

const { view, preview } = useServiceOrderView(() => props.viewerExecutes);
const isMonteurView = computed(() => view.value === 'monteur');
const runnableMacros = computed(() => (props.serviceOrder.is_closed ? [] : props.macros));
const { canSee: canSeeMaterials } = useMaterialPermissions();

const viewOptions = [
    { value: 'standaard', label: 'Standaard', icon: LayoutList },
    { value: 'monteur', label: 'Monteur', icon: HardHat },
];

const missingTimes = ref(props.usersMissingTimes);
watch(() => props.usersMissingTimes, (value) => { missingTimes.value = value });

const showCloseModal = ref(false);
const quoteDrawerOpen = ref(false);


const internalCustomers = computed(() =>
    props.customers.map(c => ({ id: c.id, name: c.name }))
);

const internalProjects = computed(() =>
    props.projects.map(p => ({ id: p.id, name: projectLabel(p) }))
);

const selectedProject = computed(() =>
    props.projects.find(p => p.id === form.project_id) ?? props.serviceOrder.project
);

const selectedCustomer = computed(() =>
    props.customers.find(c => c.id === form.customer_id) ?? props.serviceOrder.customer
);

const internalTickets = ref([]);

watch(
    () => [props.serviceOrder.tickets, props.customerTickets],
    ([newTickets, availableTickets]) => {
        if (!hasPermission('ticket.add_to_serviceorder')) {
            internalTickets.value = [];
            return;
        }
        const attachedIds = new Set(newTickets.map(t => t.id));
        internalTickets.value = availableTickets.slice()
            .filter(ticket => ticket.status !== 'Gesloten' && !attachedIds.has(ticket.id))
            .sort((a, b) =>
                a.asset.product.product_type.name.localeCompare(b.asset.product.product_type.name)
            )
            .map((ticket) => {
                return {
                    id: ticket.id,
                    name: `${ticket.asset.product.product_type.name}: ${ticket.asset.product.brand.name} ${ticket.asset.product.model} (${ticket.asset.serial_number}), ${ticket.subject}`,
                    subject: ticket.subject,
                    description: ticket.description,
                    priority: ticket.priority,
                    created_at: ticket.created_at,
                    product_type: ticket.asset.product.product_type.name,
                    asset_name: `${ticket.asset.product.brand.name} ${ticket.asset.product.model}`,
                    serial_number: ticket.asset.serial_number,
                };
            })
    },
    { deep: true, immediate: true }
)

const customerAssets = computed(() =>
    props.customerAssets.map(asset => {
        const jobs = asset.servicejobs ?? []
        const completed = jobs.map(j => j.completed_on).filter(Boolean).sort()
        return {
            ...mapAssetForSelect(asset),
            date_in_service: asset.date_in_service ? nlDate(asset.date_in_service) : null,
            next_service_date: asset.next_service_date ? nlDate(asset.next_service_date) : null,
            last_service_date: completed.length ? nlDate(completed[completed.length - 1]) : null,
            total_servicejobs: jobs.length,
        }
    })
);
const selectedAssets = ref([]);
const selectedAsset = computed(() => selectedAssets.value.length === 1 ? selectedAssets.value[0] : null);
const presentAssetIds = computed(() => props.serviceOrder.servicejobs.map(job => job.asset_id));

const ticketsLastUpdate = computed(() => {
    if (!props.serviceOrder.tickets.length) return null;
    return props.serviceOrder.tickets.reduce((max, t) =>
        t.updated_at > max ? t.updated_at : max,
        props.serviceOrder.tickets[0].updated_at
    );
});

const ticketPriorityIconBg = (priority) => {
    const p = priority.toLowerCase();
    if (p === 'hoog') return 'bg-red-100 dark:bg-red-900/30';
    if (p === 'normaal') return 'bg-amber-100 dark:bg-amber-900/30';
    return 'bg-green-100 dark:bg-green-900/30';
};
const ticketPriorityIconColor = (priority) => {
    const p = priority.toLowerCase();
    if (p === 'hoog') return 'text-red-600 dark:text-red-400';
    if (p === 'normaal') return 'text-amber-600 dark:text-amber-400';
    return 'text-green-600 dark:text-green-400';
};
const ticketPriorityBadgeClass = (priority) => {
    const p = priority.toLowerCase();
    if (p === 'hoog') return 'bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300';
    if (p === 'normaal') return 'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300';
    return 'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-300';
};

const ticketToSolve = ref(null);

/**
 * Only the fields this page edits through the autosave. The form outlives every save on
 * the page, so anything else in it would be sent back at the value it had when the page
 * loaded: a stage changed since then would be moved back, or refused for whoever may
 * only close the werkbon.
 */
const form = useForm({
    customer_id: props.serviceOrder.customer_id,
    type: props.serviceOrder.type,
    project_id: props.serviceOrder.project_id,
    location_id: props.serviceOrder.location_id,
    contact_id: props.serviceOrder.contact_id,
    order_date: props.serviceOrder.order_date,
    external_purchaseorder_no: props.serviceOrder.external_purchaseorder_no,
    external_invoice_no: props.serviceOrder.external_invoice_no,
    execution_location: props.serviceOrder.execution_location,
    title: props.serviceOrder.title,
    description: props.serviceOrder.description,
    financial_comments: props.serviceOrder.financial_comments,
    actual_start_time: props.serviceOrder.actual_start_time ? props.serviceOrder.actual_start_time.substring(0, 5) : null,
    actual_end_time: props.serviceOrder.actual_end_time ? props.serviceOrder.actual_end_time.substring(0, 5) : null,
});

const { locations: locationOptions, load: loadLocations, message: locationMessage, add: addLocation } = useCustomerLocations();

const selectedLocation = computed(() => {
    if (!form.location_id) return null;
    const fromOptions = locationOptions.value.find(l => l.id === form.location_id);
    if (fromOptions) return fromOptions;
    const saved = props.serviceOrder.linked_location;
    return saved && saved.id === form.location_id ? saved : null;
});

// Combo options carry `name` ("titel – plaats"); the eager-loaded relation carries `title`.
const selectedLocationLabel = computed(() =>
    selectedLocation.value ? (selectedLocation.value.name ?? selectedLocation.value.title) : null
);

const onLocationChange = (value) => {
    form.location_id = value;
    if (value) {
        form.execution_location = null;
    }
};

onMounted(() => loadLocations(form.customer_id));

/**
 * A location and a contact person belong to one customer, so another customer empties
 * both. Going back to the saved customer, by cancelling or by a refused save, brings the
 * saved ones back with it rather than leaving the werkbon looking as if it never had them.
 */
watch(() => form.customer_id, (customerId) => {
    const isSaved = customerId === props.serviceOrder.customer_id;
    form.location_id = isSaved ? props.serviceOrder.location_id : null;
    form.contact_id = isSaved ? props.serviceOrder.contact_id : null;
    loadLocations(customerId);
});

const showOpenTasksAlert = ref(false);

const visibleTaskInstanceIds = computed(
    () => new Set((props.serviceOrder.task_instances ?? []).map(instance => instance.id))
);

function roleLabel(names) {
    if (names.length === 0) return 'een andere rol';

    return (names.length === 1 ? 'de rol ' : 'de rollen ') + names.join(', ');
}

/**
 * Read from the unfiltered list: a task hidden behind a user role the reader does not have
 * blocks the close just as hard, and is precisely what the alert has to name.
 */
const openTaskInstances = computed(() => props.allTaskInstances
    .filter(instance => !instance.is_complete && !instance.is_cancelled)
    .map(instance => ({
        id: instance.id,
        title: taskInstanceTitle(instance),
        visible: visibleTaskInstanceIds.value.has(instance.id),
        roleLabel: roleLabel((instance.user_roles ?? []).map(role => role.name)),
    }))
);

const hiddenOpenTaskCount = computed(() => openTaskInstances.value.filter(task => !task.visible).length);

/** Everything missing from the reader's own list entirely, finished or not. */
const hiddenTaskCount = computed(
    () => props.allTaskInstances.filter(instance => !visibleTaskInstanceIds.value.has(instance.id)).length
);

function closeViaStage() {
    if (!isSigned.value && !mayCloseUnsigned.value) {
        alert('Vul zowel de naam als de handtekening in om de werkbon te kunnen afsluiten.')
        return
    }
    const withoutSignature = isSigned.value ? '' : ' zonder handtekening van de klant'
    if (!confirm('Weet je zeker dat je de werkbon' + withoutSignature + ' wilt sluiten? Je kunt er daarna geen wijzigingen meer in aanbrengen.')) {
        return
    }
    onStageChange(props.closedStageId)
}

function updateWorkCompleted(work_completed) {
    useForm({
        customer_id: props.serviceOrder.customer.id,
        work_completed,
    }).patch(`/serviceorders/${props.serviceOrder.id}`, {
        preserveScroll: true,
        onError: (errors) => {
            showError(errors.work_completed || Object.values(errors)[0])
        },
    })
}

function handleSignatureConfirm({ signed_by, signature_base64 }) {
    useForm({
        customer_id: props.serviceOrder.customer.id,
        signed_by,
        signature_base64,
    }).patch(`/serviceorders/${props.serviceOrder.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            showCloseModal.value = false
        },
        onError: (errors) => {
            showError(errors.signed_by || errors.signature_base64 || Object.values(errors)[0])
        },
    })
}

function clearSignature() {
    if (!confirm('Weet je zeker dat je de handtekening en de naam van de ondertekenaar wilt wissen?')) {
        return
    }
    router.delete(`/serviceorders/${props.serviceOrder.id}/signature`, {
        preserveScroll: true,
        onError: (errors) => {
            showError(errors.signature || Object.values(errors)[0])
        },
    })
}

function reopenViaStage() {
    onStageChange(null)
}

function markIncompleteViaStage() {
    if (!confirm('Weet je zeker dat je deze werkbon als onvolledig wilt markeren?')) {
        return
    }
    onStageChange(props.incompleteStageId)
}

function onStageChange(stage_id) {
    if (!hasPermission('serviceorder.update') && !hasPermission('serviceorder.close') && !hasPermission('serviceorder.mark_partially_complete')) {
        showError('Je hebt geen toestemming om de werkbon status te wijzigen.');
        return;
    }
    const form = useForm({
        customer_id: props.serviceOrder.customer.id,
        service_order_stage_id: stage_id,
    })
    form.patch(`/serviceorders/${props.serviceOrder.id}`, {
        preserveScroll: true,
        onError: (errors) => {
            /**
             * Open tasks get the dialog rather than a line at the bottom of the screen: the
             * reason is a list, and part of that list is missing from the overview the
             * reader is looking at. A flash that does not say so sends them hunting for
             * something that, for them, is not there.
             *
             * Unless this page has never heard of those tasks, in which case it went stale
             * since it loaded. An empty dialog would swallow the refusal, so the server's
             * own sentence stands in.
             */
            if (errors.open_task_instances && openTaskInstances.value.length > 0) {
                showOpenTasksAlert.value = true
                return
            }
            showError(errors.service_order_stage_id || Object.values(errors)[0])
        },
    })
}

const addingServiceJobs = ref(false);

/** One keuring per machine picked in the selector; the selection empties once they are on the werkbon. */
const addServiceJobsForSelectedAssets = () => {
    addingServiceJobs.value = true;
    router.post(`/serviceorders/${props.serviceOrder.id}/servicejobs`, { asset_ids: selectedAssets.value.map(asset => asset.id) }, {
        preserveScroll: true,
        onSuccess: (page) => {
            if (!page.props.flash?.error) selectedAssets.value = [];
        },
        onError: (errors) => showError(Object.values(errors)[0]),
        onFinish: () => addingServiceJobs.value = false,
    });
};

const isReverting = ref(false);

const typeOptions = [
    { value: 'installation', title: 'Installatie' },
    { value: 'service', title: 'Service' },
    { value: 'mixed', title: 'Gemengd' },
]

/**
 * Saves each edited field as it changes. It stands aside while the customer differs from
 * the saved one: emptying the location and contact is part of a customer change, and
 * saving that on its own would carry the new customer along before anyone was asked about
 * the machines.
 */
watch(
    [
        () => form.title,
        () => form.description,
        () => form.order_date,
        () => form.external_purchaseorder_no,
        () => form.external_invoice_no,
        () => form.financial_comments,
        () => form.execution_location,
        () => form.location_id,
        () => form.contact_id,
        () => form.actual_start_time,
        () => form.actual_end_time,
        () => form.project_id,
        () => form.type,
    ],
    () => {
        if (isReverting.value) {
            isReverting.value = false;
            return;
        }
        if (form.customer_id !== props.serviceOrder.customer_id) {
            return;
        }
        form.put(`/serviceorders/${props.serviceOrder.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                form.defaults();
            },
            onError: (errors) => {
                isReverting.value = true;
                form.reset();
                showError(errors);
            }
        });
    }
)

const showTransferModal = ref(false);

/**
 * Customer changes are kept out of the auto-save watcher above: the jobs on this werkbon
 * sit on the current customer's machines, so moving the werkbon has to say what happens to
 * them before anything is saved. Without jobs there is nothing to strand.
 */
watch(() => form.customer_id, (customerId) => {
    if (isReverting.value) {
        isReverting.value = false;
        return;
    }

    if (customerId === props.serviceOrder.customer.id) {
        return;
    }

    if (!props.serviceOrder.servicejobs.length) {
        form.put(`/serviceorders/${props.serviceOrder.id}`, {
            preserveScroll: true,
            onSuccess: () => form.defaults(),
        });
        return;
    }

    showTransferModal.value = true;
});

function onTransferConfirm({ asset_strategy, location_map }) {
    form.transform(data => ({ ...data, asset_strategy, location_map }))
        .put(`/serviceorders/${props.serviceOrder.id}`, {
            preserveScroll: true,
            onSuccess: () => form.defaults(),
            onError: (errors) => {
                isReverting.value = true;
                form.reset();
                showError(errors);
            },
            onFinish: () => form.transform(data => data),
        });
}

function onTransferCancel() {
    isReverting.value = true;
    form.customer_id = props.serviceOrder.customer.id;
}

const attachTicket = () => {
    if (!hasPermission('ticket.add_to_serviceorder')) return;
    if (!ticketToSolve.value) return;
    const id = ticketToSolve.value;
    ticketToSolve.value = null;
    form.post(`/serviceorders/${props.serviceOrder.id}/tickets/${id}`, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            internalTickets.value = internalTickets.value.filter(ticket => ticket.id !== id);
        }
    });
};

watch(ticketToSolve, (id) => {
    if (id) attachTicket();
});

const showNewTicketDrawer = ref(false);
const newTicketAsset = ref(null);
const newTicketForm = useForm({
    asset_id: null,
    subject: '',
    description: '',
    priority: 'Normaal',
    status: 'Open',
});
const attachForm = useForm({});

const createAndAttachTicket = () => {
    newTicketForm.asset_id = newTicketAsset.value?.id ?? null;
    newTicketForm.post('/tickets', {
        preserveScroll: true,
        onSuccess: () => {
            const newTicket = usePage().props.flash?.extra?.ticket;
            if (newTicket?.id) {
                attachForm.post(`/serviceorders/${props.serviceOrder.id}/tickets/${newTicket.id}`, {
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => {
                        showNewTicketDrawer.value = false;
                        newTicketForm.reset();
                        newTicketAsset.value = null;
                    },
                });
            } else {
                showNewTicketDrawer.value = false;
                newTicketForm.reset();
            }
        },
    });
};

const selectedExportItem = ref(null);

const openExportPdf = () => {
    const item = selectedExportItem.value;

    if (item.type === 'werkbon') {
        openInNewTab(`/serviceorders/${props.serviceOrder.id}/export/pdf`, `werkbon-${props.serviceOrder.id}.pdf`);
    } else {
        openInNewTab(`/servicejobs/${item.id}/export/pdf`, `keuring-${item.id}.pdf`);
    }
};
const exportEmailing = ref(false);
const exportEmailForm = useForm({});

const selectExportItem = (type, id = null) => {
    if (selectedExportItem.value?.type === type && selectedExportItem.value?.id === id) {
        selectedExportItem.value = null;
        return;
    }
    selectedExportItem.value = { type, id };
};

const emailSelectedPdf = () => {
    if (!selectedExportItem.value || exportEmailing.value) return;
    if (selectedExportItem.value.type === 'werkbon') {
        if (!props.serviceOrder.is_closed) {
            alert('Sluit de werkbon af voordat je de PDF kunt e-mailen.');
            return;
        }
        exportEmailing.value = true;
        exportEmailForm.post(`/serviceorders/${props.serviceOrder.id}/email-pdf`, {
            preserveScroll: true,
            onFinish: () => { exportEmailing.value = false; }
        });
    } else {
        exportEmailing.value = true;
        exportEmailForm.post(`/servicejobs/${selectedExportItem.value.id}/email-pdf`, {
            preserveScroll: true,
            onFinish: () => { exportEmailing.value = false; }
        });
    }
};

const sendForm = useForm({});
const sendToAdministration = () => {
    if (props.serviceOrder.sent_to_administration) {
        return;
    }
    if (!props.serviceOrder.is_closed) {
        alert('Sluit de werkbon af voordat je hem naar de administratie verstuurt.');
        return;
    }
    sendForm.post(`/serviceorders/${props.serviceOrder.id}/send-to-administration`, {
        preserveScroll: true,
    });
};

const copyDialogOpen = ref(false);
const copyExample = ref(false);

const deleteServiceOrder = () => {
    if (confirm('Weet je zeker dat je deze werkbon wilt verwijderen? Dit kan niet ongedaan worden gemaakt.')) {
        router.delete(`/serviceorders/${props.serviceOrder.id}`)
    }
}

const materialsSubtotal = computed(() => {
    return props.serviceOrder.materials.reduce((sum, m) => {
        return sum + lineTotal(m);
    }, 0);
});
const materialsVat = computed(() => materialsSubtotal.value * 0.21);
const materialsTotal = computed(() => materialsSubtotal.value + materialsVat.value);


const showFinancial = ref(false);
const canSeeFinancials = computed(() => hasPermission('serviceorder.see_financials'));
const canExport = computed(() => hasAnyPermission(['serviceorder.export_pdf', 'serviceorder.email_pdf', 'servicejob.export_pdf', 'servicejob.mail_pdf', 'integration.send_serviceorder']));

const chapterHeaders = computed(() => [
    'Details',
    ...(canSeeFinancials.value ? ['Administratie'] : []),
    ...(canExport.value ? ['Exporteren'] : []),
])
const exportSlot = computed(() => `chapter-${canSeeFinancials.value ? 2 : 1}`)
const chapter = ref(0);

/** Opens the tab called `header`, and says how to go back to the one that was open. */
function showChapter(header) {
    const index = chapterHeaders.value.indexOf(header);
    if (index < 0 || chapter.value === index) return null;
    const before = chapter.value;
    chapter.value = index;

    return () => { chapter.value = before; };
}

/**
 * The werkbon is a rondleiding page in both views, while its button moves with the
 * view: the page says so itself, so switching views never ends a rondleiding.
 */
onMounted(() => announceTourPage('werkbon'));
onBeforeUnmount(() => leaveTourPage('werkbon'));

/** The werkbon as both views show it: with the rondleiding's example task after its own tasks, if any. */
const exampleTask = ref(null);
const shownServiceOrder = computed(() => (exampleTask.value
    ? { ...props.serviceOrder, task_instances: [...(props.serviceOrder.task_instances ?? []), exampleTask.value] }
    : props.serviceOrder));

/** The macros the button offers: the rondleiding's example when there is none to run yet. */
const shownExampleMacro = ref(null);
const shownMacros = computed(() => (shownExampleMacro.value ? [shownExampleMacro.value] : runnableMacros.value));

/**
 * The werkbon's own buttons: a row of them on a wide screen, behind the three dots
 * on a smaller one so the breadcrumb keeps its room. The macro dialog stands
 * outside both, because a menu closes the moment a macro is picked.
 */
const moreMenu = ref(null);
const macroDialog = ref(null);
const runMacro = macro => macroDialog.value.start(macro);
const moreButtonClass = `${usePillButton()} text-gray-700 hover:bg-gray-50 dark:text-slate-200 dark:hover:bg-slate-700`;
const mayChangeType = computed(() => hasPermission('serviceorder.change_type') && !props.serviceOrder.is_closed);
const mayCopy = computed(() => hasPermission('serviceorder.create'));
const mayDelete = computed(() => hasPermission('serviceorder.delete') && !props.serviceOrder.sent_to_administration);
const hasActions = computed(() => mayChangeType.value || shownMacros.value.length > 0 || mayPlanServiceOrder(props.serviceOrder)
    || canMakeQuotes() || mayCopy.value || mayDelete.value);

const mayEditTitle = computed(() => hasPermission('serviceorder.update') && !props.serviceOrder.is_closed);

/** Saved as typed, without the spaces around it; only spaces is no title. */
function saveTitle(event) {
    event.target.value = event.target.value.trim();
    form.title = event.target.value || null;
}

/** Puts the example task on the werkbon, when `wanted` and it is not there yet. */
function placeExampleTask(wanted) {
    if (exampleTask.value || !wanted) return null;
    exampleTask.value = exampleTaskInstance(props.serviceOrder.id);

    return () => { exampleTask.value = null; };
}

/** Moves the example task on, so the buttons that come with that state show. */
function advanceExampleTask(advance) {
    const before = exampleTask.value;
    if (!before) return null;
    exampleTask.value = advance(before);

    return () => { if (exampleTask.value) exampleTask.value = before; };
}

/**
 * Turns the switch to the monteursweergave while the light is on it: once the
 * voice is a third into the first step, or at once when the rondleiding has
 * already gone past that step.
 */
function switchToMechanicView() {
    let undo = null;
    const stop = onceIntoChapter(0.3, () => { undo = preview('monteur'); });

    return () => {
        stop();
        return undo?.();
    };
}

/**
 * The werkbon rondleiding shows both ways of looking at a werkbon without making
 * either the remembered choice, an example task and macro where there are none,
 * the window for signing, and the tabs.
 */
useTour('werkbon', {
    showExampleTask: () => placeExampleTask(!props.serviceOrder.task_instances?.length),
    addExampleTask: () => placeExampleTask(!props.serviceOrder.is_closed),
    completeExampleTask: () => advanceExampleTask(exampleTaskCompleted),
    signExampleTask: () => advanceExampleTask(exampleTaskSigned),
    showExampleMacro: () => {
        if (shownExampleMacro.value || runnableMacros.value.length || props.serviceOrder.is_closed
            || !hasPermission('serviceordermacro.manage')) return null;
        shownExampleMacro.value = exampleMacro();

        return () => { shownExampleMacro.value = null; };
    },
    openActions: () => moreMenu.value?.open() ?? null,
    showStandardView: () => preview('standaard'),
    showMechanicView: () => preview('monteur'),
    switchToMechanicView,
    openSignoff: () => {
        if (showCloseModal.value) return null;
        showCloseModal.value = true;

        return () => { showCloseModal.value = false; };
    },
    openCopy: () => {
        if (copyDialogOpen.value) return null;
        copyExample.value = true;
        copyDialogOpen.value = true;

        return () => {
            copyDialogOpen.value = false;
            copyExample.value = false;
        };
    },
    openAdministration: () => showChapter('Administratie'),
    openExport: () => showChapter('Exporteren'),
});

const showFinancialUi = computed(() => canSeeFinancials.value && showFinancial.value);

const isSigned = computed(() => {
    const name = (props.serviceOrder.signed_by ?? '').toString().trim();
    const sig = (props.serviceOrder.signature_base64 ?? '').toString().trim();
    return name.length > 0 && sig.length > 0;
});

/** The sign-off overview offers to close an open, unsigned werkbon to whoever may, as long as there is a closing fase to go to. */
const mayCloseUnsigned = computed(() => !isSigned.value && !props.serviceOrder.is_closed && props.closedStageId !== null
    && hasPermission('serviceorder.close') && hasPermission('serviceorder.close_without_signature'));

const hasSignatureToClear = computed(() =>
    !!(props.serviceOrder.signed_by ?? '').toString().trim()
    || !!(props.serviceOrder.signature_base64 ?? '').toString().trim()
);

// Build mixed timeline: activities + linked events
const timelineItems = computed(() => {
    const acts = (props.serviceOrder.activities || []).map(a => ({
        id: `act-${a.id}`,
        category: a.category || 'other',
        description: a.description,
        created_at: a.created_at,
        executing_users: a.user ? [a.user] : [],
        via: a.via ?? null,
        metadata: a.metadata ?? null,
        event_key: a.event_key ?? null,
        subject_type: a.subject_type ?? null,
        subject_id: a.subject_id ?? null,
        field_changes: a.field_changes ?? [],
        actor_type: a.actor_type ?? null,
        actor_name: a.actor_name ?? null,
    }));
    const evts = (props.serviceOrder.events || []).map(e => ({
        id: `evt-${e.id}`,
        category: 'event',
        rendered: eventTitle(e),
        description: e.description || '',
        created_at: e.start || e.created_at,
        color: e.event_type?.color || null,
        executing_users: e.executing_users || [],
        status: e.status || null,
    }));
    return acts.concat(evts).sort((a, b) => new Date(b.created_at) - new Date(a.created_at));
});

</script>