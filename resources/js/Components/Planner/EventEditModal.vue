<template>
    <Teleport to="body">
        <div class="fixed inset-0 z-50 flex items-start lg:items-center justify-center px-4 py-4 lg:px-0 lg:py-6 transition-all duration-200"
            :class="visible ? 'bg-black/30 backdrop-blur-sm' : 'bg-transparent'">
            <div class="w-full max-w-2xl max-h-full flex flex-col bg-white dark:bg-gray-900 rounded-2xl shadow-2xl overflow-hidden transition-all duration-200"
                data-tour="planner.appointment" :class="visible ? 'opacity-100 scale-100 translate-y-0' : 'opacity-0 scale-95 translate-y-4'">

                <!-- Header -->
                <div class="flex items-start flex-shrink-0 p-6 pb-5">
                    <div
                        class="flex-shrink-0 w-12 h-12 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-xl flex items-center justify-center mr-4">
                        <CalendarDaysIcon class="h-6 w-6 text-lavoro-blue dark:text-blue-400" />
                    </div>
                    <div class="flex-1 min-w-0">
                        <h2 class="text-xl font-bold text-gray-900 dark:text-white">
                            {{ editingExisting ? 'Wijzig afspraak' : 'Nieuwe afspraak' }}
                        </h2>
                        <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">Plan een bezoek of geplande afspraak
                            in.</p>
                    </div>
                    <button @click="closeModal"
                        class="flex-shrink-0 w-9 h-9 border border-gray-200 dark:border-gray-700 rounded-xl flex items-center justify-center text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:border-gray-300 dark:hover:border-slate-600 transition-colors ml-4">
                        <XMarkIcon class="h-5 w-5" />
                    </button>
                </div>

                <!-- Scrollable body -->
                <div class="px-6 pb-2 flex-1 min-h-0 overflow-y-auto space-y-5">

                    <!-- Start / Einde -->
                    <div data-tour="planner.appointment.times"
                        class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 bg-gray-50 dark:bg-gray-800/60 rounded-xl border border-gray-100 dark:border-gray-700">
                        <div>
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <CalendarDaysIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Start</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <TextInput v-model="form.start_date" label="" type="date" class="flex-1 min-w-30" data-tour="planner.appointment.date"
                                    :has-error="Boolean(form.errors.start)" />
                                <div class="flex grow gap-2" data-tour="planner.appointment.time">
                                    <select v-model="startHour" class="grow" :class="timeSelectClass(Boolean(form.errors.start))">
                                        <option v-for="h in hours" :key="h" :value="h">{{ h }}</option>
                                    </select>
                                    <select v-model="startMinute" class="grow" :class="timeSelectClass(Boolean(form.errors.start))">
                                        <option v-for="m in minutes" :key="m" :value="m">{{ m }}</option>
                                    </select>
                                </div>
                            </div>
                            <p v-if="form.errors.start" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.start }}</p>
                        </div>
                        <div>
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <CalendarDaysIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Einde</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <TextInput v-model="form.end_date" label="" type="date" class="flex-1 min-w-30" data-tour="planner.appointment.date"
                                    :has-error="Boolean(form.errors.end)" />
                                <div class="flex grow gap-2" data-tour="planner.appointment.time">
                                    <select v-model="endHour" class="grow" :class="timeSelectClass(Boolean(form.errors.end))">
                                        <option v-for="h in hours" :key="h" :value="h">{{ h }}</option>
                                    </select>
                                    <select v-model="endMinute" class="grow" :class="timeSelectClass(Boolean(form.errors.end))">
                                        <option v-for="m in minutes" :key="m" :value="m">{{ m }}</option>
                                    </select>
                                </div>
                            </div>
                            <p v-if="form.errors.end" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.end }}</p>
                        </div>
                    </div>

                    <!-- Type / Status -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" data-tour="planner.appointment.type">
                        <div data-tour="planner.appointment.type.field">
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <TagIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Type
                                    afspraak</span>
                            </div>
                            <ComboBox v-model="form.event_type_id" :options="eventTypes" class="w-full"
                                :initial-id="form.event_type_id" :hasError="Boolean(form.errors.event_type_id)"
                                :errorMessage="form.errors.event_type_id" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <CheckCircleIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Status</span>
                            </div>
                            <ComboBox v-model="form.status" :options="eventStatusses" class="w-full"
                                :initial-id="initialStatusId" :emitValue="true" :hasError="Boolean(form.errors.status)"
                                :errorMessage="form.errors.status" />
                        </div>
                    </div>

                    <!-- Titel / Klant -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <DocumentTextIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Titel</span>
                            </div>
                            <TextInput v-model="form.name" label="" type="text" class="w-full"
                                placeholder="Bijv. Onderhoud airco unit" />
                        </div>
                        <div data-tour="planner.appointment.customer">
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <UserIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Klant</span>
                            </div>
                            <ComboBox v-model="selectedCustomer" :options="customerOptions" class="w-full"
                                :initial-id="form.customer_id || customerOptions[0]?.id"
                                :has-external-searching="customersUseAjax" :searching="customerSearching"
                                placeholder="Zoek klant..." @change="searchCustomers" />
                        </div>
                    </div>

                    <!-- Werkbon / Locatie -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div data-tour="planner.appointment.serviceorder">
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <DocumentIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">
                                    Werkbon
                                    <span class="font-normal text-gray-400 dark:text-gray-500">(optioneel)</span>
                                </span>
                            </div>
                            <template v-if="editingExisting && form.no_service_order && !linkingServiceOrder">
                                <p class="text-sm italic text-gray-500 dark:text-gray-400 py-2">
                                    Deze afspraak heeft geen werkbon nodig.
                                </p>
                                <button type="button" @click="startLinkingServiceOrder"
                                    class="text-sm text-lavoro-blue dark:text-blue-400 font-medium hover:underline flex items-center gap-1">
                                    <PlusIcon class="h-4 w-4" />
                                    Werkbon koppelen
                                </button>
                            </template>
                            <template v-else>
                                <ComboBox v-if="!form.create_service_order && !form.no_service_order" v-model="form.eventable_id"
                                    data-tour="planner.appointment.serviceorder.pick"
                                    :options="internalServiceOrders" class="w-full" :initial-id="form.eventable_id"
                                    :disabled="!selectedCustomer" has-external-searching disable-internal-filter
                                    :searching="serviceOrderSearching" placeholder="Zoek werkbon..."
                                    :hasError="Boolean(form.errors.eventable_id)"
                                    :errorMessage="form.errors.eventable_id" @focus="fetchServiceOrders()"
                                    @change="fetchServiceOrders" />
                                <p v-else-if="form.create_service_order" class="text-sm italic text-gray-500 dark:text-gray-400 py-2">
                                    Er wordt een nieuwe werkbon aangemaakt voor de geselecteerde klant.
                                </p>
                                <p v-else class="text-sm italic text-gray-500 dark:text-gray-400 py-2">
                                    Deze afspraak heeft geen werkbon nodig.
                                </p>
                                <label v-if="canCreateServiceOrder && (!editingExisting || linkingServiceOrder)"
                                    data-tour="planner.appointment.serviceorder.create" class="flex items-center gap-2 mt-2 select-none"
                                    :class="selectedCustomer ? 'cursor-pointer' : 'opacity-40 cursor-not-allowed'">
                                    <input type="checkbox" v-model="form.create_service_order" :disabled="!selectedCustomer"
                                        class="rounded border-gray-300 dark:border-slate-600 text-lavoro-blue dark:text-blue-400 focus:ring-lavoro-blue cursor-pointer disabled:cursor-not-allowed" />
                                    <span class="text-sm text-gray-600 dark:text-gray-400">Maak een nieuwe werkbon
                                        aan</span>
                                </label>
                                <label v-if="!editingExisting || linkingServiceOrder" data-tour="planner.appointment.serviceorder.none"
                                    class="flex items-center gap-2 mt-2 select-none cursor-pointer">
                                    <input type="checkbox" v-model="form.no_service_order"
                                        class="rounded border-gray-300 dark:border-slate-600 text-lavoro-blue dark:text-blue-400 focus:ring-lavoro-blue cursor-pointer" />
                                    <span class="text-sm text-gray-600 dark:text-gray-400">Geen werkbon nodig</span>
                                </label>
                            </template>
                        </div>
                        <div data-tour="planner.appointment.location">
                            <div class="flex items-center gap-2 mb-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <BuildingOffice2Icon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Locatie</span>
                            </div>
                            <div class="flex items-center gap-2" v-auto-animate>
                                <TextInput v-if="locationMode === 'freeform'" v-model="form.location" label=""
                                    type="text" class="flex-1 min-w-0" :placeholder="locationPlaceholder"
                                    data-tour="planner.appointment.location.address" />
                                <LocationPicker v-else v-model="selectedLocationId" :customer-id="selectedCustomer"
                                    :options="locationOptions" data-tour="planner.appointment.location.pick"
                                    :initial-id="selectedLocationId" class="flex-1 min-w-0"
                                    :empty-message="locationMessage" placeholder="Kies een locatie"
                                    @created="addLocation"
                                    @update:model-value="onLocationPicked" />

                                <ExclamationTriangleIcon v-if="differsFromServiceOrder"
                                    class="shrink-0 size-5 text-amber-500"
                                    v-tooltip="'Deze afspraak staat op een andere locatie dan de werkbon'" />
                                <ExclamationTriangleIcon v-else-if="hasDeviatingLocation"
                                    class="shrink-0 size-5 text-amber-500"
                                    v-tooltip="'Deze afspraak heeft een eigen adres, niet het adres van de werkbon of de klant'" />

                                <button v-if="locationMode === 'freeform' && canPickLocation" type="button"
                                    data-tour="planner.appointment.location.pick" @click="switchToPickerLocation"
                                    class="shrink-0 p-2 rounded-md text-slate-500 dark:text-slate-400 hover:text-lavoro-blue dark:hover:text-blue-400 hover:bg-lavoro-lightblue dark:hover:bg-blue-900/40 cursor-pointer transition-colors"
                                    v-tooltip="'Kies een locatie van deze klant'">
                                    <LocateFixed class="size-5" />
                                </button>
                                <button v-if="locationMode === 'picker'" type="button"
                                    data-tour="planner.appointment.location.address" @click="switchToFreeformLocation"
                                    class="shrink-0 p-2 rounded-md text-slate-500 dark:text-slate-400 hover:text-lavoro-blue dark:hover:text-blue-400 hover:bg-lavoro-lightblue dark:hover:bg-blue-900/40 cursor-pointer transition-colors"
                                    v-tooltip="'Vrije invoer'">
                                    <PencilSquareIcon class="size-5" />
                                </button>
                            </div>
                            <p v-if="differsFromServiceOrder" class="mt-1 text-xs text-amber-600 dark:text-amber-500">
                                Andere locatie dan de werkbon
                            </p>
                            <p v-else-if="hasDeviatingLocation" class="mt-1 text-xs text-amber-600 dark:text-amber-500">
                                Afwijkend adres
                            </p>
                            <p v-else-if="followsInheritedLocation"
                                class="mt-1 text-xs text-gray-500 dark:text-slate-400">
                                Volgt het adres van de werkbon of de klant
                            </p>
                        </div>
                    </div>

                    <!-- Omschrijving -->
                    <div>
                        <div class="flex items-center gap-2 mb-2">
                            <div
                                class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                <Bars3BottomLeftIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                            </div>
                            <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Omschrijving</span>
                        </div>
                        <div class="relative">
                            <textarea v-model="form.description" rows="4" maxlength="500"
                                class="w-full ring-1 ring-inset ring-gray-300 dark:ring-slate-500 bg-white dark:bg-slate-900 dark:text-white rounded-xl p-3 pb-6 text-sm text-gray-900 placeholder-gray-400 dark:placeholder:text-gray-600 focus:outline-none focus:ring-2 focus:ring-lavoro-blue resize-none"
                                placeholder="Voeg een omschrijving toe aan de afspraak..."></textarea>
                            <span
                                class="absolute bottom-2.5 right-3 text-xs text-gray-400 dark:text-gray-500 pointer-events-none">
                                {{ (form.description || '').length }}/500
                            </span>
                        </div>
                    </div>

                    <!-- Uitvoerende gebruikers -->
                    <div class="pb-2" data-tour="planner.appointment.technicians">
                        <div class="flex items-center justify-between mb-3">
                            <div class="flex items-center gap-2">
                                <div
                                    class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                    <UsersIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                                </div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Uitvoerende
                                    gebruikers</span>
                            </div>
                            <button @click="showUserSelector = !showUserSelector"
                                class="text-sm text-lavoro-blue dark:text-blue-400 font-medium hover:underline flex items-center gap-1">
                                <PlusIcon class="h-4 w-4" />
                                Gebruiker toevoegen
                            </button>
                        </div>

                        <!-- Selected user rows -->
                        <div v-if="selectedUsers.length" class="flex flex-col gap-2 mb-3">
                            <div v-for="user in selectedUsers" :key="user.id" data-tour="planner.appointment.technician"
                                class="flex flex-col gap-2 bg-gray-50 dark:bg-gray-800 rounded-xl px-3 py-2">
                                <div class="flex items-center gap-3">
                                    <img v-if="user.avatar" :src="user.avatar"
                                        class="w-8 h-8 rounded-full object-cover flex-shrink-0" />
                                    <div v-else
                                        class="w-8 h-8 rounded-full bg-lavoro-blue flex items-center justify-center text-white text-xs font-bold flex-shrink-0">
                                        {{ initials(user.name) }}
                                    </div>
                                    <span class="text-sm font-medium text-gray-800 dark:text-gray-200 flex-1 truncate">{{
                                        user.name }}</span>
                                    <div class="flex items-center gap-1.5 shrink-0" data-tour="planner.appointment.break">
                                        <ClockFadingIcon class="h-3.5 w-3.5 text-gray-400" />
                                        <TextInput v-model="userBreaktimes[String(user.id)]" label="" type="number"
                                            class="w-20" :step="10" :min="0" placeholder="0" />
                                        <span class="text-xs text-gray-400">min</span>
                                    </div>
                                    <button @click="removeUser(user.id)"
                                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors">
                                        <XMarkIcon class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                                <ComboBox v-if="userRoles.length" multiple v-model="userRoleSelections[String(user.id)]"
                                    data-tour="planner.appointment.roles"
                                    :options="userRoles" :initial-ids="userRoleSelections[String(user.id)]"
                                    class="w-full" placeholder="Rollen..." />
                                <div class="flex items-center gap-2 mt-1.5 flex-wrap">
                                    <label :for="`diverging-${user.id}`" data-tour="planner.appointment.diverging"
                                        class="flex items-center gap-1.5 text-xs text-gray-600 dark:text-gray-400 select-none cursor-pointer">
                                        <input :id="`diverging-${user.id}`" type="checkbox"
                                            v-model="userDivergingTimes[String(user.id)].has_diverging_times"
                                            class="rounded border-gray-300 dark:border-slate-600 text-lavoro-blue dark:text-blue-400 focus:ring-lavoro-blue cursor-pointer" />
                                        Afwijkende tijden
                                    </label>
                                    <template v-if="userDivergingTimes[String(user.id)].has_diverging_times">
                                        <div class="flex items-center gap-1 ml-2 flex-wrap">
                                            <span class="text-xs text-gray-500 dark:text-gray-400">Start</span>
                                            <select v-model="userDivergingTimes[String(user.id)].startHour" :class="timeSelectClass(false)">
                                                <option v-for="h in hours" :key="h" :value="h">{{ h }}</option>
                                            </select>
                                            <select v-model="userDivergingTimes[String(user.id)].startMinute" :class="timeSelectClass(false)">
                                                <option v-for="m in minutes" :key="m" :value="m">{{ m }}</option>
                                            </select>
                                            <span class="text-xs text-gray-500 dark:text-gray-400 ml-1">Einde</span>
                                            <select v-model="userDivergingTimes[String(user.id)].endHour" :class="timeSelectClass(false)">
                                                <option v-for="h in hours" :key="h" :value="h">{{ h }}</option>
                                            </select>
                                            <select v-model="userDivergingTimes[String(user.id)].endMinute" :class="timeSelectClass(false)">
                                                <option v-for="m in minutes" :key="m" :value="m">{{ m }}</option>
                                            </select>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- User selector -->
                        <Transition enter-active-class="transition-all duration-150 ease-out"
                            enter-from-class="opacity-0 -translate-y-1" enter-to-class="opacity-100 translate-y-0"
                            leave-active-class="transition-all duration-100 ease-in"
                            leave-from-class="opacity-100 translate-y-0" leave-to-class="opacity-0 -translate-y-1">
                            <ComboBox v-if="showUserSelector" v-model="userToAdd" :options="availableUsers"
                                class="w-full" placeholder="Zoek gebruiker..." @update:modelValue="onUserSelected" />
                        </Transition>
                        <p v-if="form.errors.executing_user_ids" class="text-xs text-red-500 mt-1">
                            {{ form.errors.executing_user_ids }}
                        </p>
                    </div>

                    <div v-if="canSendStandardEmail" class="pb-2" data-tour="planner.appointment.email">
                        <div class="flex items-center gap-2 mb-3">
                            <div class="w-6 h-6 bg-lavoro-lightblue dark:bg-blue-900/40 rounded-md flex items-center justify-center">
                                <EnvelopeIcon class="h-3.5 w-3.5 text-lavoro-blue dark:text-blue-400" />
                            </div>
                            <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">E-mail</span>
                        </div>
                        <div class="flex flex-wrap gap-2 mb-3">
                            <ComboBox v-model="selectedStandardEmailId"
                                :options="standardEmails.map(e => ({ id: e.id, name: e.name }))" class="flex-1"
                                placeholder="Kies standaard e-mail..." data-tour="planner.appointment.email.pick" />
                            <button type="button" @click="sendSelectedStandardEmailWithEdit" :disabled="!selectedStandardEmailId"
                                v-tooltip="'Bewerken en verzenden'" data-tour="planner.appointment.email.edit"
                                class="px-3 py-2 rounded-xl border border-lavoro-blue text-lavoro-blue dark:text-blue-400 hover:bg-lavoro-lightblue dark:hover:bg-blue-900/40 disabled:opacity-50">
                                <MailQuestionMark class="h-4 w-4" />
                            </button>
                            <button type="button" @click="sendSelectedStandardEmailDirect"
                                :disabled="!selectedStandardEmailId || sendingDirect"
                                v-tooltip="'Direct verzenden'" data-tour="planner.appointment.email.send"
                                class="px-3 py-2 rounded-xl bg-lavoro-blue text-white hover:bg-blue-700 disabled:opacity-50">
                                <SendHorizontal class="h-4 w-4" />
                            </button>
                        </div>
                        <div v-if="emailHistory.length" class="flex flex-col gap-2" data-tour="planner.appointment.email.history">
                            <div v-for="item in emailHistory" :key="item.id"
                                class="flex items-center justify-between bg-gray-50 dark:bg-gray-800 rounded-lg px-3 py-2 text-sm">
                                <div class="min-w-0">
                                    <p class="text-gray-700 dark:text-gray-300 truncate">{{ item.description }}</p>
                                    <p class="text-xs text-gray-400">{{ nlDate(item.created_at) }} {{ nlTime(item.created_at) }}</p>
                                </div>
                                <button v-if="item.standard_email_id" type="button" @click="resendHistoryItem(item)"
                                    class="text-xs text-lavoro-blue dark:text-blue-400 font-medium hover:underline shrink-0 ml-2">
                                    Opnieuw versturen
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Verwijderen -->
                    <div v-if="canDelete" class="pt-4 pb-2 border-t border-gray-100 dark:border-gray-700" v-auto-animate
                        data-tour="planner.appointment.delete">
                        <button v-if="!deleteArmed" type="button" @click="deleteArmed = true"
                            class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-red-200 dark:border-red-900/60 text-sm font-semibold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition-colors">
                            <TrashIcon class="h-4 w-4" />
                            Afspraak verwijderen
                        </button>
                        <div v-else
                            class="rounded-xl border border-red-200 dark:border-red-900/60 bg-red-50 dark:bg-red-900/20 p-3">
                            <p class="text-sm text-red-700 dark:text-red-300 mb-3">
                                Weet je zeker dat je deze afspraak wilt verwijderen? Dit kan niet ongedaan worden gemaakt.
                            </p>
                            <div class="flex gap-2">
                                <button type="button" @click="deleteArmed = false" :disabled="deleting"
                                    class="flex-1 px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm font-semibold text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors disabled:opacity-50">
                                    Annuleren
                                </button>
                                <button type="button" @click="deleteEvent" :disabled="deleting"
                                    class="flex-1 px-4 py-2.5 rounded-xl bg-red-600 text-sm font-semibold text-white hover:bg-red-700 transition-colors flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                                    <TrashIcon class="h-4 w-4" />
                                    {{ deleting ? 'Verwijderen...' : 'Ja, verwijderen' }}
                                </button>
                            </div>
                        </div>
                    </div>

                </div>

                <div v-if="collisionWarning.collision" class="flex-shrink-0 px-6 pt-4">
                    <CollisionList :collision="collisionWarning.collision" @alternative="takeAlternative" />
                </div>

                <!-- Footer -->
                <div
                    class="flex items-end sm:items-center justify-between flex-shrink-0 px-6 py-4 border-t border-gray-100 dark:border-gray-700">
                    <button @click="closeModal"
                        class="px-6 py-2.5 border border-gray-200 dark:border-gray-600 rounded-xl text-sm font-semibold text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                        Annuleren
                    </button>

                    <div class="flex flex-col sm:flex-row gap-4">
                        <!-- Voorlopig -->
                        <div class="flex items-center gap-3 py-1" data-tour="planner.appointment.preliminary">
                            <input id="is_preliminary" type="checkbox" v-model="form.is_preliminary"
                                class="h-4 w-4 rounded border-gray-300 dark:border-slate-600 text-lavoro-blue dark:text-blue-400 focus:ring-lavoro-blue cursor-pointer" />
                            <label for="is_preliminary"
                                class="flex items-center gap-1.5 text-sm font-medium text-gray-700 dark:text-gray-300 cursor-pointer select-none">
                                <ExclamationTriangleIcon class="h-4 w-4 text-amber-500" />
                                Voorlopig
                            </label>
                        </div>
                        <button @click="save" :disabled="saving || deleting"
                            class="px-6 py-2.5 bg-lavoro-blue rounded-xl text-sm font-semibold text-white hover:bg-blue-700 transition-colors flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                            <CheckIcon class="h-4 w-4" />
                            {{ saving ? 'Opslaan...' : collisionWarning.collision ? 'Toch opslaan' : 'Opslaan' }}
                        </button>
                    </div>
                </div>

            </div>
        <EmailPreviewModal :key="previewModalKey" :open="previewModal.open" @update:open="previewModal.open = $event"
            :event-id="previewModal.eventId" :standard-email-id="previewModal.standardEmailId" :to="previewModal.to"
            :subject="previewModal.subject" :body="previewModal.body" :trigger="previewModal.trigger"
            :editable="previewModal.editable" @sent="onEmailSent" />
        <ServiceOrderCustomerChangeDialog :open="serviceOrderChange.open"
            :service-order-id="serviceOrderChange.service_order_id"
            :old-customer-name="serviceOrderChange.old_customer_name"
            :new-customer-name="serviceOrderChange.new_customer_name" @move="confirmServiceOrderMove"
            @detach="confirmServiceOrderDetach" @cancel="cancelServiceOrderChange" />
        <ServiceOrderLocationDialog :open="locationQuestion.open" :question="locationQuestion"
            @confirm="answerLocationQuestion(true)" @decline="answerLocationQuestion(false)" />
        </div>
    </Teleport>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue'
import { useForm } from '@inertiajs/vue3'
import axios from 'axios'
import {
    XMarkIcon, CalendarDaysIcon, TagIcon, CheckCircleIcon, DocumentTextIcon,
    UserIcon, DocumentIcon, BuildingOffice2Icon, Bars3BottomLeftIcon,
    UsersIcon, PlusIcon, CheckIcon, ExclamationTriangleIcon, EnvelopeIcon,
    PencilSquareIcon, TrashIcon,
} from '@heroicons/vue/24/outline'
import { ClockFading as ClockFadingIcon, LocateFixed, MailQuestionMark, SendHorizontal } from '@lucide/vue'
import TextInput from '@/Components/UI/TextInput.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import EmailPreviewModal from '@/Components/EmailPreviewModal.vue'
import ServiceOrderCustomerChangeDialog from '@/Components/Planner/ServiceOrderCustomerChangeDialog.vue'
import ServiceOrderLocationDialog from '@/Components/Planner/ServiceOrderLocationDialog.vue'
import CollisionList from '@/Components/Planner/CollisionList.vue'
import { alternativeMoments, useInlineCollisions } from '@/Composables/useCollisionConfirm.js'
import { formatAddress, formatLocalDateAsISO, localToUtcDatetime, nlTime, hasPermission, nlDate, initials } from '@/Utilities/Utilities'
import { useComboSearch } from '@/Composables/useComboSearch'
import { useCustomerLocations } from '@/Composables/useCustomerLocations'
import LocationPicker from '@/Components/Locations/LocationPicker.vue'
import { useStandardEmailPreview } from '@/Composables/useStandardEmailPreview'
import { useScrollLock } from '@/Composables/useScrollLock'
import { showError, showSuccess } from '@/Utilities/notification.js'

const props = defineProps({
    eventTypes: { type: Array, default: () => [] },
    eventStatusses: { type: Array, default: () => [] },
    allCustomers: { type: Array, default: () => [] },
    customersUseAjax: { type: Boolean, default: false },
    allServiceOrders: { type: Array, default: () => [] },
    allUsers: { type: Array, default: () => [] },
    userRoles: { type: Array, default: () => [] },
    initial: { type: Object, required: true },
    editingExisting: { type: Boolean, default: false },
    allowDelete: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'saved', 'deleted'])
const { lock: lockScroll, unlock: unlockScroll } = useScrollLock()

const visible = ref(false)
const saving = ref(false)
const deleting = ref(false)
const deleteArmed = ref(false)
const linkingServiceOrder = ref(false)
const showUserSelector = ref(false)
const userToAdd = ref(null)
const standardEmails = ref([])
const emailHistory = ref([])
const selectedStandardEmailId = ref(null)
const sendingDirect = ref(false)
const { previewModal, previewModalKey, openPreview, sendDirect } = useStandardEmailPreview()

function snapMinute(time) {
    if (!time) return '08:00'
    const [h, m] = time.split(':').map(Number)
    const snapped = Math.round(m / 15) * 15
    if (snapped === 60) return `${String(h + 1).padStart(2, '0')}:00`
    return `${String(h).padStart(2, '0')}:${String(snapped).padStart(2, '0')}`
}

const form = useForm({
    id: props.initial.id || '',
    event_type_id: props.initial.event_type_id || props.eventTypes[0]?.id || '',
    name: props.initial.name || '',
    description: props.initial.description || '',
    status: props.initial.status || props.eventStatusses[0]?.name || 'Gepland',
    start_date: formatLocalDateAsISO(props.initial.start),
    end_date: formatLocalDateAsISO(props.initial.end),
    start_time: snapMinute(nlTime(props.initial.start)),
    end_time: snapMinute(nlTime(props.initial.end)),
    eventable_type: props.initial.eventable_type || '\\App\\Models\\ServiceOrder',
    eventable_id: props.initial.eventable_id || '',
    customer_id: props.initial.customer_id || null,
    location: props.initial.location || '',
    location_id: props.initial.location_id || null,
    executing_user_ids: props.initial.executing_user_ids || [],
    create_service_order: false,
    no_service_order: props.initial.no_service_order || false,
    is_preliminary: props.initial.is_preliminary || false,
    service_order_customer_action: null,
    service_order_location_action: null,
})

const userBreaktimes = ref(
    Object.fromEntries(
        (props.initial.executing_users || []).map(u => [String(u.id), u.breaktime ?? 0])
    )
)

const userRoleSelections = ref(
    Object.fromEntries(
        (props.initial.executing_users || []).map(u => [String(u.id), u.user_role_ids ?? []])
    )
)

const userDivergingTimes = ref(
    Object.fromEntries(
        (props.initial.executing_users || []).map(u => {
            const start = u.diverging_start ? u.diverging_start.slice(0, 5) : '08:00'
            const end   = u.diverging_end   ? u.diverging_end.slice(0, 5)   : '09:00'
            return [String(u.id), {
                has_diverging_times: u.has_diverging_times ?? false,
                startHour:   start.split(':')[0],
                startMinute: start.split(':')[1],
                endHour:     end.split(':')[0],
                endMinute:   end.split(':')[1],
            }]
        })
    )
)

// Ensure entries exist for all initial IDs even when executing_users is absent (openCreate path)
;(props.initial.executing_user_ids || []).forEach(id => {
    const key = String(id)
    if (userBreaktimes.value[key] === undefined) userBreaktimes.value[key] = 0
    if (userRoleSelections.value[key] === undefined) userRoleSelections.value[key] = []
    if (userDivergingTimes.value[key] === undefined) {
        userDivergingTimes.value[key] = { has_diverging_times: false, startHour: '08', startMinute: '00', endHour: '09', endMinute: '00' }
    }
})

const initialStatusId = computed(() =>
    props.eventStatusses.find(s => s.name === form.status)?.id || props.eventStatusses[0]?.id || ''
)

const initialCustomerOptions = props.allCustomers.length
    ? props.allCustomers
    : (props.initial.customer_id && props.initial.customer_name
        ? [{ id: props.initial.customer_id, name: props.initial.customer_name }]
        : [])

const { options: customerOptions, searching: customerSearching, search: searchCustomers } =
    useComboSearch('customers', initialCustomerOptions, props.customersUseAjax)

const selectedCustomer = ref(
    props.initial.customer_id
    || props.allCustomers[0]?.id
    || null
)

/**
 * In AJAX mode every search replaces the option list, so the customer a user is
 * switching away from may no longer be in it. The dialog has to name both sides
 * of the swap, so remember every name that passes through.
 */
const customerNameCache = ref(
    Object.fromEntries(initialCustomerOptions.map(c => [String(c.id), c.name]))
)
if (props.initial.customer_id && props.initial.customer_name) {
    customerNameCache.value[String(props.initial.customer_id)] = props.initial.customer_name
}
watch(customerOptions, (options) => {
    options.forEach(c => { customerNameCache.value[String(c.id)] = c.name })
}, { immediate: true })

function customerName(id) {
    return customerNameCache.value[String(id)] || 'onbekende klant'
}

/**
 * An appointment is either at one of the customer's locations (location_id) or
 * at a free-text address. Picking a location also writes its address into the
 * free-text field, so consumers that read `location` keep working; the link
 * stays the source of truth. The picker is offered once the selected customer
 * has locations, or, to whoever may make one, as soon as there is a customer to
 * make it on.
 */
const { locations: locationOptions, load: loadCustomerLocations, message: locationMessage, add: addLocation } = useCustomerLocations()
const canCreateLocation = hasPermission('location.create')
const canPickLocation = computed(() =>
    locationOptions.value.length > 0 || (canCreateLocation && Boolean(selectedCustomer.value))
)
const locationMode = ref(props.initial.location_id ? 'picker' : 'freeform')
const selectedLocationId = ref(props.initial.location_id || null)

/**
 * The field holds the appointment's own address and nothing else, so leaving it
 * empty is a real answer: the escalation takes over. The address that would be
 * used then stands behind it as the placeholder.
 */
const locationPlaceholder = computed(() =>
    props.initial.inherited_location || 'Zoek locatie...'
)

const followsInheritedLocation = computed(() =>
    !form.location && !form.location_id && !!props.initial.inherited_location
)

/**
 * The backend resolved that the saved address is this appointment's own, not the
 * one its werkbon, project or customer would hand it. That is a fact about what
 * is stored, so the badge follows the saved value: touching the field drops it.
 */
const hasDeviatingLocation = computed(() =>
    props.initial.has_deviating_location === true
    && form.location === (props.initial.location || '')
    && (form.location_id ?? null) === (props.initial.location_id ?? null)
)

function onLocationPicked(id) {
    selectedLocationId.value = id
    form.location_id = id
    const loc = locationOptions.value.find(l => l.id === id)
    if (loc) {
        form.location = formatAddress(loc)
    }
    if (id && linkedServiceOrderId.value) {
        askToApplyLocation(linkedServiceOrderId.value)
    } else {
        forgetLocationAnswer('apply')
    }
}

function switchToPickerLocation() {
    locationMode.value = 'picker'
}

function switchToFreeformLocation() {
    locationMode.value = 'freeform'
    selectedLocationId.value = null
    form.location_id = null
    forgetLocationAnswer('apply')
}

/**
 * An appointment and its werkbon each name a place, and the planner decides
 * whether they move together. Picking a location for an appointment that is on
 * a werkbon, putting a werkbon on an appointment that has a place of its own,
 * and taking the werkbon off again each ask once; the answer goes along with
 * the save as service_order_location_action and the server carries it out.
 * Nothing is asked when both already stand on the same place, and nothing
 * about changing the werkbon is asked of someone who may not change werkbonnen.
 */
const canChangeServiceOrder = hasPermission('serviceorder.update')

const linkedServiceOrderId = computed(() =>
    !form.create_service_order && !form.no_service_order && form.eventable_id ? form.eventable_id : null
)

const hasOwnLocation = computed(() => Boolean(form.location_id || form.location))

const ownPickedLocation = computed(() =>
    form.location_id ? locationOptions.value.find(l => l.id === form.location_id) ?? null : null
)

const ownLocationAddress = computed(() =>
    ownPickedLocation.value ? formatAddress(ownPickedLocation.value) : (form.location || '')
)

const ownLocationName = computed(() => ownPickedLocation.value?.name || ownLocationAddress.value || 'de gekozen locatie')

/** Where a werkbon says the work is: as the picker last listed it, or as the planner gave it for this appointment's werkbon. */
function serviceOrderPlace(id) {
    if (!id) return null
    const listed = serviceOrderResults.value.find(so => so.id === id)
    if (listed) return listed.place ?? null
    return id === props.initial.eventable_id ? (props.initial.service_order_place ?? null) : null
}

function comparableAddress(address) {
    return String(address ?? '').trim().toLowerCase().replace(/\s+/g, ' ')
}

/** Whether the appointment's own place is the one the werkbon names: the same location, or the same address. */
function standsAt(place) {
    if (!place) return false
    if (form.location_id && place.location_id) return place.location_id === form.location_id
    const own = comparableAddress(ownLocationAddress.value)
    return own !== '' && own === comparableAddress(place.address)
}

const differsFromServiceOrder = computed(() => {
    const place = serviceOrderPlace(linkedServiceOrderId.value)
    return Boolean(place && hasOwnLocation.value && !standsAt(place))
        && form.service_order_location_action !== 'apply'
})

const locationQuestion = ref({ open: false, title: '', message: '', confirm: '', decline: '', answer: null })

function ask(question) {
    locationQuestion.value = { ...question, open: true }
}

function answerLocationQuestion(confirmed) {
    form.service_order_location_action = confirmed ? locationQuestion.value.answer : null
    locationQuestion.value.open = false
}

function forgetLocationAnswer(...answers) {
    if (answers.includes(form.service_order_location_action)) {
        form.service_order_location_action = null
    }
}

function askToApplyLocation(service_order_id) {
    const place = serviceOrderPlace(service_order_id)
    form.service_order_location_action = null
    if (!canChangeServiceOrder || !hasOwnLocation.value || standsAt(place)) return

    ask({
        title: `Werkbon ${service_order_id} ook op ${ownLocationName.value} zetten?`,
        message: place
            ? `Deze afspraak is op ${ownLocationName.value}, de werkbon staat op ${place.name}.`
            : `Deze afspraak is op ${ownLocationName.value}, de werkbon heeft nog geen eigen locatie.`,
        confirm: 'Ook op de werkbon zetten',
        decline: 'Alleen voor deze afspraak',
        answer: 'apply',
    })
}

/**
 * Taken off its werkbon, an appointment without a place of its own goes to the
 * customer's address from then on, which is easy to miss; one that shares its
 * location with the werkbon leaves the werkbon standing there.
 */
function askAboutUnlinkedLocation() {
    const id = props.initial.eventable_id
    const place = props.initial.service_order_place
    form.service_order_location_action = null
    if (!place) return

    if (!hasOwnLocation.value) {
        ask({
            title: `Adres van werkbon ${id} houden?`,
            message: `Deze afspraak ging naar het adres van de werkbon: ${place.name}. Zonder werkbon gaat de afspraak naar het adres van de klant.`,
            confirm: `${place.name} houden`,
            decline: 'Adres van de klant gebruiken',
            answer: 'adopt',
        })
        return
    }

    if (canChangeServiceOrder && ['location', 'execution_location'].includes(place.source) && standsAt(place)) {
        ask({
            title: `Locatie ook van werkbon ${id} halen?`,
            message: `De werkbon staat ook op ${place.name}. Deze afspraak blijft daar; de werkbon kan de locatie houden of zonder locatie verder.`,
            confirm: 'Van de werkbon halen',
            decline: 'Werkbon houdt de locatie',
            answer: 'clear',
        })
    }
}

watch(canPickLocation, (can) => {
    if (!can && locationMode.value === 'picker') {
        switchToFreeformLocation()
    }
})

onMounted(() => loadCustomerLocations(selectedCustomer.value))

const serviceOrderResults = ref([])
const serviceOrderSearching = ref(false)
let latestServiceOrderRequest = 0

/**
 * The combo endpoint only lists orders of the selected customer, so an order
 * being moved along to a new customer would drop out of its own picker until
 * the save lands. Keep it in the list until the user picks something else.
 */
const pinnedServiceOrder = ref(null)

/**
 * Werkbonnen are made while the planner stays open, in another tab or by a
 * colleague, so the picker asks again every time it is used: on focus for the
 * newest orders, per typed term for the rest. The server does all the matching.
 * Only the latest request counts; an answer overtaken by a newer one is dropped.
 */
async function fetchServiceOrders(q = '') {
    const request = ++latestServiceOrderRequest
    if (!selectedCustomer.value) {
        serviceOrderResults.value = []
        serviceOrderSearching.value = false
        return
    }
    serviceOrderSearching.value = true
    const results = await axios.get('/combo/serviceorders', {
        params: {
            customer_id: selectedCustomer.value,
            include_id: form.eventable_id || undefined,
            q: q || undefined,
        },
    }).then(({ data }) => data).catch(() => [])
    if (request !== latestServiceOrderRequest) return
    serviceOrderResults.value = results
    serviceOrderSearching.value = false
}

const internalServiceOrders = computed(() => {
    const results = [...serviceOrderResults.value]
    const pinned = pinnedServiceOrder.value
    if (pinned && !results.some(so => so.id === pinned.id)) {
        results.unshift(pinned)
    }
    return results.map(so => ({
        id: so.id,
        name: so.order_date ? `Order ${so.id} van ${nlDate(so.order_date)}` : `Order ${so.id}`,
    }))
})

const selectedUsers = computed(() =>
    form.executing_user_ids
        .map(id => props.allUsers.find(u => u.id === id))
        .filter(Boolean)
)

const availableUsers = computed(() =>
    props.allUsers.filter(u => !form.executing_user_ids.includes(u.id))
)

const serviceOrderChange = ref({
    open: false,
    service_order_id: null,
    old_customer_name: '',
    new_customer_name: '',
    previous_customer_id: null,
})

let suppress_customer_watcher = false

function applyCustomerChange(id) {
    switchToFreeformLocation()
    loadCustomerLocations(id)
    if (!id) {
        form.create_service_order = false
    }
    form.eventable_id = ''
    form.service_order_customer_action = null
    form.service_order_location_action = null
    pinnedServiceOrder.value = null
    fetchServiceOrders()
}

/**
 * A linked werkbon owns the customer of its event, so switching customer is
 * never a silent edit: the werkbon either moves along or is let go. Nothing is
 * applied until that is answered, which keeps a dismissed dialog a true no-op.
 */
watch(selectedCustomer, (val, oldVal) => {
    if (suppress_customer_watcher) return
    if (val === oldVal) return

    if (props.editingExisting && form.eventable_id && !form.no_service_order) {
        serviceOrderChange.value = {
            open: true,
            service_order_id: form.eventable_id,
            old_customer_name: customerName(oldVal),
            new_customer_name: customerName(val),
            previous_customer_id: oldVal,
        }
        return
    }

    applyCustomerChange(val)
})

function confirmServiceOrderMove() {
    pinnedServiceOrder.value = serviceOrderResults.value.find(
        so => so.id === form.eventable_id
    ) || pinnedServiceOrder.value || { id: form.eventable_id }
    serviceOrderChange.value.open = false
    switchToFreeformLocation()
    loadCustomerLocations(selectedCustomer.value)
    form.service_order_customer_action = 'move'
    fetchServiceOrders()
}

function confirmServiceOrderDetach() {
    serviceOrderChange.value.open = false
    applyCustomerChange(selectedCustomer.value)
    form.no_service_order = true
    linkingServiceOrder.value = false
}

function cancelServiceOrderChange() {
    const previous = serviceOrderChange.value.previous_customer_id
    serviceOrderChange.value.open = false
    if (previous && !customerOptions.value.some(c => c.id === previous)) {
        customerOptions.value = [
            { id: previous, name: customerName(previous) },
            ...customerOptions.value,
        ]
    }
    suppress_customer_watcher = true
    selectedCustomer.value = previous
    nextTick(() => { suppress_customer_watcher = false })
}

/**
 * Moving away from the pinned werkbon leaves the move without a subject: another
 * werkbon already belongs to the new customer, and clearing the field unlinks
 * instead. Either way the customer still travels with the appointment.
 */
watch(() => form.eventable_id, (val) => {
    if (form.service_order_customer_action !== 'move') return
    if (val !== pinnedServiceOrder.value?.id) {
        form.service_order_customer_action = null
        pinnedServiceOrder.value = null
    }
})

watch(() => form.no_service_order, (val) => {
    if (val) {
        form.create_service_order = false
        form.eventable_id = ''
        forgetLocationAnswer('apply')
    }
})

/** A werkbon made with the appointment takes its location without being asked. */
watch(() => form.create_service_order, (val) => {
    if (val) {
        form.no_service_order = false
        forgetLocationAnswer('apply')
    }
})

/**
 * Another werkbon chosen is asked about anew; the one this appointment is on,
 * picked again, is not. Cleared, the werkbon this appointment was on is asked
 * about, unless it went because the customer changed: its place belongs to the
 * customer the appointment left.
 */
watch(() => form.eventable_id, (val, old) => {
    if (val === old) return
    if (val) {
        if (props.editingExisting && val === props.initial.eventable_id) {
            form.service_order_location_action = null
            return
        }
        askToApplyLocation(val)
        return
    }
    if (props.editingExisting && props.initial.eventable_id && !form.no_service_order) {
        askAboutUnlinkedLocation()
        return
    }
    forgetLocationAnswer('apply')
})

onMounted(() => {
    if (selectedCustomer.value) {
        fetchServiceOrders()
    }
})

const hours = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'))
const minutes = ['00', '15', '30', '45']

const startHour = computed({
    get: () => form.start_time?.split(':')[0] ?? '08',
    set: (h) => { form.start_time = `${h}:${form.start_time?.split(':')[1] ?? '00'}` },
})
const startMinute = computed({
    get: () => form.start_time?.split(':')[1] ?? '00',
    set: (m) => { form.start_time = `${form.start_time?.split(':')[0] ?? '08'}:${m}` },
})
const endHour = computed({
    get: () => form.end_time?.split(':')[0] ?? '09',
    set: (h) => { form.end_time = `${h}:${form.end_time?.split(':')[1] ?? '00'}` },
})
const endMinute = computed({
    get: () => form.end_time?.split(':')[1] ?? '00',
    set: (m) => { form.end_time = `${form.end_time?.split(':')[0] ?? '09'}:${m}` },
})

function toLocalDateTime(date, time) {
    const [year, month, day] = (date || '').split('-').map(Number)
    const [hour, minute] = (time || '00:00').split(':').map(Number)
    return new Date(year, month - 1, day, hour, minute)
}

/**
 * The start drives the end: moving the start shifts the end by the same amount so
 * the duration stays intact. Editing the end never touches the start.
 */
let lastValidStart = toLocalDateTime(form.start_date, form.start_time)

watch(() => [form.start_date, form.start_time], ([date, time]) => {
    if (!date || !time) return

    const start = toLocalDateTime(date, time)
    const shift = start - lastValidStart
    lastValidStart = start

    if (!shift || !form.end_date || !form.end_time) return

    const end = new Date(toLocalDateTime(form.end_date, form.end_time).getTime() + shift)
    form.end_date = formatLocalDateAsISO(end)
    form.end_time = nlTime(end)
})

const TIME_SELECT_BASE = 'rounded-md border-0 py-1.5 pl-2 pr-6 text-sm text-gray-900 dark:text-white bg-white dark:bg-slate-900 ring-1 ring-inset focus:ring-2 focus:ring-inset focus:ring-indigo-600 cursor-pointer'
function timeSelectClass(hasError) {
    return hasError
        ? `${TIME_SELECT_BASE} ring-red-300`
        : `${TIME_SELECT_BASE} ring-gray-300 dark:ring-slate-500`
}

function onUserSelected(userId) {
    if (userId != null && !form.executing_user_ids.includes(userId)) {
        form.executing_user_ids.push(userId)
        if (userBreaktimes.value[String(userId)] === undefined) {
            userBreaktimes.value[String(userId)] = 0
        }
        if (userRoleSelections.value[String(userId)] === undefined) {
            userRoleSelections.value[String(userId)] = []
        }
        if (userDivergingTimes.value[String(userId)] === undefined) {
            userDivergingTimes.value[String(userId)] = {
                has_diverging_times: false,
                startHour: '08',
                startMinute: '00',
                endHour: '09',
                endMinute: '00',
            }
        }
    }
    nextTick(() => {
        userToAdd.value = null
        showUserSelector.value = false
    })
}

function removeUser(id) {
    form.executing_user_ids = form.executing_user_ids.filter(i => i !== id)
}

function startLinkingServiceOrder() {
    linkingServiceOrder.value = true
    form.no_service_order = false
}

function closeModal() {
    visible.value = false
    setTimeout(() => emit('close'), 200)
}

async function loadStandardEmails() {
    if (!form.id) return
    const { data } = await axios.get(`/api/events/${form.id}/standard-emails`)
    standardEmails.value = data
}

async function loadEmailHistory() {
    if (!form.id) return
    const { data } = await axios.get(`/api/events/${form.id}/email-history`)
    emailHistory.value = data
}

function sendSelectedStandardEmailWithEdit() {
    if (!selectedStandardEmailId.value) return
    openPreview(form.id, selectedStandardEmailId.value)
    selectedStandardEmailId.value = null
}

async function sendSelectedStandardEmailDirect() {
    if (!selectedStandardEmailId.value || sendingDirect.value) return
    const id = selectedStandardEmailId.value
    selectedStandardEmailId.value = null
    sendingDirect.value = true
    const sent = await sendDirect(form.id, id)
    sendingDirect.value = false
    if (sent) loadEmailHistory()
}

function resendHistoryItem(item) {
    if (!item.standard_email_id) return
    openPreview(form.id, item.standard_email_id)
}

function onEmailSent() {
    loadEmailHistory()
}

function standardEmailList(response, key) {
    const list = response.data?.[key]
    return Array.isArray(list) ? list : []
}

const canCreateServiceOrder = computed(() => hasPermission('serviceorder.create'))

const canSendStandardEmail = computed(() =>
    props.editingExisting && !!form.id && props.initial.can_send_standard_email === true
)

/**
 * Deletion is the server's answer for the appointment as it is stored: an
 * unsaved edit to the executing users says nothing about who may throw the
 * appointment away.
 */
const canDelete = computed(() =>
    props.allowDelete && props.editingExisting && !!form.id && props.initial.can_delete === true
)

async function deleteEvent() {
    if (deleting.value || saving.value) return

    deleting.value = true
    try {
        await axios.get('/sanctum/csrf-cookie')
        const r = await axios.delete(`/api/events/${form.id}`)
        showSuccess('Afspraak verwijderd')
        // Like 'saved', this unmounts the modal, so any trigger emails the delete
        // left pending are the parent's to handle.
        emit('deleted', {
            eventId: form.id,
            pendingStandardEmails: standardEmailList(r, 'pending_standard_emails'),
        })
    } catch (e) {
        deleteArmed.value = false
        showError(e.response?.data?.message || 'Kon afspraak niet verwijderen')
    } finally {
        deleting.value = false
    }
}

/**
 * What the new times land on and the free time beside them, as the server named
 * them when it refused. Shown above the buttons until the times or the crew
 * change again; saving while they are shown means going ahead anyway.
 */
const collisionWarning = useInlineCollisions(
    () => [form.start_date, form.start_time, form.end_date, form.end_time, form.executing_user_ids, userDivergingTimes.value],
)

/**
 * Saves at the free time the warning offers. The end follows a new start on
 * its own (see the watch on the start above), so it is set once that has run.
 */
async function takeAlternative(alternative) {
    const { start, end } = alternativeMoments(alternative)
    form.start_date = formatLocalDateAsISO(start)
    form.start_time = nlTime(start)
    await nextTick()
    form.end_date = formatLocalDateAsISO(end)
    form.end_time = nlTime(end)
    save()
}

async function save() {
    if (saving.value || deleting.value) return

    if (form.executing_user_ids.length === 0) {
        form.setError('executing_user_ids', 'Voeg minimaal één uitvoerende gebruiker toe.')
        return
    }
    if ((!props.editingExisting || linkingServiceOrder.value) && !form.create_service_order && !form.no_service_order && !form.eventable_id) {
        form.setError('eventable_id', 'Koppel een werkbon aan de afspraak of maak een nieuwe aan.')
        return
    }

    saving.value = true
    try {
        await axios.get('/sanctum/csrf-cookie')
        const payload = {
            ...form,
            start: localToUtcDatetime(form.start_date, form.start_time).slice(0, 16),
            end: localToUtcDatetime(form.end_date, form.end_time).slice(0, 16),
            executing_user_ids: form.executing_user_ids,
            executing_user_breaktimes: userBreaktimes.value,
            executing_user_roles: userRoleSelections.value,
            executing_user_diverging_times: Object.fromEntries(
                form.executing_user_ids.map(id => {
                    const dt = userDivergingTimes.value[String(id)] ?? {}
                    const has = dt.has_diverging_times ?? false
                    return [String(id), {
                        has_diverging_times: has,
                        diverging_start: has ? `${dt.startHour}:${dt.startMinute}` : null,
                        diverging_end:   has ? `${dt.endHour}:${dt.endMinute}`     : null,
                    }]
                })
            ),
            customer_id: selectedCustomer.value,
            eventable_id: form.create_service_order ? null : (form.eventable_id || null),
            ...collisionWarning.allow(),
        }
        let pendingStandardEmails = []
        let queuedStandardEmails = []
        let savedEventId = null
        let successMessage = ''
        if (props.editingExisting && form.id) {
            const r = await axios.put(`/api/events/${form.id}`, payload)
            if (r.status !== 200) throw new Error('bad')
            successMessage = 'Afspraak succesvol bijgewerkt'
            pendingStandardEmails = standardEmailList(r, 'pending_standard_emails')
            queuedStandardEmails = standardEmailList(r, 'queued_standard_emails')
            savedEventId = r.data.id
        } else {
            if (!hasPermission('event.create')) return
            const r = await axios.post('/api/events', payload)
            if (r.status !== 201) throw new Error('bad')
            successMessage = 'Afspraak succesvol opgeslagen'
            pendingStandardEmails = standardEmailList(r, 'pending_standard_emails')
            queuedStandardEmails = standardEmailList(r, 'queued_standard_emails')
            savedEventId = r.data.id
        }
        if (queuedStandardEmails.length > 0) {
            successMessage += ' — standaard e-mail wordt verzonden: ' + queuedStandardEmails.join(', ')
        }
        showSuccess(successMessage)
        // The parent closes this modal as soon as 'saved' fires, so any pending
        // trigger emails must be handled by the parent — this modal (and any
        // child EmailPreviewModal it hosts) is unmounted immediately after.
        emit('saved', { eventId: savedEventId, pendingStandardEmails })
    } catch (e) {
        if (collisionWarning.caught(e)) return
        if (e.response?.status === 422) {
            const errs = e.response.data?.errors || {}
            form.clearErrors()
            Object.keys(errs).forEach(k => form.setError(k, Array.isArray(errs[k]) ? errs[k][0] : String(errs[k])))
        }
        showError(e.response?.data?.message || 'Kon afspraak niet opslaan')
    } finally {
        saving.value = false
    }
}

onMounted(() => {
    lockScroll()
    requestAnimationFrame(() => { visible.value = true })
    if (!form.eventable_id && internalServiceOrders.value.length > 0) {
        form.eventable_id = internalServiceOrders.value[0].id
    }
    if (canSendStandardEmail.value) {
        loadStandardEmails()
        loadEmailHistory()
    }
})

onUnmounted(() => unlockScroll())
</script>
