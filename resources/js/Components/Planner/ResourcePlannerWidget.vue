<template>
    <div ref="rootEl" class="flex flex-col h-full  dark:bg-slate-900 text-gray-900 dark:text-slate-100"
        @pointermove="onWindowPointerMove" @pointerup="onWindowPointerUp">
        <!-- Top toolbar -->
        <div
            class="relative z-30 flex items-start px-4 py-2 border-b border-gray-200 dark:border-slate-800 gap-3 flex-wrap  dark:bg-slate-900">
            <div class="flex flex-col items-center gap-0.5">
                <div data-tour="planner.navigation"
                    class="flex rounded-md border border-gray-300 dark:border-slate-700 overflow-hidden text-sm divide-x divide-gray-300 dark:divide-slate-700">
                    <button data-tour="planner.today" class="px-3 py-1.5 hover:bg-gray-50 dark:hover:bg-slate-800" @click="goToDate(new Date())">
                        Vandaag
                    </button>
                    <button data-tour="planner.prev-next" class="flex items-center px-2 hover:bg-gray-50 dark:hover:bg-slate-800"
                        :aria-label="plannerView === 'day' ? 'Vorige dag' : 'Vorige week'" @click="shiftPeriod(-1)">
                        <ChevronLeftIcon class="size-4" />
                    </button>
                    <button :disabled="!canGoForward" data-tour="planner.prev-next"
                        class="flex items-center px-2 enabled:hover:bg-gray-50 dark:enabled:hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50"
                        :aria-label="plannerView === 'day' ? 'Volgende dag' : 'Volgende week'" @click="shiftPeriod(1)">
                        <ChevronRightIcon class="size-4" />
                    </button>
                    <PlannerDateJump :selected-start="weekStart" :selected-days="viewDayCount"
                        :max-date="lastReachableDay?.toDate()" @select="goToDate" />
                </div>
                <div class="text-[11px] leading-tight text-gray-500 dark:text-slate-400">{{ periodTitle }}</div>
            </div>

            <!-- View mode toggle -->
            <div data-tour="planner.views" class="flex rounded-md border border-gray-300 dark:border-slate-700 overflow-hidden text-sm">
                <button data-tour="planner.views.week" class="px-3 py-1.5 transition-colors"
                    :class="plannerView === 'week' ? 'bg-lavoro-blue text-white' : 'hover:bg-gray-50 dark:hover:bg-slate-800'"
                    @click="setPlannerView('week')">Week</button>
                <button data-tour="planner.views.day" class="px-3 py-1.5 border-l border-gray-300 dark:border-slate-700 transition-colors"
                    :class="plannerView === 'day' ? 'bg-lavoro-blue text-white' : 'hover:bg-gray-50 dark:hover:bg-slate-800'"
                    @click="setPlannerView('day')">Dag</button>
            </div>

            <!-- Open-spot highlighting -->
            <div data-tour="planner.gaps" class="flex items-center gap-2 text-sm min-h-[34px]">
                <span :class="highlightGaps ? 'font-medium' : 'text-gray-500 dark:text-slate-400'">Open plekken</span>
                <SwitchComponent v-model="highlightGaps" data-tour="planner.gaps.switch" />
                <label v-if="highlightGaps" data-tour="planner.gaps.minutes"
                    class="flex items-center gap-1 text-xs text-gray-500 dark:text-slate-400"
                    v-tooltip="'Minimale grootte van een open plek; leeg = standaard planminuten'">
                    <input type="number" v-model.number="gapMinutesInput" :placeholder="plannerMinutes" min="15"
                        step="15"
                        class="w-16 rounded-md border border-gray-300 dark:border-slate-700 dark:bg-slate-800 px-2 py-1 text-center text-sm" />
                    min
                </label>
            </div>

            <div data-tour="planner.search" class="flex-1 min-w-48">
                <ComboBox v-model="eventSearchSelection" :options="eventSearchOptions" :searching="eventSearching"
                    has-external-searching disable-internal-filter placeholder="Zoek een afspraak..."
                    @change="searchEvents">
                    <template #option="{ option, active }">
                        <div class="flex items-start gap-2 py-0.5">
                            <span class="mt-1 size-2.5 rounded-full shrink-0" :style="{ background: option.color }" />
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 text-sm font-medium">
                                    <ExclamationTriangleIcon v-if="option.is_preliminary"
                                        class="size-3.5 shrink-0 text-amber-500" v-tooltip="'Voorlopig'" />
                                    <span class="truncate">{{ option.customer_name || option.event_name || 'Onbekende klant' }}</span>
                                    <span class="text-[10px] font-semibold px-1 py-px rounded shrink-0"
                                        :class="active ? 'bg-white/20' : ''"
                                        :style="!active ? { background: option.color + '26', color: option.color } : {}">
                                        {{ option.event_type_name }}
                                    </span>
                                </div>
                                <div class="text-xs truncate" :class="active ? 'text-white/80' : 'text-gray-500 dark:text-slate-400'">
                                    {{ nlDate(option.start) }} · {{ nlTime(option.start) }}
                                </div>
                                <div class="text-xs truncate" :class="active ? 'text-white/80' : 'text-gray-500 dark:text-slate-400'">
                                    {{ option.location || 'Geen locatie' }}
                                </div>
                                <div v-if="option.description" class="text-xs truncate"
                                    :class="active ? 'text-white/80' : 'text-gray-500 dark:text-slate-400'">
                                    {{ option.description }}
                                </div>
                                <div class="text-xs truncate" :class="active ? 'text-white/80' : 'text-gray-500 dark:text-slate-400'">
                                    <template v-if="option.project_name">{{ option.project_name }} · </template>{{ option.executing_users.map(u => u.name).join(', ') || 'Geen monteur' }}
                                </div>
                            </div>
                        </div>
                    </template>
                </ComboBox>
            </div>

            <div class="ml-auto flex items-center gap-2">
                <button v-if="allPingsArray.length > 0" data-tour="planner.map"
                    class="flex items-center gap-1.5 rounded-md border border-gray-300 dark:border-slate-700 px-3 py-1.5 text-sm hover:bg-gray-50 dark:hover:bg-slate-800"
                    @click="mapModalOpen = true">
                    <MapIcon class="size-4 shrink-0" />
                    Monteurkaart
                </button>

                <TourButton tour="planner" data-tour="planner.tour" assistant-spot="planner.assistant" />

                <button ref="settingsButtonRef" data-tour="planner.settings" @click="settingsOpen = !settingsOpen"
                    class="flex items-center rounded-md border border-gray-300 dark:border-slate-700 p-1.5 hover:bg-gray-50 dark:hover:bg-slate-800"
                    :class="settingsOpen ? 'bg-gray-100 dark:bg-slate-800' : ''" aria-label="Planner-instellingen"
                    title="Instellingen">
                    <EllipsisVerticalIcon class="size-5" />
                </button>
            </div>

            <Teleport to="body">
                <transition enter-active-class="transition ease-out duration-100"
                    enter-from-class="transform opacity-0 scale-95" enter-to-class="transform opacity-100 scale-100"
                    leave-active-class="transition ease-in duration-75" leave-from-class="transform opacity-100 scale-100"
                    leave-to-class="transform opacity-0 scale-95">
                    <div v-if="settingsOpen" ref="settingsPanelRef" data-tour="planner.settings.panel" :style="settingsPanelStyle" tabindex="-1"
                        class="w-80 rounded-md bg-white dark:bg-slate-800 shadow-lg ring-1 ring-black/5 dark:ring-white/10 p-3 flex flex-col gap-3 text-sm text-gray-900 dark:text-slate-100 focus:outline-none">
                        <ExcelExportButton v-if="hasPermission('event.export')" data-tour="planner.settings.export"
                            @click="settingsOpen = false; exportDrawerOpen = true" />

                        <div v-if="hasPermission('planner.manage_settings')" data-tour="planner.settings.duration" class="flex flex-col gap-1">
                            <label class="text-xs text-gray-500 dark:text-slate-400">Standaard minuten</label>
                            <input type="number" v-model.number="plannerMinutes" min="15" max="1200" step="15"
                                class="w-full rounded-md border border-gray-300 dark:border-slate-700 dark:bg-slate-800 px-2 py-1.5 text-center"
                                @blur="savePlannerMinutes" />
                        </div>

                        <div data-tour="planner.settings.slot" class="flex flex-col gap-1">
                            <label class="text-xs text-gray-500 dark:text-slate-400">Slotgrootte</label>
                            <select v-model.number="slotMinutes"
                                class="w-full rounded-md border border-gray-300 dark:border-slate-700 dark:bg-slate-800 px-2 py-1.5">
                                <option v-for="opt in slotOptions" :key="opt.value" :value="opt.value">{{ opt.title }}
                                </option>
                            </select>
                        </div>

                        <div v-if="hasPermission('planner.manage_settings')" data-tour="planner.settings.color"
                            class="flex flex-col gap-1.5">
                            <label class="text-xs text-gray-500 dark:text-slate-400">Leidende kleur afspraak</label>
                            <div class="flex items-center justify-between gap-2">
                                <span
                                    :class="leadingColorRole ? 'text-gray-400 dark:text-slate-500' : 'font-medium'">Afspraaktype</span>
                                <SwitchComponent v-model="leadingColorRole" />
                                <span
                                    :class="leadingColorRole ? 'font-medium' : 'text-gray-400 dark:text-slate-500'">Monteurrol</span>
                            </div>
                        </div>

                        <div data-tour="planner.settings.day" class="flex flex-col gap-1">
                            <label class="text-xs text-gray-500 dark:text-slate-400">Dagweergave</label>
                            <div class="flex items-center gap-2">
                                <select v-model.number="dayStartHour"
                                    class="flex-1 rounded-md border border-gray-300 dark:border-slate-700 dark:bg-slate-800 px-2 py-1.5">
                                    <option v-for="h in 12" :key="h - 1" :value="h - 1">{{ String(h - 1).padStart(2, '0')
                                        }}:00</option>
                                </select>
                                <span class="text-xs text-gray-500 dark:text-slate-400">tot</span>
                                <select v-model.number="dayEndHour"
                                    class="flex-1 rounded-md border border-gray-300 dark:border-slate-700 dark:bg-slate-800 px-2 py-1.5">
                                    <option v-for="h in 24" :key="h" :value="h">{{ String(h).padStart(2, '0') }}:00
                                    </option>
                                </select>
                            </div>
                        </div>
                    </div>
                </transition>
            </Teleport>
        </div>

        <!--
            Single native scroll container with CSS sticky panes (no JS scroll sync).
            Layout = two stacked rows inside one `overflow-auto` scroller:
              • header row  → sticky top  (frozen while scrolling down)
              • body row    → sidebar (sticky left) + time grid
            The top-left corner and the sidebar are `sticky left-0`; the header is `sticky top-0`.
            `w-max min-w-full` lets each row grow to its content width (so the grid scrolls
            horizontally) while still filling the viewport when it is wider than the content.
            `[overscroll-behavior:contain]` stops wheel deltas from chaining out (kills the
            old "scroll buffer" feel) and lets native drag-to-edge auto-scroll do its job.
        -->
        <PlannerLoadingOverlay :loading="eventsLoading">
            <div class="h-full overflow-auto [overscroll-behavior:contain]" ref="gridScrollRef" data-tour="planner.grid"
                @dragleave="onGridDragLeave">
                <!-- Sticky header row: sidebar label + day/time bars -->
                <div class="sticky top-0 z-30 flex w-max min-w-full">
                    <div class="sticky left-0 z-10 w-64 shrink-0 bg-white dark:bg-slate-900 border-r border-b border-gray-200 dark:border-slate-800 px-3 flex flex-col justify-between gap-1 pb-2 pt-2 text-xs text-gray-500 dark:text-slate-400"
                        :style="{ height: headerHeight + 'px' }">
                        <!-- Group filter -->
                        <div v-if="groups.length" data-tour="planner.groups.filter" class="flex items-center gap-1 flex-wrap min-h-0">
                            <span class="text-[10px] text-gray-400 shrink-0">Groepen:</span>
                            <button v-for="group in groups" :key="group.id" data-tour="planner.groups.filter.group"
                                class="h-4 px-1.5 rounded text-[10px] font-medium border transition-colors truncate max-w-[80px]"
                                :class="selectedGroupIds.includes(group.id)
                                    ? 'text-white border-transparent'
                                    : 'text-gray-500 dark:text-slate-400 border-gray-200 dark:border-slate-700 hover:border-gray-400'"
                                :style="selectedGroupIds.includes(group.id) ? { background: group.color, borderColor: group.color } : {}"
                                :title="group.name" @click="toggleGroupFilter(group.id)">
                                {{ group.name }}
                            </button>
                            <button v-if="selectedGroupIds.length"
                                class="text-[10px] text-gray-400 hover:text-gray-600 dark:hover:text-slate-400 shrink-0" title="Alle groepen tonen"
                                @click="selectedGroupIds = []">✕</button>
                        </div>
                        <!-- Monteurs count + collapse -->
                        <div class="flex items-center justify-between">
                            <span>Monteurs ({{ visibleUsers.length }})</span>
                            <button v-if="visibleUsers.length" data-tour="planner.collapse-all" @click="toggleAllRows"
                                class="flex items-center gap-0.5 rounded px-1.5 py-1 hover:bg-gray-100 dark:hover:bg-slate-800 font-medium">
                                <ChevronDownIcon v-if="allRowsCollapsed" class="size-3.5" />
                                <ChevronRightIcon v-else class="size-3.5" />
                                {{ allRowsCollapsed ? 'Alles uitklappen' : 'Alles inklappen' }}
                            </button>
                        </div>
                    </div>
                    <div class="flex-1 bg-white dark:bg-slate-900" :style="{ minWidth: gridMinWidth + 'px' }">
                        <div class="grid border-b border-gray-200 dark:border-slate-800"
                            :style="{ gridTemplateColumns: dayGridTemplate, minWidth: gridMinWidth + 'px', height: dayHeaderHeight + 'px' }">
                            <div v-for="day in weekDays" :key="'dh-' + day.iso"
                                class="px-3 flex flex-col items-center justify-center border-l border-gray-200 dark:border-slate-800 first:border-l-0"
                                :class="day.holiday ? HOLIDAY_BAND : ''"
                                :title="day.holiday ? `${day.holiday} · week ${weekNumber(day.date)}` : null">
                                <div class="flex items-center text-sm font-semibold">
                                    <span class="uppercase">{{ dayLabel(day.date) }}</span>
                                    <span v-if="isToday(day.date)"
                                        class="inline-block ml-2 rounded-full bg-blue-600 text-white text-xs px-2 py-0.5">
                                        {{ String(day.date.getDate()).padStart(2, '0') }}
                                    </span>
                                </div>
                                <span v-if="day.holiday" class="max-w-full truncate text-[10px] font-semibold"
                                    :class="HOLIDAY_LABEL">
                                    {{ day.holiday }}
                                </span>
                                <span v-else class="text-[10px] font-normal text-gray-400 dark:text-slate-500">
                                    Week {{ weekNumber(day.date) }}
                                </span>
                            </div>
                        </div>
                        <div class="grid border-b border-gray-200 dark:border-slate-800  dark:bg-slate-900 text-[11px] text-gray-500 dark:text-slate-400"
                            :style="{ gridTemplateColumns: dayGridTemplate, minWidth: gridMinWidth + 'px', height: hourHeaderHeight + 'px' }">
                            <div v-for="day in weekDays" :key="'hh-' + day.iso"
                                class="grid border-l border-gray-200 dark:border-slate-800 first:border-l-0 relative"
                                :style="{ gridTemplateColumns: `repeat(${hourCount}, minmax(0, 1fr))` }">
                                <div v-for="h in hourCount" :key="'hl-' + day.iso + '-' + h"
                                    class="border-l border-gray-100 dark:border-slate-800/70 first:border-l-0 flex items-end pb-1 pl-1">
                                    {{ String(dayStartHour + h - 1).padStart(2, '0') }}:00
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Body row: frozen resource sidebar + scrolling time grid -->
                <div class="flex w-max min-w-full">
                    <!-- Resource sidebar (frozen left via sticky) -->
                    <div data-tour="planner.technicians" class="sticky left-0 z-20 w-64 shrink-0 border-r border-gray-200 dark:border-slate-800 bg-white dark:bg-slate-900">
                        <!-- Group bar overlay: one thin bar per user per group, stacked left to right -->
                        <div class="absolute top-0 left-0 pointer-events-none"
                            style="width: 0; overflow: visible; z-index: 1;">
                            <div v-for="(bar, i) in groupBars" :key="i" class="absolute rounded-sm"
                                :style="{ top: bar.top + 'px', height: bar.height + 'px', left: bar.x + 'px', width: BAR_W + 'px', background: bar.color }" />
                        </div>
                        <div v-if="showProjects && allDayLaneHeight" :style="{ height: allDayLaneHeight + 'px' }"
                            class="relative border-b border-gray-200 dark:border-slate-800 text-xs font-medium text-gray-500 dark:text-slate-400 bg-gray-50/40 dark:bg-slate-800/40 transition-[height] duration-200 ease-in-out">
                            <button data-tour="planner.row-toggle"
                                class="absolute top-1.5 left-1.5 rounded p-0.5 hover:bg-gray-200 dark:hover:bg-slate-700"
                                @click="toggleAllDay"
                                :aria-label="allDayState === 'closed' ? 'Projecten uitklappen' : allDayState === 'partial' ? 'Alle projecten tonen' : 'Projecten inklappen'">
                                <ChevronRightIcon v-if="allDayState === 'closed'" class="size-4" />
                                <ChevronDownIcon v-else-if="allDayState === 'partial'" class="size-4" />
                                <ChevronDoubleDownIcon v-else class="size-4" />
                            </button>
                            <span class="block pl-9 pt-2">Projecten ({{ allDay.tracks.length }})</span>
                        </div>
                        <div v-for="(user, idx) in visibleUsers" :key="user.id"
                            :style="{ height: rowHeightFor(user.id) + 'px', paddingLeft: rowToggleLeft + 30 + 'px' }"
                            class="relative flex flex-col pr-2 border-b border-gray-100 dark:border-slate-800 transition-[height] duration-200 ease-in-out overflow-hidden"
                            :class="[
                                idx % 2 === 1 ? 'bg-gray-50/40 dark:bg-slate-800/40' : '',
                                shownPings[user.id] && !collapsedUsers.has(user.id) ? 'pt-2 pb-2 gap-1' : 'justify-center'
                            ]">
                            <button data-tour="planner.row-toggle"
                                class="absolute z-[2] top-1.5 rounded p-0.5 hover:bg-gray-200 dark:hover:bg-slate-700 text-gray-400"
                                :style="{ left: rowToggleLeft + 'px' }"
                                @click="toggleUserRow(user.id)"
                                :aria-label="collapsedUsers.has(user.id) ? 'Rij uitklappen' : 'Rij inklappen'">
                                <ChevronDownIcon v-if="!collapsedUsers.has(user.id)" class="size-4" />
                                <ChevronRightIcon v-else class="size-4" />
                            </button>
                            <div class="flex items-center gap-2 shrink-0">
                                <div class="rounded-full bg-gray-200 dark:bg-slate-700 flex items-center justify-center overflow-hidden text-xs font-semibold ring-1 ring-gray-300 dark:ring-slate-700 shrink-0 transition-all duration-200 ease-in-out"
                                    :class="collapsedUsers.has(user.id) ? 'h-7 w-7' : 'h-10 w-10'">
                                    <img v-if="user.avatar" :src="user.avatar" class="object-cover w-full h-full"
                                        :alt="user.name" />
                                    <span v-else>{{ initials(user.name) }}</span>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm font-semibold truncate">{{ user.name }}</div>
                                    <div v-if="!collapsedUsers.has(user.id)"
                                        class="text-xs text-gray-500 dark:text-slate-400">
                                        {{ userHoursLabel(user.id) }}</div>
                                </div>
                            </div>
                            <div v-if="!collapsedUsers.has(user.id) && shownPings[user.id]" data-tour="planner.minimap"
                                class="flex flex-col flex-1 min-h-0">
                                <div class="flex items-center justify-between mb-0.5 shrink-0">
                                    <span class="text-[10px] text-gray-400 dark:text-slate-500 font-medium">Locatie</span>
                                    <button @click.stop="toggleMapExpand(user.id)" data-tour="planner.minimap.expand"
                                        class="rounded p-0.5 hover:bg-gray-200 dark:hover:bg-slate-700 text-gray-400"
                                        :title="mapExpandedUsers.has(user.id) ? 'Kaart verkleinen' : 'Kaart vergroten'">
                                        <ArrowsPointingInIcon v-if="mapExpandedUsers.has(user.id)" class="size-3" />
                                        <ArrowsPointingOutIcon v-else class="size-3" />
                                    </button>
                                </div>
                                <div class="flex-1 min-h-0">
                                    <TechnicianMiniMap :key="mapExpandedUsers.has(user.id) ? 'exp' : 'mini'"
                                        :ping="shownPings[user.id]" />
                                </div>
                            </div>
                        </div>
                        <div v-if="visibleUsers.length === 0" class="p-4 text-xs text-gray-500 dark:text-slate-400">
                            Geen inplanbare monteurs.
                            Schakel "Inplanbaar" in op een gebruiker via Gebruikers.
                        </div>
                    </div>

                    <!-- Time grid (scrolls with the header; bodyRef is the positioning context for overlays) -->
                    <div class="flex-1 relative" :style="{ minWidth: gridMinWidth + 'px' }" ref="bodyRef">
                            <!-- All-day project band -->
                            <div v-if="showProjects && allDayLaneHeight"
                                class="relative border-b border-gray-200 dark:border-slate-800 bg-gray-50/30 dark:bg-slate-800/40 transition-[height] duration-200 ease-in-out"
                                :style="{ height: allDayLaneHeight + 'px', minWidth: gridMinWidth + 'px' }">
                                <!-- Full project stack; scrolls with the grid (labels/hanging-SOs stay sticky to the left edge). -->
                                <div class="relative"
                                    :style="{ height: allDayContentHeight + 'px', minWidth: gridMinWidth + 'px' }">
                                    <!-- Day gridlines -->
                                    <div class="absolute inset-0 grid pointer-events-none"
                                        :style="{ gridTemplateColumns: dayGridTemplate }">
                                        <div v-for="day in weekDays" :key="'adg-' + day.iso"
                                            class="border-l border-gray-100 dark:border-slate-800/60 first:border-l-0"
                                            :class="day.holiday ? HOLIDAY_TINT : ''" />
                                    </div>

                                    <template v-for="track in visibleTracks" :key="'track-' + track.id">
                                        <!-- Project bar (background spans full range; label sticks to the viewport) -->
                                        <div data-tour="planner.project" :data-tour-track="track.id" class="absolute rounded-md border bg-indigo-50 dark:bg-indigo-950/50 border-indigo-300 dark:border-indigo-800"
                                            :style="{ left: track.leftPct + '%', width: track.widthPct + '%', top: track.top + 'px', height: PROJECT_BAR_H + 'px' }"
                                            @contextmenu.prevent="onProjectContextMenu($event, track.project)">
                                            <!-- Label sticks to the left visible grid edge (just past the frozen sidebar) while scrolling horizontally. -->
                                            <VDropdown :triggers="['hover', 'focus']" :popper-triggers="['hover']"
                                                :delay="{ show: 300, hide: 150 }" placement="bottom-start"
                                                :shown="tourProjectDetailsId === track.id"
                                                class="sticky left-64 inline-block max-w-full">
                                                <div class="px-2 py-1 cursor-default">
                                                    <div
                                                        class="text-xs font-semibold leading-tight truncate text-indigo-900 dark:text-indigo-200">
                                                        {{ track.continuesLeft ? '◂ ' : '' }}{{ track.title }}{{
                                                            track.continuesRight ?
                                                                ' ▸' : '' }}
                                                    </div>
                                                    <div v-if="track.customerName"
                                                        class="text-[10px] leading-tight truncate text-indigo-600/80 dark:text-indigo-300/80">
                                                        {{ track.customerName }}
                                                    </div>
                                                </div>
                                                <template #popper>
                                                    <PlannerProjectDetails :project="track.project" />
                                                </template>
                                            </VDropdown>
                                        </div>

                                        <!-- Unplanned service orders hanging below the project (side by side, wrapping) -->
                                        <div v-if="track.serviceOrders.length" :data-tour-track="track.id" class="absolute"
                                            :style="{ left: track.leftPct + '%', width: track.widthPct + '%', top: track.hangingTop + 'px' }">
                                            <!-- The whole group sticks under its project's visible portion while scrolling horizontally. -->
                                            <div class="sticky left-64 inline-flex flex-wrap content-start gap-1"
                                                :style="{ maxWidth: '100%' }">
                                                <VDropdown v-for="so in track.serviceOrders" :key="'pso-' + so.id"
                                                    :triggers="['hover']" :popper-triggers="['hover']"
                                                    :delay="{ show: 300, hide: 100 }" :disabled="draggingProjectOrder"
                                                    placement="bottom-start">
                                                    <div draggable="true" @dragstart="onProjectServiceOrderDragStart($event, so)"
                                                        @dragend="draggingProjectOrder = false"
                                                        @contextmenu="onProjectServiceOrderContextMenu($event, so)"
                                                        :data-so-card-id="so.id"
                                                        data-tour="planner.project.order"
                                                        :style="{ height: SO_CARD_H + 'px', width: SO_CARD_W + 'px' }"
                                                        class="group cursor-grab active:cursor-grabbing select-none flex items-center gap-1.5 rounded-md border dark:bg-slate-800 px-2 shadow-sm transition"
                                                        :class="highlightedSoCardId === so.id
                                                            ? 'border-emerald-500 ring-2 ring-emerald-500 bg-emerald-50/60 dark:bg-emerald-900/20'
                                                            : 'border-gray-200 dark:border-slate-700 hover:border-lavoro-blue'">
                                                        <ArrowsRightLeftIcon
                                                            class="size-3 shrink-0 text-gray-400 dark:text-slate-500" />
                                                        <span class="text-xs font-semibold shrink-0">#{{ so.id }}</span>
                                                        <span class="text-[11px] text-gray-500 dark:text-slate-400 truncate">{{
                                                            so.description || 'Werkbon' }}</span>
                                                    </div>
                                                    <template #popper>
                                                        <div class="w-72 p-3 text-gray-900 dark:text-slate-100">
                                                            <div class="flex items-center justify-between gap-2">
                                                                <span class="text-sm font-semibold">#{{ so.id }}</span>
                                                                <span v-if="so.service_order_stage"
                                                                    class="text-xs text-gray-500 dark:text-slate-400">{{ so.service_order_stage.name }}</span>
                                                            </div>
                                                            <ServiceOrderCardDetails :service-order="so" />
                                                        </div>
                                                    </template>
                                                </VDropdown>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <!-- Locked-event group overlays -->
                            <div v-for="ov in sharedGroupOverlays" :key="'shared-ov-' + ov.id"
                                data-tour="planner.shared" :data-tour-event="ov.id"
                                class="absolute pointer-events-none z-[6] rounded-xl border-2 border-dashed" :style="{
                                    top: (ov.top - 5 - ov.nestingLevel * 5) + 'px',
                                    height: (ov.height + 10 + ov.nestingLevel * 10) + 'px',
                                    left: `calc(${ov.leftPct}% - ${5 + ov.nestingLevel * 5}px)`,
                                    width: `calc(${ov.widthPct}% + ${10 + ov.nestingLevel * 10}px)`,
                                    borderColor: ov.color,
                                    opacity: 0.5,
                                }" />

                            <div v-for="(user, idx) in visibleUsers" :key="'row-' + user.id"
                                class="grid relative transition-[height] duration-200 ease-in-out"
                                :style="{ gridTemplateColumns: dayGridTemplate, height: rowHeightFor(user.id) + 'px' }"
                                :class="idx % 2 === 1 ? 'bg-gray-50/40 dark:bg-slate-800/40' : ''">

                                <div v-for="day in weekDays" :key="'cell-' + user.id + '-' + day.iso"
                                    class="relative border-l border-b border-gray-200 dark:border-slate-800 first:border-l-0"
                                    :class="day.holiday ? HOLIDAY_TINT : ''"
                                    :data-user-id="user.id" :data-day-iso="day.iso"
                                    @pointerdown="onCellPointerDown($event, user, day)"
                                    @contextmenu="swallowLinkContextMenu"
                                    @dragover.prevent="onDragOver($event, user, day)"
                                    @drop.prevent="onExternalDrop($event, user, day)">
                                    <!-- Hour grid lines -->
                                    <div class="absolute inset-0 grid pointer-events-none"
                                        :style="{ gridTemplateColumns: `repeat(${hourCount}, minmax(0, 1fr))` }">
                                        <div v-for="h in hourCount" :key="'hgl-' + user.id + '-' + day.iso + '-' + h"
                                            class="border-l border-gray-100 dark:border-slate-800/60 first:border-l-0" />
                                    </div>

                                    <!-- Unavailability overlays -->
                                    <template v-for="(overlay, oi) in getBlockOverlays(user.id, day.iso)"
                                        :key="'block-' + user.id + '-' + day.iso + '-' + oi">
                                        <div data-tour="planner.unavailable" class="absolute top-0 bottom-0 pointer-events-none z-[5] flex items-center overflow-hidden"
                                            :style="{
                                                left: overlay.left + '%',
                                                width: overlay.width + '%',
                                                background: UNAVAILABLE_PATTERN,
                                            }">
                                            <span
                                                class="text-[10px] font-medium text-gray-500 dark:text-gray-400 px-1.5 truncate select-none whitespace-nowrap">
                                                {{ overlay.label || 'Niet beschikbaar' }}
                                            </span>
                                        </div>
                                    </template>

                                    <!-- Open-spot highlights -->
                                    <template v-if="highlightGaps">
                                        <div v-for="(gap, gi) in gapSegmentsFor(user.id, day.iso)"
                                            :key="'gap-' + user.id + '-' + day.iso + '-' + gi" data-tour="planner.gap"
                                            class="absolute top-1 bottom-1 pointer-events-none rounded-md border-2 border-dashed border-emerald-500/70 bg-emerald-400/15 overflow-hidden"
                                            :style="{ left: gap.left + '%', width: gap.width + '%' }">
                                            <span
                                                class="absolute top-1 left-1.5 max-w-full truncate text-[10px] font-medium text-emerald-700 dark:text-emerald-300 select-none">
                                                {{ gap.label }}
                                            </span>
                                        </div>
                                    </template>

                                    <!-- Now indicator -->
                                    <div v-if="isToday(day.date) && nowOffsetPercent !== null"
                                        class="absolute top-0 bottom-0 w-px bg-red-500/70 pointer-events-none z-10"
                                        :style="{ left: nowOffsetPercent + '%' }">
                                        <div class="absolute -top-1 -translate-x-1/2 size-2 rounded-full bg-red-500"></div>
                                    </div>

                                    <!-- Events for this user/day -->
                                    <PlannerEvent v-for="ev in eventsFor(user.id, day.iso)" :key="ev.id + '-' + user.id"
                                        :event="ev" :user-id="user.id" :day="day" :slot-minutes="slotMinutes"
                                        :day-start-hour="dayStartHour" :day-end-hour="dayEndHour"
                                        :row-height="rowHeightFor(user.id)" :event-padding-y="paddingYFor(user.id)"
                                        :is-shared="ev.executing_user_ids.length > 1"
                                        :is-being-dragged="drag.eventId === ev.id"
                                        :is-highlighted="highlightedEventId === ev.id || linkingEventId === ev.id"
                                        :user-roles="userRoles"
                                        :leading-color="leadingColorRole ? 'role' : 'event'"
                                        :render-start-min="clipFor(user.id, day.iso, ev.id)?.startMin ?? null"
                                        :render-end-min="clipFor(user.id, day.iso, ev.id)?.endMin ?? null"
                                        :stack-slot="stackFor(user.id, day.iso, ev.id)?.slot ?? 0"
                                        :stack-total="stackFor(user.id, day.iso, ev.id)?.total ?? 1"
                                        @click="handleEventClick(ev)"
                                        @contextmenu="(e, executionItems) => onEventContextMenu(e, ev, executionItems)"
                                        @pointerdown-on-event="onEventPointerDown($event, ev, user)"
                                        @pointerdown-on-resize="onResizePointerDown($event, ev, user, $event.edge)"
                                        @changed="fetchEvents()"
                                        @open-feedback="feedback.openFeedback" />

                                    <!-- Contested time between overlapping events -->
                                    <PlannerOverlapBand v-for="band in overlapBandsFor(user.id, day.iso)"
                                        :key="band.id" :band="band" :day-start-hour="dayStartHour"
                                        :day-end-hour="dayEndHour" :event-padding-y="paddingYFor(user.id)" />

                                    <DayRouteLinks v-if="routeFor(user.id, day.iso)" :route="routeFor(user.id, day.iso)"
                                        data-tour="planner.route" class="absolute top-0.5 right-0.5 z-[15]" @remove="removeRoute" />

                                    <!-- Live selection rectangle (click-drag-create) -->
                                    <div v-if="selectRect && selectRect.userId === user.id && selectRect.dayIso === day.iso"
                                        class="absolute top-1 bottom-1 bg-blue-500/30 border-2 border-dashed border-blue-500 rounded-md pointer-events-none"
                                        :style="{ left: selectRect.left + '%', width: selectRect.width + '%' }">
                                        <div
                                            class="absolute -top-5 left-1 text-[10px] font-semibold text-blue-700 dark:text-blue-300  dark:bg-slate-900 rounded px-1">
                                            {{ formatTimeFromMinutes(selectRect.startMinutes) }} –
                                            {{ formatTimeFromMinutes(selectRect.endMinutes) }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Drag ghost (floats above grid) -->
                            <div v-if="dragGhost"
                                class="absolute pointer-events-none rounded-md border-2 border-dashed /90 dark:bg-slate-800/90 shadow-lg z-30 px-2 py-1 text-xs"
                                :style="dragGhost.style">
                                <div class="font-semibold truncate">{{ dragGhost.title }}</div>
                                <div class="text-[11px]">
                                    {{ formatTimeFromDate(dragGhost.start) }} – {{ formatTimeFromDate(dragGhost.end) }}
                                </div>
                                <div v-if="dragGhost.caption" class="text-[10px] opacity-75">{{ dragGhost.caption }}
                                </div>
                            </div>
                    </div>
                </div>
            </div>
        </PlannerLoadingOverlay>

        <!-- Create/edit modal -->
        <EventEditModal v-if="modalOpen" :event-types="eventTypes" :event-statusses="eventStatusses"
            :all-customers="allCustomers" :customers-use-ajax="customersUseAjax" :all-service-orders="allServiceOrders"
            :all-users="allUsers" :user-roles="userRoles" :initial="modalInitial"
            :editing-existing="editingExistingEvent" @close="closeModal" @saved="onSaved" />

        <!-- All-technicians map modal -->
        <ModalDialog :open="mapModalOpen" @update:open="mapModalOpen = $event" title="Monteurlocaties (laatste 8u)"
            max-width-class="sm:max-w-[90vw]">
            <div style="height: 80vh; width: 90vw;" class="relative" data-tour="planner.map.panel">
                <TechnicianMapCanvas v-if="mapModalOpen" :pings="allPingsArray" :init-delay="350" />
            </div>
        </ModalDialog>

        <CopyEventToDateDialog v-model:open="copyToDate.open" :event="copyToDate.event" @copied="onEventsCopied" />

        <PlannerExportDrawer v-model="exportDrawerOpen" :plannable-users="plannableUsers" />

        <UnavailabilityOverrideDialog
            :open="unavailOverrideDialog.open"
            :users="unavailOverrideDialog.users"
            @confirm="onOverrideConfirm"
            @cancel="onOverrideCancel" />

        <OverlapPickDialog
            :open="overlapPick.open"
            :events="overlapPickEvents"
            :user-id="overlapPick.userId"
            :user-roles="userRoles"
            :leading-color="leadingColorRole ? 'role' : 'event'"
            @select="onOverlapPicked"
            @cancel="closeOverlapPick" />

        <ModalDialog v-model:open="feedback.open.value" :title="feedbackTitle" max-width-class="sm:max-w-2xl">
            <div v-if="feedback.activeEvent.value" class="space-y-6">
                <RemarksComponent :comments="feedback.remarks.value" :remarkable-type="'App\\Models\\Event'"
                    :remarkable-id="feedback.activeEvent.value.id" :api-mode="true"
                    @created="feedback.onRemarkCreated" @deleted="feedback.onRemarkDeleted" />
                <ImageUploadComponent :existing="feedback.images.value" :imageable-type="'App\\Models\\Event'"
                    :imageable-id="feedback.activeEvent.value.id" :api-mode="true"
                    :can-manage="hasPermission('event.provide_feedback')"
                    @images-uploaded="feedback.onImagesUploaded" @image-deleted="feedback.onImageDeleted" />
            </div>
        </ModalDialog>

        <EmailPreviewModal :key="standardEmailPreviewModalKey" :open="standardEmailPreviewModal.open"
            @update:open="standardEmailPreviewModal.open = $event"
            :event-id="standardEmailPreviewModal.eventId" :standard-email-id="standardEmailPreviewModal.standardEmailId"
            :to="standardEmailPreviewModal.to" :subject="standardEmailPreviewModal.subject"
            :body="standardEmailPreviewModal.body" :trigger="standardEmailPreviewModal.trigger"
            :editable="standardEmailPreviewModal.editable" @sent="onPendingStandardEmailSent" />
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue'
import TourButton from '@/Components/Tour/TourButton.vue'
import { useTour, findSpot, requestTour } from '@/Composables/useTour'
import { examplePings, exampleDayRoute } from '@/Tours/examples'
import { usePage, router } from '@inertiajs/vue3'
import axios from 'axios'
import { ChevronLeftIcon, ChevronRightIcon, ChevronDownIcon, ChevronDoubleDownIcon, ArrowsRightLeftIcon, ArrowsPointingOutIcon, ArrowsPointingInIcon, MapIcon, EllipsisVerticalIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline'
import { initials, formatLocalDateAsISO, formatUtcDatetime, nlDate, nlDateRange, nlTime, hasPermission } from '@/Utilities/Utilities'
import {
    useTray, canPaste, isTrayDrag, readTrayDrag, endTrayDrag, pasteFromTray, placeOnTray, offerToTray, offeredOver, settleOffer, withdrawOffer,
} from '@/Composables/useTray.js'
import { sendCheckingCollisions, isCollisionDeclined } from '@/Composables/useCollisionConfirm.js'
import { carriedOffTray, plannerTarget } from '@/Utilities/plannerTray.js'
import { setServiceOrderDragData } from '@/Utilities/plannerDnd'
import { startFlyingDragImage } from '@/Utilities/flyingDragImage'
import dayjs from '@/Utilities/dayjs'
import { usePlannerEvents } from '@/Composables/usePlannerEvents'
import { usePlannerDayRoutes } from '@/Composables/usePlannerDayRoutes'
import DayRouteLinks from '@/Components/Planner/DayRouteLinks.vue'
import { isBlockedAt, blockedUsersAt, unavailabilityBandsFor, useUnavailabilityOverride } from '@/Composables/useUnavailability'
import PlannerEvent from '@/Components/Planner/PlannerEvent.vue'
import PlannerProjectDetails from '@/Components/Planner/PlannerProjectDetails.vue'
import ServiceOrderCardDetails from '@/Components/Planner/ServiceOrderCardDetails.vue'
import { plannerServiceOrderMenu } from '@/Utilities/serviceOrders'
import { forgetProjectOverviews } from '@/Utilities/projectOverviews'
import PlannerOverlapBand from '@/Components/Planner/PlannerOverlapBand.vue'
import { computeLaneOverlaps, effectiveMinutesFor, formatDurationLabel, isCancelledForUser, UNAVAILABLE_PATTERN } from '@/Utilities/plannerOverlaps'
import { daySegmentsFor } from '@/Composables/usePlannerGaps'
import { useEventLeadingColor } from '@/Composables/useEventLeadingColor'
import EventEditModal from '@/Components/Planner/EventEditModal.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import ComboBox from '@/Components/UI/ComboBox.vue'
import TechnicianMiniMap from '@/Components/Planner/TechnicianMiniMap.vue'
import TechnicianMapCanvas from '@/Components/Planner/TechnicianMapCanvas.vue'
import ModalDialog from '@/Components/UI/ModalDialog.vue'
import RemarksComponent from '@/Components/RemarksComponent.vue'
import ImageUploadComponent from '@/Components/ImageUploadComponent.vue'
import PlannerExportDrawer from '@/Components/Planner/PlannerExportDrawer.vue'
import ExcelExportButton from '@/Components/UI/ExcelExportButton.vue'
import PlannerDateJump from '@/Components/Planner/PlannerDateJump.vue'
import { usePopover } from '@/Composables/usePopover'
import UnavailabilityOverrideDialog from '@/Components/Planner/UnavailabilityOverrideDialog.vue'
import OverlapPickDialog from '@/Components/Planner/OverlapPickDialog.vue'
import CopyEventToDateDialog from '@/Components/Planner/CopyEventToDateDialog.vue'
import PlannerLoadingOverlay from '@/Components/Planner/PlannerLoadingOverlay.vue'
import EmailPreviewModal from '@/Components/EmailPreviewModal.vue'
import { showContextMenu } from '@/Utilities/contextMenu'
import { hideAllPoppers } from 'floating-vue'
import { useEventFeedback } from '@/Composables/useEventFeedback'
import { useStandardEmailPreview } from '@/Composables/useStandardEmailPreview'
import { takeJumpTarget, onJumpRequest, waitForEventElement } from '@/Composables/usePlannerJump'
import { useScrollMemory } from '@/Composables/useScrollMemory'
import { DAY_END_STORAGE_KEY, DAY_START_STORAGE_KEY } from '@/Utilities/plannerDayView'
import { HOLIDAY_BAND, HOLIDAY_LABEL, HOLIDAY_TINT, plannerDays } from '@/Utilities/publicHolidays'

const props = defineProps({
    eventTypes: { type: Array, default: () => [] },
    allCustomers: { type: Array, default: () => [] },
    customersUseAjax: { type: Boolean, default: false },
    allServiceOrders: { type: Array, default: () => [] },
    eventStatusses: { type: Array, default: () => [] },
    allUsers: { type: Array, default: () => [] },
    plannableUsers: { type: Array, default: () => [] },
    userRoles: { type: Array, default: () => [] },
    /** Projects rendered as all-day bars in the row above the resource lanes */
    projects: { type: Array, default: () => [] },
    /** The statuses a project can be moved to from its bar's right-click menu */
    projectStatuses: { type: Array, default: () => [] },
    /** Default slot snap in minutes */
    defaultSlotMinutes: { type: Number, default: 30 },
    /** Default visible day hours */
    defaultDayStartHour: { type: Number, default: 7 },
    defaultDayEndHour: { type: Number, default: 18 },
    /** Row height in px (so we can keep rows equal as the screenshot requires) */
    rowHeight: { type: Number, default: 135 },
    /** Vertical padding around event cards within each lane */
    eventPaddingY: { type: Number, default: 14 },
    /** Default duration in minutes for new events created by drop or single click */
    defaultPlannerMinutes: { type: Number, default: 120 },
    /** Which color leads the event box: 'event' (event type) or 'role' (first user role) */
    defaultLeadingColor: { type: String, default: 'event' },
    /** Plan groups for sorting and color bars */
    groups: { type: Array, default: () => [] },
    /** Latest location ping per user_id, keyed by user_id */
    latestPings: { type: Object, default: () => ({}) },
    allowOverrideUnavailability: { type: Boolean, default: false },
    /** Werkbon arriving via /planner?highlightserviceorder=… — lights up its open spots */
    highlightServiceOrderId: { type: Number, default: null },
})

const emit = defineEmits(['service-order-planned', 'service-order-unplanned', 'delete-service-order'])

const page = usePage()
const { state: trayState } = useTray()

const authUserId = computed(() => page.props.auth?.user?.id ?? null)

/**
 * The appointment as the server saved it: when it is, where its crew's diverging
 * times ended up, and who may change or remove it. A collision can have moved
 * it to the free time beside the one asked for, so the answer is the truth.
 */
function takeSaved(ev, saved) {
    ev.start = new Date(saved.start)
    ev.end = new Date(saved.end)
    for (const member of saved.executing_users || []) {
        const u = ev.executing_users.find(u => u.id === member.id)
        if (!u) continue
        u.has_diverging_times = member.pivot?.has_diverging_times ?? false
        u.diverging_start = member.pivot?.diverging_start ?? null
        u.diverging_end = member.pivot?.diverging_end ?? null
    }
    if (typeof saved?.can_update === 'boolean') ev.can_update = saved.can_update
    if (typeof saved?.can_delete === 'boolean') ev.can_delete = saved.can_delete
    if (typeof saved?.can_send_standard_email === 'boolean') ev.can_send_standard_email = saved.can_send_standard_email
}

const visibleUsers = computed(() => {
    const base = hasPermission('event.see_all')
        ? props.plannableUsers
        : props.plannableUsers.filter(u => u.id === authUserId.value)

    const filtered = selectedGroupIds.value.length
        ? base.filter(u => {
            if (selectedGroupIds.value.includes('ungrouped') && (!u.plan_group_ids || u.plan_group_ids.length === 0)) return true
            return u.plan_group_ids?.some(gid => selectedGroupIds.value.includes(gid))
        })
        : base

    return [...filtered].sort((a, b) => a.name.localeCompare(b.name))
})

const BAR_W = 4
const BAR_GAP = 1

const groupBars = computed(() => {
    const users = visibleUsers.value
    if (!users.length) return []

    const bars = []
    let top = rowsTopOffset.value

    for (const user of users) {
        const rowH = rowHeightFor(user.id)
        props.groups.forEach((group, i) => {
            if (!(user.plan_group_ids ?? []).includes(group.id)) return
            bars.push({ top, height: rowH, color: group.color, x: i * (BAR_W + BAR_GAP) })
        })
        top += rowH
    }

    return bars
})

const rowToggleLeft = computed(() => Math.max(6, props.groups.length * (BAR_W + BAR_GAP) + 3))

const showProjects = computed(() => hasPermission('project.read'))

const WEEK_STORAGE_KEY = 'lavoro_planner_week'
const VIEW_STORAGE_KEY = 'lavoro_planner_view'
const SLOT_STORAGE_KEY = 'lavoro_planner_slot_minutes'

function loadInt(key, fallback) {
    const v = parseInt(localStorage.getItem(key))
    return isNaN(v) ? fallback : v
}

const slotMinutes = ref(loadInt(SLOT_STORAGE_KEY, props.defaultSlotMinutes))
const dayStartHour = ref(loadInt(DAY_START_STORAGE_KEY, props.defaultDayStartHour))
const dayEndHour = ref(loadInt(DAY_END_STORAGE_KEY, props.defaultDayEndHour))
const gridMinutes = computed(() => (dayEndHour.value - dayStartHour.value) * 60)

const leadingColorRole = ref(props.defaultLeadingColor === 'role')

watch(slotMinutes, v => localStorage.setItem(SLOT_STORAGE_KEY, v))
watch(dayStartHour, v => localStorage.setItem(DAY_START_STORAGE_KEY, v))
watch(dayEndHour, v => localStorage.setItem(DAY_END_STORAGE_KEY, v))
watch(leadingColorRole, saveLeadingColor)

function loadStoredWeekStart() {
    const stored = localStorage.getItem(WEEK_STORAGE_KEY)
    if (stored) {
        const date = dayjs(stored, 'YYYY-MM-DD', true)
        if (date.isValid()) return date.toDate()
    }
    return startOfWeek(new Date())
}

function loadStoredView() {
    const v = localStorage.getItem(VIEW_STORAGE_KEY)
    return v === 'day' ? 'day' : 'week'
}

const weekStart = ref(loadStoredWeekStart())
const plannerView = ref(loadStoredView())
const selectedGroupIds = ref([])

const rootEl = ref(null)

const viewDayCount = computed(() => plannerView.value === 'day' ? 1 : 7)

const lastReachableDay = computed(() => {
    if (hasPermission('event.see_beyond_current_week')) return null
    const limit = dayjs().add(7, 'day')
    return plannerView.value === 'day' ? limit : limit.endOf('isoWeek')
})

const canGoForward = computed(() => !lastReachableDay.value
    || !dayjs(weekStart.value).add(viewDayCount.value, 'day').isAfter(lastReachableDay.value, 'day'))

const { events, eventsLoading, eventsReady, fetchEvents, startPolling, stopPolling, resetFingerprint } = usePlannerEvents(
    weekStart,
    viewDayCount,
    () => !!drag.value.mode || modalOpen.value || !rootEl.value?.offsetParent,
)
const { routeFor, removeRoute, hasRoutes, showExample: showExampleRoute } = usePlannerDayRoutes(weekStart, viewDayCount)

const gridScrollRef = ref(null)
const bodyRef = ref(null)

const gridScroll = useScrollMemory('planner', gridScrollRef, eventsReady)

const modalOpen = ref(false)
const editingExistingEvent = ref(false)
const modalInitial = ref(null)

const drag = ref({ eventId: null, mode: null })
const dragGhost = ref(null)
const selectRect = ref(null)
// Held as ids so a poll landing while the dialog is open cannot hand the modal a
// stale copy of an event someone else just moved.
const overlapPick = ref({ open: false, userId: null, eventIds: [] })
let suppressClickUntil = 0

// Guards a click from rescheduling the event it meant to open. Either axis may
// cross it: gating on horizontal travel alone would strand a drag straight down
// onto another user, which never moves sideways.
const MOVE_THRESHOLD_PX = 12
let pendingMove = null

/**
 * Ctrl + clicking an afspraak picks it up for linking while Ctrl stays down:
 * a Ctrl + click in another monteur's lane puts that monteur on it, a Ctrl +
 * click on one of its own parts takes the monteur of that lane off, and a
 * Ctrl + click on another afspraak picks that one up instead.
 */
const linkingEventId = ref(null)
const linkingEvent = computed(() => events.value.find(ev => ev.id === linkingEventId.value) ?? null)

function isLinkClick(e) {
    return e.button === 0 && (e.ctrlKey || e.metaKey)
}

function stopLinking() {
    linkingEventId.value = null
}

function onLinkKeyUp(e) {
    if (e.key === 'Control' || e.key === 'Meta') stopLinking()
}

/** On a Mac Ctrl + click also asks for the context menu; while linking it is the click alone. */
function swallowLinkContextMenu(e) {
    if (linkingEventId.value) e.preventDefault()
}

const HOUR_PX_MIN = 60
const SLOT_PX_MIN = 56
const dayHeaderHeight = 52
const hourHeaderHeight = 44
const headerHeight = dayHeaderHeight + hourHeaderHeight

const MAP_DEFAULT_ROW_H = 220
const MAP_EXPANDED_ROW_H = 380

const slotOptions = [
    { value: 15, title: '15 min per slot', shortTitle: '15 min', description: 'Bredere kolommen, ideaal voor korte afspraken' },
    { value: 30, title: '30 min per slot', shortTitle: '30 min', description: 'Standaard slotgrootte' },
    { value: 60, title: '60 min per slot', shortTitle: '60 min', description: 'Compactere weergave, voor lange afspraken' },
]

const hourCount = computed(() => Math.max(1, dayEndHour.value - dayStartHour.value))
const slotsPerHour = computed(() => 60 / slotMinutes.value)
const hourWidthPx = computed(() => Math.max(HOUR_PX_MIN, slotsPerHour.value * SLOT_PX_MIN))
const dayWidthPx = computed(() => hourWidthPx.value * hourCount.value)
const gridMinWidth = computed(() => dayWidthPx.value * weekDays.value.length)
const dayGridTemplate = computed(() => `repeat(${weekDays.value.length}, minmax(${dayWidthPx.value}px, 1fr))`)

// --- All-day project band (row above the resource lanes) ---
const PROJECT_BAR_H = 38
const SO_CARD_H = 34
const SO_CARD_W = 150 // hanging service-order card width
const SO_GAP = 4
const TRACK_TOP_PAD = 6
const TRACK_BOTTOM_PAD = 10
const COLLAPSED_LANE_H = 32 // all-day lane height when collapsed
const COLLAPSED_ROW_H = 40 // resource row height when collapsed
const PROJECTS_VISIBLE_COUNT = 3 // projects rendered in the 'partial' state

// All-day project band visibility: 'closed' (just the header), 'partial' (first few projects) or 'full' (all projects).
// 'partial' simply renders fewer projects (no inner scroll) so the band stays part of the single native
// scroll and the project labels / hanging service-orders keep their native horizontal stickiness.
const allDayState = ref('partial')
const collapsedUsers = ref(new Set())
const mapExpandedUsers = ref(new Set())
const mapModalOpen = ref(false)
const exportDrawerOpen = ref(false)

const settingsButtonRef = ref(null)
const settingsPanelRef = ref(null)
const { open: settingsOpen, style: settingsPanelStyle } = usePopover(settingsButtonRef, settingsPanelRef, 'bottom-end')

const {
    dialog: unavailOverrideDialog,
    request: requestOverride,
    confirm: onOverrideConfirm,
    cancel: onOverrideCancel,
} = useUnavailabilityOverride()

const pendingStandardEmailQueue = ref([])
const {
    previewModal: standardEmailPreviewModal,
    previewModalKey: standardEmailPreviewModalKey,
    openPreview: openStandardEmailPreview,
    sendDirect: sendStandardEmailDirect,
} = useStandardEmailPreview()

// The grid measures minutes from dayStartHour; the shared helpers work in
// absolute minutes from midnight.
function toAbsMin(gridMin) {
    return gridMin + dayStartHour.value * 60
}

function getBlockedUsers(userId, dayIso, startMin, endMin) {
    return blockedUsersAt(props.plannableUsers, userId, dayIso, toAbsMin(startMin), toAbsMin(endMin))
}

/** The rondleiding's made-up locations, while it shows the maps to a company where nobody shares one. */
const examplePingsShown = ref(null)
const shownPings = computed(() => examplePingsShown.value ?? props.latestPings)

const allPingsArray = computed(() =>
    Object.values(shownPings.value).filter(p => p.lat != null && p.lng != null)
)

/** One horizontal track per project, positioned within the visible week. */
const allDay = computed(() => {
    const dayCount = plannerView.value === 'day' ? 1 : 7
    const ws = dayjs(weekStart.value).startOf('day')
    const weekEnd = ws.add(dayCount, 'day') // exclusive: start of the day after the period
    const tracks = []
    let top = TRACK_TOP_PAD
    const sortedProjects = [...props.projects].sort((a, b) => {
        const aHas = (a.service_orders?.length ?? 0) > 0 ? 0 : 1
        const bHas = (b.service_orders?.length ?? 0) > 0 ? 0 : 1
        return aHas - bHas
    })
    for (const p of sortedProjects) {
        if (!p.start_date || !p.end_date) continue
        const start = dayjs(p.start_date).startOf('day')
        const endExclusive = dayjs(p.end_date).startOf('day').add(1, 'day') // through end of end_date (23:59)
        if (!endExclusive.isAfter(ws) || !start.isBefore(weekEnd)) continue // not visible this week
        const visibleStart = start.isAfter(ws) ? start : ws
        const visibleEnd = endExclusive.isBefore(weekEnd) ? endExclusive : weekEnd
        const startDay = Math.round(visibleStart.diff(ws, 'day', true))
        const endDayExclusive = Math.round(visibleEnd.diff(ws, 'day', true))
        const leftPct = (startDay / dayCount) * 100
        const widthPct = ((endDayExclusive - startDay) / dayCount) * 100
        const pixelWidth = (endDayExclusive - startDay) * dayWidthPx.value
        const serviceOrders = p.service_orders || []
        const perRow = Math.max(1, Math.floor((pixelWidth + SO_GAP) / (SO_CARD_W + SO_GAP)))
        const rows = serviceOrders.length ? Math.ceil(serviceOrders.length / perRow) : 0
        const hangingHeight = rows ? rows * (SO_CARD_H + SO_GAP) + SO_GAP : 0
        tracks.push({
            id: p.id,
            project: p,
            title: p.title || `Project #${p.id}`,
            customerName: p.customer?.name || '',
            leftPct,
            widthPct,
            top,
            hangingTop: top + PROJECT_BAR_H,
            serviceOrders,
            continuesLeft: start.isBefore(ws),
            continuesRight: endExclusive.isAfter(weekEnd),
        })
        top += PROJECT_BAR_H + hangingHeight + TRACK_BOTTOM_PAD
    }
    return { tracks, height: tracks.length ? top : 0 }
})

// Height that fits the first few projects; falls back to the full height when there are fewer.
const partialLaneHeight = computed(() => {
    const tracks = allDay.value.tracks
    if (tracks.length <= PROJECTS_VISIBLE_COUNT) return allDay.value.height
    return tracks[PROJECTS_VISIBLE_COUNT].top
})

// Effective lane height honoring the three-state toggle.
const allDayLaneHeight = computed(() => {
    if (!allDay.value.height) return 0
    if (allDayState.value === 'closed') return COLLAPSED_LANE_H
    if (allDayState.value === 'partial') return partialLaneHeight.value
    return allDay.value.height
})

// Rows are offset by allDayLaneHeight only when the all-day band actually renders
// (its DOM element is gated by `showProjects` too — see the `v-if` on it).
const rowsTopOffset = computed(() => (showProjects.value ? allDayLaneHeight.value : 0))

// Tracks to actually render: none when closed, the first few when partial, all when full.
const visibleTracks = computed(() => {
    if (allDayState.value === 'closed') return []
    if (allDayState.value === 'partial') return allDay.value.tracks.slice(0, PROJECTS_VISIBLE_COUNT)
    return allDay.value.tracks
})

// Inner content height matches the rendered tracks (no inner scrolling).
const allDayContentHeight = computed(() => (allDayState.value === 'closed' ? 0 : allDayLaneHeight.value))

const sharedGroupOverlays = computed(() => {
    const totalMin = gridMinutes.value
    if (totalMin <= 0) return []
    const users = visibleUsers.value
    const days = weekDays.value

    let rowTop = rowsTopOffset.value
    const rowTops = users.map(u => {
        const t = rowTop
        rowTop += rowHeightFor(u.id)
        return t
    })

    const raw = events.value
        .filter(ev => ev.executing_user_ids.length > 1)
        .map(ev => {
            const evDayIso = formatLocalDateAsISO(ev.start)
            const dayIdx = days.findIndex(d => d.iso === evDayIso)
            if (dayIdx === -1) return null

            const userIndices = ev.executing_user_ids
                .map(uid => users.findIndex(u => u.id === uid))
                .filter(i => i !== -1)
            if (userIndices.length < 2) return null

            const minIdx = Math.min(...userIndices)
            const maxIdx = Math.max(...userIndices)

            const topPad = paddingYFor(users[minIdx].id)
            const bottomPad = paddingYFor(users[maxIdx].id)

            let overlayHeight = 0
            for (let i = minIdx; i <= maxIdx; i++) overlayHeight += rowHeightFor(users[i].id)

            let overallStartMin = ev.start.getHours() * 60 + ev.start.getMinutes() - dayStartHour.value * 60
            let overallEndMin = ev.end.getHours() * 60 + ev.end.getMinutes() - dayStartHour.value * 60
            for (const u of (ev.executing_users || [])) {
                if (!u.has_diverging_times) continue
                if (u.diverging_start) {
                    const [h, m] = u.diverging_start.slice(0, 5).split(':').map(Number)
                    overallStartMin = Math.min(overallStartMin, h * 60 + m - dayStartHour.value * 60)
                }
                if (u.diverging_end) {
                    const [h, m] = u.diverging_end.slice(0, 5).split(':').map(Number)
                    overallEndMin = Math.max(overallEndMin, h * 60 + m - dayStartHour.value * 60)
                }
            }
            const startOffsetMin = Math.max(0, Math.min(totalMin, overallStartMin))
            const endOffsetMin = Math.max(0, Math.min(totalMin, overallEndMin))

            return {
                id: ev.id,
                color: ev.color || '#3b82f6',
                top: rowTops[minIdx] + topPad,
                height: overlayHeight - topPad - bottomPad,
                leftPct: (dayIdx + startOffsetMin / totalMin) / days.length * 100,
                widthPct: (endOffsetMin - startOffsetMin) / totalMin / days.length * 100,
                nestingLevel: 0,
            }
        })
        .filter(Boolean)

    // Smallest-height overlay = innermost (level 0); larger ones nest outward
    for (const ov of raw) {
        const spatiallyOverlapping = raw.filter(other =>
            other !== ov &&
            other.leftPct < ov.leftPct + ov.widthPct &&
            other.leftPct + other.widthPct > ov.leftPct &&
            other.top < ov.top + ov.height &&
            other.top + other.height > ov.top
        )
        ov.nestingLevel = spatiallyOverlapping.filter(other =>
            other.height < ov.height ||
            (other.height === ov.height && other.id < ov.id)
        ).length
    }

    return raw
})

const { resolveLeadingColor, firstRoleColor } = useEventLeadingColor()

// Mirrors the 2% minimum card width PlannerEvent enforces, so a clipped card can
// never end up narrower than the floor it would be widened back to.
const MIN_CARD_WIDTH_RATIO = 0.02

// Below this a stacked card cannot fit its title, so the lane stops stacking and
// the band flags the cards as hidden instead.
const MIN_STACK_SLOT_H = 30

const laneOverlaps = computed(() => {
    const map = new Map()
    const leading = leadingColorRole.value ? 'role' : 'event'
    const minClipMinutes = gridMinutes.value * MIN_CARD_WIDTH_RATIO

    for (const user of visibleUsers.value) {
        for (const day of weekDays.value) {
            const laneEvents = eventsFor(user.id, day.iso)
                .filter(ev => !isCancelledForUser(ev, user.id))
                .map(ev => {
                    const executing = ev.executing_users?.find(u => u.id === user.id)
                    return {
                        id: ev.id,
                        ...effectiveMinutesFor(ev, user.id, dayStartHour.value),
                        color: resolveLeadingColor({
                            eventColor: ev.color,
                            roleColor: firstRoleColor(executing?.user_role_ids, props.userRoles),
                            leadingColor: leading,
                            isClosed: executing?.completion_status === 'Afgerond',
                        }),
                    }
                })
            const laneHeight = rowHeightFor(user.id) - paddingYFor(user.id) * 2
            map.set(`${user.id}-${day.iso}`, computeLaneOverlaps(laneEvents, {
                minClipMinutes,
                maxStackSlots: Math.max(1, Math.floor(laneHeight / MIN_STACK_SLOT_H)),
            }))
        }
    }

    return map
})

function overlapBandsFor(userId, dayIso) {
    return laneOverlaps.value.get(`${userId}-${dayIso}`)?.bands ?? []
}

function clipFor(userId, dayIso, eventId) {
    return laneOverlaps.value.get(`${userId}-${dayIso}`)?.clips.get(eventId) ?? null
}

function stackFor(userId, dayIso, eventId) {
    return laneOverlaps.value.get(`${userId}-${dayIso}`)?.stacks.get(eventId) ?? null
}

function toggleAllDay() {
    const order = ['closed', 'partial', 'full']
    allDayState.value = order[(order.indexOf(allDayState.value) + 1) % order.length]
}

function rowHeightFor(userId) {
    if (collapsedUsers.value.has(userId)) return COLLAPSED_ROW_H
    if (shownPings.value[userId]) {
        return mapExpandedUsers.value.has(userId) ? MAP_EXPANDED_ROW_H : MAP_DEFAULT_ROW_H
    }
    return props.rowHeight
}

function toggleMapExpand(userId) {
    const next = new Set(mapExpandedUsers.value)
    next.has(userId) ? next.delete(userId) : next.add(userId)
    mapExpandedUsers.value = next
}

function paddingYFor(userId) {
    return collapsedUsers.value.has(userId) ? 4 : props.eventPaddingY
}

function toggleUserRow(userId) {
    const next = new Set(collapsedUsers.value)
    next.has(userId) ? next.delete(userId) : next.add(userId)
    collapsedUsers.value = next
}

const allRowsCollapsed = computed(() =>
    visibleUsers.value.length > 0 && visibleUsers.value.every(u => collapsedUsers.value.has(u.id))
)

function toggleAllRows() {
    collapsedUsers.value = allRowsCollapsed.value
        ? new Set()
        : new Set(visibleUsers.value.map(u => u.id))
}

const weekDays = computed(() => plannerDays(weekStart.value, plannerView.value === 'day' ? 1 : 7))

const periodTitle = computed(() => (plannerView.value === 'day'
    ? dayjs(weekDays.value[0].date).format('dddd D MMMM YYYY')
    : nlDateRange(weekDays.value[0].date, weekDays.value[6].date)))

function startOfWeek(date) {
    return dayjs(date).startOf('isoWeek').toDate()
}

function dayLabel(date) {
    return dayjs(date).format('dd DD-MM').toUpperCase()
}

function weekNumber(date) {
    return dayjs(date).isoWeek()
}

function isToday(date) {
    return dayjs(date).isSame(dayjs(), 'day')
}

const nowOffsetPercent = ref(null)

function updateNow() {
    const t = new Date()
    const minutes = t.getHours() * 60 + t.getMinutes()
    const startMin = dayStartHour.value * 60
    const endMin = dayEndHour.value * 60
    if (minutes < startMin || minutes > endMin) {
        nowOffsetPercent.value = null
        return
    }
    nowOffsetPercent.value = ((minutes - startMin) / (endMin - startMin)) * 100
}

let nowInterval = null
onMounted(() => {
    updateNow()
    nowInterval = setInterval(updateNow, 60_000)
    fetchEvents()
    nextTick(() => scrollToWorkdayStart())
    startPolling()
    window.addEventListener('dragend', onPlannerDragEnd)
    window.addEventListener('pointermove', onPointerMoveOutside)
    window.addEventListener('pointerup', onPointerUpOutside)
    window.addEventListener('keyup', onLinkKeyUp)
    window.addEventListener('blur', stopLinking)
})
onUnmounted(() => {
    if (nowInterval) clearInterval(nowInterval)
    stopPolling()
    window.removeEventListener('dragend', onPlannerDragEnd)
    window.removeEventListener('pointermove', onPointerMoveOutside)
    window.removeEventListener('pointerup', onPointerUpOutside)
    window.removeEventListener('keyup', onLinkKeyUp)
    window.removeEventListener('blur', stopLinking)
    stopDragAutoScroll()
    clearTimeout(highlightTimer)
})

watch([dayStartHour, dayEndHour], () => updateNow())
watch(weekStart, (val) => {
    localStorage.setItem(WEEK_STORAGE_KEY, dayjs(val).format('YYYY-MM-DD'))
    resetFingerprint()
    fetchEvents()
})
watch(plannerView, () => {
    resetFingerprint()
    fetchEvents()
})

function shiftPeriod(direction) {
    weekStart.value = dayjs(weekStart.value).add(direction * viewDayCount.value, 'day').toDate()
}

function setPlannerView(view) {
    if (plannerView.value === view) return
    if (view === 'week') {
        weekStart.value = startOfWeek(weekStart.value)
    }
    plannerView.value = view
    localStorage.setItem(VIEW_STORAGE_KEY, view)
}

function toggleGroupFilter(groupId) {
    selectedGroupIds.value = selectedGroupIds.value.includes(groupId)
        ? selectedGroupIds.value.filter(id => id !== groupId)
        : [...selectedGroupIds.value, groupId]
}

function goToDate(date) {
    weekStart.value = periodStartFor(date)
    if (plannerView.value === 'week') nextTick(() => scrollToDate(date))
}

function periodStartFor(date) {
    return plannerView.value === 'day' ? dayjs(date).startOf('day').toDate() : startOfWeek(date)
}

function scrollToDate(date) {
    const grid = gridScrollRef.value
    if (!grid) return
    const dayIndex = Math.round(dayjs(date).startOf('day').diff(dayjs(weekStart.value).startOf('day'), 'day', true))
    if (dayIndex < 0 || dayIndex > 6) return
    grid.scrollTo({ left: dayIndex * dayWidthPx.value, behavior: 'smooth' })
}

const eventSearchOptions = ref([])
const eventSearching = ref(false)
const eventSearchSelection = ref(null)
const highlightedEventId = ref(null)
let highlightTimer = null
let searchRequestId = 0

async function searchEvents(q) {
    const requestId = ++searchRequestId
    if (!q || q.trim().length < 2) {
        eventSearchOptions.value = []
        return
    }
    eventSearching.value = true
    try {
        const { data } = await axios.get('/api/events/search', { params: { q } })
        if (requestId !== searchRequestId) return
        eventSearchOptions.value = data.map(opt => ({
            ...opt,
            name: opt.customer_name || opt.event_name || opt.location || `Afspraak #${opt.id}`,
        }))
    } catch (e) {
        console.error('Kon afspraken niet doorzoeken', e)
        if (requestId === searchRequestId) eventSearchOptions.value = []
    } finally {
        if (requestId === searchRequestId) eventSearching.value = false
    }
}

async function jumpToEvent(opt) {
    if (!opt) return

    const date = new Date(opt.start)
    weekStart.value = periodStartFor(date)

    const targetUserIds = (opt.executing_users || []).map(u => u.id)
    if (targetUserIds.length && !targetUserIds.some(uid => visibleUsers.value.some(u => u.id === uid))) {
        selectedGroupIds.value = []
    }
    if (targetUserIds.length) {
        const next = new Set(collapsedUsers.value)
        targetUserIds.forEach(uid => next.delete(uid))
        collapsedUsers.value = next
    }

    await fetchEvents()
    await nextTick()
    const el = await waitForEventElement(gridScrollRef, opt.id)
    if (!el) {
        page.props.flash.error = `Afspraak op ${nlDate(date)} gevonden, maar de monteur is niet zichtbaar in dit overzicht.`
        return
    }
    highlightedEventId.value = opt.id
    el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' })
    clearTimeout(highlightTimer)
    highlightTimer = setTimeout(() => { highlightedEventId.value = null }, 2000)
}

watch(eventSearchSelection, async (id) => {
    if (!id) return
    const opt = eventSearchOptions.value.find(o => o.id === id)
    eventSearchSelection.value = null
    eventSearchOptions.value = []
    await jumpToEvent(opt)
})

const highlightedSoCardId = ref(null)

/**
 * A werkbon arriving from a werkbonscherm: light up the open spots it fits in,
 * and for a project-werkbon also bring its hanging card into view.
 */
function jumpToServiceOrder(soId) {
    highlightGaps.value = true

    const match = props.projects
        .flatMap(project => (project.service_orders || []).map(so => ({ so, project })))
        .find(entry => entry.so.id === soId)
    if (!match) return

    highlightedSoCardId.value = soId

    const projectStart = dayjs(match.project.start_date)
    const projectEnd = dayjs(match.project.end_date).endOf('day')
    const viewStart = dayjs(weekStart.value).startOf('day')
    const viewEnd = viewStart.add(viewDayCount.value, 'day')
    if (!(projectStart.isBefore(viewEnd) && projectEnd.isAfter(viewStart))) {
        const target = projectStart.isAfter(dayjs()) ? projectStart.toDate() : new Date()
        weekStart.value = plannerView.value === 'day' ? dayjs(target).startOf('day').toDate() : startOfWeek(target)
    }

    // Klap de projectband precies zo ver open als nodig is om de kaart te tonen,
    // zodat de monteursbanen met de opgelichte plekken in beeld blijven.
    const trackIndex = allDay.value.tracks.findIndex(track => track.id === match.project.id)
    if (trackIndex >= PROJECTS_VISIBLE_COUNT) {
        allDayState.value = 'full'
    } else if (trackIndex !== -1 && allDayState.value === 'closed') {
        allDayState.value = 'partial'
    }

    nextTick(() => {
        gridScrollRef.value?.querySelector(`[data-so-card-id="${soId}"]`)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' })
    })
}

onMounted(() => {
    const target = takeJumpTarget(rootEl.value)

    if (target || props.highlightServiceOrderId) gridScroll.skipRestore()

    if (target) jumpToEvent(target)
    if (props.highlightServiceOrderId) jumpToServiceOrder(props.highlightServiceOrderId)
})

onJumpRequest(rootEl, jumpToEvent)

function scrollToWorkdayStart() {
    const grid = gridScrollRef.value
    if (!grid) return
    grid.scrollLeft = 0
}

function isBlockedAtTime(userId, dayIso, startMin, endMin) {
    return isBlockedAt(props.plannableUsers, userId, dayIso, toAbsMin(startMin), toAbsMin(endMin))
}

function getBlockOverlays(userId, dayIso) {
    const totalMin = gridMinutes.value
    return unavailabilityBandsFor(props.plannableUsers, userId, dayIso)
        .map(band => {
            const clampedStart = Math.max(0, band.startMin - dayStartHour.value * 60)
            const clampedEnd = Math.min(totalMin, band.endMin - dayStartHour.value * 60)
            return {
                left: (clampedStart / totalMin) * 100,
                width: Math.max(0, ((clampedEnd - clampedStart) / totalMin) * 100),
                label: band.label,
            }
        })
}

function eventsFor(userId, dayIso) {
    return events.value.filter(ev => {
        if (!ev.executing_user_ids.includes(userId)) return false
        const evDayIso = formatLocalDateAsISO(ev.start)
        return evDayIso === dayIso
    })
}

function userHoursLabel(userId) {
    let mins = 0
    const dayStart = plannerView.value === 'day' ? dayjs(weekStart.value).startOf('day').valueOf() : null
    const dayEnd = plannerView.value === 'day' ? dayjs(weekStart.value).endOf('day').valueOf() : null
    for (const ev of events.value) {
        if (!ev.executing_user_ids.includes(userId)) continue
        if (dayStart !== null && (ev.end <= dayStart || ev.start >= dayEnd)) continue
        const user = ev.executing_users?.find(u => u.id === userId)
        const userBreaktime = user?.breaktime ?? 0
        let evDurationMin
        if (user?.has_diverging_times && user.diverging_start && user.diverging_end) {
            const dateStr = dayjs(ev.start).format('YYYY-MM-DD')
            const dStart = dayjs(`${dateStr} ${user.diverging_start.slice(0, 5)}`).valueOf()
            const dEnd   = dayjs(`${dateStr} ${user.diverging_end.slice(0, 5)}`).valueOf()
            evDurationMin = Math.max(0, (dEnd - dStart) / 60000)
        } else {
            evDurationMin = (ev.end - ev.start) / 60000
        }
        mins += Math.max(0, evDurationMin - userBreaktime)
    }
    const h = Math.floor(mins / 60)
    const m = Math.round(mins % 60)
    const label = plannerView.value === 'day' ? 'vandaag' : 'deze week'
    return `${h}u ${String(m).padStart(2, '0')}m ${label}`
}

function snapMinutes(min) {
    return Math.round(min / slotMinutes.value) * slotMinutes.value
}

function minutesFromDayStart(date) {
    return date.getHours() * 60 + date.getMinutes() - dayStartHour.value * 60
}

function formatTimeFromMinutes(min) {
    const h = Math.floor((dayStartHour.value * 60 + min) / 60)
    const m = (dayStartHour.value * 60 + min) % 60
    return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`
}

function formatTimeFromDate(date) {
    return nlTime(date)
}

function findCellElement(target) {
    let el = target
    while (el && el !== document.body) {
        if (el.dataset && el.dataset.userId && el.dataset.dayIso) {
            return el
        }
        el = el.parentElement
    }
    return null
}

function cellInfoFromPoint(clientX, clientY) {
    const el = document.elementFromPoint(clientX, clientY)
    const cell = findCellElement(el)
    if (!cell) return null
    const rect = cell.getBoundingClientRect()
    const xPct = (clientX - rect.left) / rect.width
    const totalMin = gridMinutes.value
    const minutes = Math.max(0, Math.min(totalMin, Math.round(xPct * totalMin)))
    const userId = parseInt(cell.dataset.userId, 10)
    return { cell, rect, userId, dayIso: cell.dataset.dayIso, minutes, totalMin }
}

function onCellPointerDown(e, user, day) {
    if (linkingEvent.value && isLinkClick(e)) {
        e.preventDefault()
        if (!linkingEvent.value.executing_user_ids.includes(user.id)) addExecutingUsers(linkingEvent.value, [user])
        return
    }
    if (!hasPermission('event.create')) return
    if (e.target.closest('[data-planner-event]')) return
    if (e.button !== 0) return
    const info = cellInfoFromPoint(e.clientX, e.clientY)
    if (!info) return

    // The contested stretch between overlapping cards belongs to those cards, not
    // to an empty slot: a press there asks which one to open, on release like
    // every other commit in this grid.
    const contested = overlapBandsFor(user.id, day.iso)
        .find(band => info.minutes >= band.startMin && info.minutes <= band.endMin)
    if (contested) {
        drag.value = { eventId: null, mode: 'overlap-pick', userId: user.id, eventIds: contested.eventIds }
        e.preventDefault()
        return
    }

    if (isBlockedAtTime(user.id, day.iso, snapMinutes(info.minutes), snapMinutes(info.minutes) + slotMinutes.value)) {
        if (!props.allowOverrideUnavailability) return
    }
    const startMin = snapMinutes(info.minutes)
    selectRect.value = {
        userId: user.id,
        dayIso: day.iso,
        startMinutes: startMin,
        endMinutes: startMin + slotMinutes.value,
        left: (startMin / info.totalMin) * 100,
        width: (slotMinutes.value / info.totalMin) * 100,
        cellRect: info.rect,
        totalMin: info.totalMin,
        dragged: false,
    }
    drag.value = { mode: 'select', user, day }
    e.preventDefault()
}

function onEventPointerDown(e, ev, user) {
    if (e.button !== 0) return
    if (!ev.can_update) return
    if (isLinkClick(e)) {
        e.preventDefault()
        suppressClickUntil = Date.now() + 300
        if (linkingEventId.value === ev.id) removeExecutingUsers(ev, [user])
        else linkingEventId.value = ev.id
        return
    }
    if (e.shiftKey) {
        pendingMove = {
            originX: e.clientX,
            originY: e.clientY,
            drag: { mode: 'crew', originalEvent: ev, fromUserId: user.id, add: [], remove: [] },
        }
        e.preventDefault()
        return
    }
    const info = cellInfoFromPoint(e.clientX, e.clientY)
    if (!info) return
    const startMin = minutesFromDayStart(ev.start)
    pendingMove = {
        originX: e.clientX,
        originY: e.clientY,
        drag: {
            mode: 'move',
            eventId: ev.id,
            originalEvent: ev,
            cursorOffsetMinutes: info.minutes - startMin,
            durationMinutes: (ev.end - ev.start) / 60000,
            previewStart: new Date(ev.start),
            previewEnd: new Date(ev.end),
            previewUserId: user.id,
            fromUserId: user.id,
            ghostRect: null,
        },
    }
    e.preventDefault()
    e.stopPropagation()
}

function onResizePointerDown(e, ev, user, edge) {
    if (e.button !== 0) return
    if (!ev.can_update) return
    drag.value = {
        mode: 'resize',
        edge,
        eventId: ev.id,
        originalEvent: ev,
        previewStart: new Date(ev.start),
        previewEnd: new Date(ev.end),
        previewUserId: user.id,
    }
    updateGhost(e.clientX, e.clientY)
    e.preventDefault()
    e.stopPropagation()
}

function dateFromDayIsoAndMinutes(dayIso, minutes) {
    return dayjs(dayIso)
        .startOf('day')
        .add(dayStartHour.value * 60 + minutes, 'minute')
        .toDate()
}

function onWindowPointerMove(e) {
    if (pendingMove) {
        const dx = Math.abs(e.clientX - pendingMove.originX)
        const dy = Math.abs(e.clientY - pendingMove.originY)
        if (dx < MOVE_THRESHOLD_PX && dy < MOVE_THRESHOLD_PX) return
        drag.value = pendingMove.drag
        pendingMove = null
        if (drag.value.mode === 'move' && canPaste('event', 'planner')) offerToTray('event', [drag.value.eventId])
    }
    if (!drag.value.mode) return
    if (drag.value.mode === 'crew') {
        updateCrewGhost(e.clientX, e.clientY)
        return
    }
    if (drag.value.mode === 'select') {
        const info = cellInfoFromPoint(e.clientX, e.clientY)
        if (!info) return
        if (info.userId !== selectRect.value.userId || info.dayIso !== selectRect.value.dayIso) return
        selectRect.value.dragged = true
        const rawEnd = snapMinutes(info.minutes)
        const start = selectRect.value.startMinutes
        const end = Math.max(start + slotMinutes.value, rawEnd)
        selectRect.value.endMinutes = end
        selectRect.value.left = (Math.min(start, end) / info.totalMin) * 100
        selectRect.value.width = (Math.abs(end - start) / info.totalMin) * 100
        return
    }
    if (drag.value.mode === 'move' || drag.value.mode === 'resize') {
        updateGhost(e.clientX, e.clientY)
    }
}

function updateGhost(clientX, clientY) {
    const info = cellInfoFromPoint(clientX, clientY)
    if (!info) {
        dragGhost.value = null
        return
    }
    const ev = drag.value.originalEvent
    let previewStart, previewEnd, previewUserId, dayIso = info.dayIso

    if (drag.value.mode === 'move') {
        const rawStartMin = snapMinutes(info.minutes - drag.value.cursorOffsetMinutes)
        const totalMin = info.totalMin
        const dur = drag.value.durationMinutes
        const startMin = Math.max(0, Math.min(totalMin - dur, rawStartMin))
        previewStart = dateFromDayIsoAndMinutes(info.dayIso, startMin)
        previewEnd = new Date(previewStart.getTime() + dur * 60000)
        previewUserId = landingLane(ev, drag.value.fromUserId, info.userId)
    } else {
        const minutes = snapMinutes(info.minutes)
        if (drag.value.edge === 'start') {
            previewEnd = new Date(ev.end)
            const newStart = dateFromDayIsoAndMinutes(formatLocalDateAsISO(ev.start), minutes)
            previewStart = newStart < previewEnd ? newStart : new Date(previewEnd.getTime() - slotMinutes.value * 60000)
        } else {
            previewStart = new Date(ev.start)
            const newEnd = dateFromDayIsoAndMinutes(formatLocalDateAsISO(ev.start), minutes)
            previewEnd = newEnd > previewStart ? newEnd : new Date(previewStart.getTime() + slotMinutes.value * 60000)
        }
        previewUserId = drag.value.previewUserId
        dayIso = formatLocalDateAsISO(ev.start)
    }

    drag.value.previewStart = previewStart
    drag.value.previewEnd = previewEnd
    drag.value.previewUserId = previewUserId
    drag.value.previewDayIso = dayIso

    const targetUser = props.plannableUsers.find(u => u.id === previewUserId)
    const startMin = minutesFromDayStart(previewStart)
    const style = ghostStyle({
        topUserId: previewUserId,
        dayIso,
        startMin,
        endMin: startMin + (previewEnd - previewStart) / 60000,
        color: ev.color || '#3b82f6',
    })
    dragGhost.value = style && {
        title: ev.title,
        start: previewStart,
        end: previewEnd,
        caption: (drag.value.mode === 'move' && targetUser && targetUser.id !== drag.value.fromUserId) ? '→ ' + targetUser.name : null,
        style,
    }
}

/**
 * Where a floating preview goes: from startMin to endMin on one day, cut off
 * at the visible hours, over the lane of one monteur or down to another's.
 */
function ghostStyle({ topUserId, bottomUserId = topUserId, dayIso, startMin, endMin, color }) {
    const topCell = document.querySelector(`[data-user-id="${topUserId}"][data-day-iso="${dayIso}"]`)
    const bottomCell = document.querySelector(`[data-user-id="${bottomUserId}"][data-day-iso="${dayIso}"]`)
    if (!topCell || !bottomCell || !bodyRef.value) return null
    const topRect = topCell.getBoundingClientRect()
    const bodyRect = bodyRef.value.getBoundingClientRect()
    const totalMin = gridMinutes.value
    const fromMin = Math.max(0, startMin)
    const toMin = Math.min(totalMin, endMin)
    const topPad = paddingYFor(topUserId)
    return {
        left: (topRect.left - bodyRect.left) + (fromMin / totalMin) * topRect.width + 'px',
        top: (topRect.top - bodyRect.top + topPad) + 'px',
        width: Math.max(40, ((toMin - fromMin) / totalMin) * topRect.width) + 'px',
        height: (bottomCell.getBoundingClientRect().bottom - topRect.top - topPad - paddingYFor(bottomUserId)) + 'px',
        borderColor: color,
        color,
    }
}

/**
 * Shift + dragging an afspraak up or down stretches it over the lanes it is
 * pulled across: everyone in those lanes who is not on it yet comes along.
 * Picked up in the top or bottom lane of its crew and pulled back towards the
 * others, the edge goes back with it: whoever is left behind comes off.
 */
function crewStretch(ev, users, fromIdx, toIdx) {
    const crewIdx = users.flatMap((u, i) => ev.executing_user_ids.includes(u.id) ? [i] : [])
    const firstIdx = crewIdx[0]
    const lastIdx = crewIdx[crewIdx.length - 1]
    if (crewIdx.length > 1 && fromIdx === lastIdx && toIdx < fromIdx) {
        const edgeIdx = Math.max(toIdx, firstIdx)
        return { add: [], remove: crewIdx.filter(i => i > edgeIdx).map(i => users[i]), topIdx: firstIdx, bottomIdx: edgeIdx }
    }
    if (crewIdx.length > 1 && fromIdx === firstIdx && toIdx > fromIdx) {
        const edgeIdx = Math.min(toIdx, lastIdx)
        return { add: [], remove: crewIdx.filter(i => i < edgeIdx).map(i => users[i]), topIdx: edgeIdx, bottomIdx: lastIdx }
    }
    const topIdx = Math.min(fromIdx, toIdx)
    const bottomIdx = Math.max(fromIdx, toIdx)
    const add = users.slice(topIdx, bottomIdx + 1).filter(u => !ev.executing_user_ids.includes(u.id))
    return { add, remove: [], topIdx, bottomIdx }
}

function updateCrewGhost(clientX, clientY) {
    const info = cellInfoFromPoint(clientX, clientY)
    if (!info) return
    const ev = drag.value.originalEvent
    const users = visibleUsers.value
    const fromIdx = users.findIndex(u => u.id === drag.value.fromUserId)
    const toIdx = users.findIndex(u => u.id === info.userId)
    if (fromIdx === -1 || toIdx === -1) return
    const { add, remove, topIdx, bottomIdx } = crewStretch(ev, users, fromIdx, toIdx)
    drag.value.add = add
    drag.value.remove = remove
    if (!add.length && !remove.length) {
        dragGhost.value = null
        return
    }
    const style = ghostStyle({
        topUserId: users[topIdx].id,
        bottomUserId: users[bottomIdx].id,
        dayIso: formatLocalDateAsISO(ev.start),
        startMin: minutesFromDayStart(ev.start),
        endMin: minutesFromDayStart(ev.end),
        color: ev.color || '#3b82f6',
    })
    dragGhost.value = style && {
        title: ev.title,
        start: ev.start,
        end: ev.end,
        caption: add.length ? '+ ' + namesOf(add) : '− ' + namesOf(remove),
        style,
    }
}

/**
 * An afspraak dragged off the grid onto the bakje goes on it instead of moving.
 * The bakje lies over the page, outside the grid, so the pointer is followed
 * there on the window: the grid's own handlers never hear it.
 */
function onPointerMoveOutside(e) {
    if (drag.value.mode === 'move' && offeredOver(e.clientX, e.clientY)) dragGhost.value = null
}

/**
 * Let go on the planner, the planner has already ended the drag by the time the
 * window hears it. Anything still held was let go elsewhere: an afspraak over
 * the bakje goes on it, and every other drag is dropped, or it would land at
 * the next click on the planner.
 */
function onPointerUpOutside() {
    pendingMove = null
    if (!drag.value.mode) return
    if (drag.value.mode === 'move') settleOffer()
    dragGhost.value = null
    selectRect.value = null
    drag.value = { eventId: null, mode: null }
    suppressClickUntil = Date.now() + 300
}

watch(() => drag.value.mode, (mode) => {
    if (mode !== 'move') withdrawOffer()
})

async function onWindowPointerUp() {
    pendingMove = null
    if (!drag.value.mode) return
    const mode = drag.value.mode
    if (mode === 'overlap-pick') {
        const { userId, eventIds } = drag.value
        drag.value = { eventId: null, mode: null }
        overlapPick.value = { open: true, userId, eventIds }
        return
    }
    if (mode === 'crew') {
        const { originalEvent: ev, add, remove } = drag.value
        dragGhost.value = null
        drag.value = { eventId: null, mode: null }
        suppressClickUntil = Date.now() + 300
        if (add.length) addExecutingUsers(ev, add)
        if (remove.length) removeExecutingUsers(ev, remove)
        return
    }
    if (mode === 'select') {
        const sel = selectRect.value
        selectRect.value = null
        drag.value = { eventId: null, mode: null }
        if (!sel) return
        const startMin = Math.min(sel.startMinutes, sel.endMinutes)
        const endMin = sel.dragged
            ? Math.max(sel.startMinutes, sel.endMinutes)
            : startMin + plannerMinutes.value
        const start = dateFromDayIsoAndMinutes(sel.dayIso, startMin)
        const end = dateFromDayIsoAndMinutes(sel.dayIso, endMin)
        if (isBlockedAtTime(sel.userId, sel.dayIso, startMin, endMin)) {
            if (props.allowOverrideUnavailability) {
                const blockedUsers = getBlockedUsers(sel.userId, sel.dayIso, startMin, endMin)
                requestOverride(blockedUsers, () => openCreate({ start, end, userId: sel.userId }))
            }
            return
        }
        openCreate({ start, end, userId: sel.userId })
        return
    }
    if (mode === 'move' || mode === 'resize') {
        const ev = drag.value.originalEvent
        const previewStart = drag.value.previewStart
        const previewEnd = drag.value.previewEnd
        const previewUserId = drag.value.previewUserId
        const previewDayIso = drag.value.previewDayIso
        const movedTime = previewStart.getTime() !== ev.start.getTime() ||
            previewEnd.getTime() !== ev.end.getTime()
        const crewIds = mode === 'move' ? crewAfterSwap(ev, drag.value.fromUserId, previewUserId) : null
        dragGhost.value = null
        drag.value = { eventId: null, mode: null }
        if (movedTime || crewIds) {
            suppressClickUntil = Date.now() + 300
            if (previewDayIso && isBlockedAtTime(previewUserId, previewDayIso, minutesFromDayStart(previewStart), minutesFromDayStart(previewEnd))) {
                if (props.allowOverrideUnavailability) {
                    const blockedUsers = getBlockedUsers(previewUserId, previewDayIso, minutesFromDayStart(previewStart), minutesFromDayStart(previewEnd))
                    requestOverride(blockedUsers, () => persistEventChange(ev, previewStart, previewEnd, crewIds))
                }
                return
            }
            await persistEventChange(ev, previewStart, previewEnd, crewIds)
        }
    }
}

const overlapPickEvents = computed(() =>
    overlapPick.value.eventIds
        .map(id => events.value.find(ev => ev.id === id))
        .filter(Boolean)
)

function closeOverlapPick() {
    overlapPick.value = { open: false, userId: null, eventIds: [] }
}

function onOverlapPicked(ev) {
    closeOverlapPick()
    handleEventClick(ev)
}

function handleEventClick(ev) {
    if (Date.now() < suppressClickUntil) return
    if (!hasPermission('event.create')) return
    if (!ev.can_update) return
    openEdit(ev)
}

async function onEventContextMenu(e, ev, executionItems) {
    if (linkingEventId.value) return
    const standardEmails = ev.can_send_standard_email ? await menuStandardEmails(ev.id) : []
    drag.value = { eventId: null, mode: null }
    dragGhost.value = null
    injectTypeColorStyles()
    const items = []
    if (ev.can_update) {
        items.push({
            label: 'Wijzig type',
            children: props.eventTypes.map(t => ({
                label: ev.event_type_id === t.id ? `${t.name}  ✓` : t.name,
                customClass: 'planner-cm-type-' + t.id,
                onClick: () => changeEventType(ev, t),
            })),
        })
        items.push({
            label: `Monteurs (${ev.executing_user_ids.length})`,
            children: props.plannableUsers.map(u => {
                const assigned = ev.executing_user_ids.includes(u.id)
                const isLast = assigned && ev.executing_user_ids.length === 1
                return {
                    label: assigned ? `${u.name}  ✓` : u.name,
                    disabled: isLast,
                    onClick: () => toggleExecutingUser(ev, u),
                }
            }),
        })
        items.push({ label: 'Bewerken…', onClick: () => openEdit(ev) })
        if (canPaste('event', 'planner')) {
            items.push({
                label: 'Op het bakje',
                onClick: () => placeOnTray('event', [ev.id], document.querySelector(`[data-event-id="${ev.id}"]`)),
            })
        }
        items.push({
            label: ev.is_preliminary ? 'Markeer als definitief' : 'Markeer als voorlopig',
            divided: true,
            onClick: () => togglePreliminary(ev),
        })
    }
    items.push(...executionItems.map((item, index) => ({ ...item, divided: index === executionItems.length - 1 })))
    if (hasPermission('event.create')) {
        items.push({
            label: 'Kopiëren',
            children: [
                { label: 'Naar morgen', onClick: () => copyEvent(ev, [1]) },
                { label: 'Rest van de week', onClick: () => copyEvent(ev, restOfWeekOffsets(ev)) },
                { label: 'Naar volgende week', onClick: () => copyEvent(ev, [7]) },
                { label: 'Naar datum…', onClick: () => openCopyToDate(ev) },
            ],
        })
    }
    if (ev.eventable_id) {
        items.push({
            label: `Open werkbon #${ev.eventable_id}`,
            divided: items.length > 0,
            onClick: () => router.visit(`/serviceorders/${ev.eventable_id}`),
        })
    }
    if (standardEmails.length > 0) {
        items.push({
            label: 'Verstuur e-mail',
            children: standardEmails.map(standardEmail => ({
                label: standardEmail.name,
                onClick: () => sendStandardEmailFromMenu(ev, standardEmail),
            })),
        })
    }
    if (ev.customer_id && hasPermission('customer.read')) {
        items.push({
            label: `Open klant${ev.customer_name ? ` — ${ev.customer_name}` : ''}`,
            onClick: () => router.visit(`/customers/${ev.customer_id}`),
        })
    }
    if (ev.can_delete) {
        items.push({ label: 'Verwijderen', divided: items.length > 0, onClick: () => deleteEvent(ev) })
    }
    showContextMenu({
        x: e.clientX,
        y: e.clientY,
        items,
    })
}

let typeStyleEl = null
function injectTypeColorStyles() {
    if (typeStyleEl) return
    typeStyleEl = document.createElement('style')
    typeStyleEl.textContent = props.eventTypes.map(t =>
        `.mx-context-menu-item.planner-cm-type-${t.id} .label::before { content: "● "; color: ${t.color || '#3b82f6'}; font-weight: 700; }`
    ).join('\n')
    document.head.appendChild(typeStyleEl)
}

function toggleExecutingUser(ev, user) {
    return ev.executing_user_ids.includes(user.id)
        ? removeExecutingUsers(ev, [user])
        : addExecutingUsers(ev, [user])
}

function addExecutingUsers(ev, users) {
    const dayIso = formatLocalDateAsISO(ev.start)
    const startMin = minutesFromDayStart(ev.start)
    const endMin = minutesFromDayStart(ev.end)
    const blockedUsers = users.flatMap(u => getBlockedUsers(u.id, dayIso, startMin, endMin))
    const add = () => saveCrew(ev, [...ev.executing_users, ...users.map(crewMemberOf)], namesOf(users) + ' toegevoegd aan afspraak')
    if (!blockedUsers.length) return add()
    if (props.allowOverrideUnavailability) requestOverride(blockedUsers, add)
}

function removeExecutingUsers(ev, users) {
    const ids = users.map(u => u.id)
    const crew = ev.executing_users.filter(u => !ids.includes(u.id))
    if (!crew.length) {
        page.props.flash.error = 'De laatste monteur kan niet van de afspraak af'
        return
    }
    return saveCrew(ev, crew, namesOf(users) + ' verwijderd van afspraak')
}

function namesOf(users) {
    return users.map(u => u.name).join(', ')
}

async function saveCrew(ev, crew, successMessage) {
    const original = {
        ids: [...ev.executing_user_ids],
        users: [...ev.executing_users],
    }
    const next_ids = crew.map(u => u.id)
    ev.executing_user_ids = next_ids
    ev.executing_users = crew
    try {
        await axios.get('/sanctum/csrf-cookie')
        const r = await sendCheckingCollisions(
            extra => axios.put(`/api/events/${ev.id}`, { executing_user_ids: next_ids, ...extra }),
            'Toch toevoegen',
        )
        if (r.status !== 200) throw new Error('bad response')
        takeSaved(ev, r.data)
        page.props.flash.success = successMessage
    } catch (e) {
        ev.executing_user_ids = original.ids
        ev.executing_users = original.users
        if (isCollisionDeclined(e)) return
        console.error('Failed to update executing users', e)
        page.props.flash.error = e.response?.data?.message || 'Kon monteurs niet bijwerken'
    }
}

async function togglePreliminary(ev) {
    const original = ev.is_preliminary
    ev.is_preliminary = !original
    try {
        await axios.get('/sanctum/csrf-cookie')
        const r = await axios.put(`/api/events/${ev.id}`, { is_preliminary: ev.is_preliminary })
        if (r.status !== 200) throw new Error('bad response')
        page.props.flash.success = ev.is_preliminary ? 'Afspraak gemarkeerd als voorlopig' : 'Afspraak gemarkeerd als definitief'
    } catch (e) {
        console.error('Failed to toggle preliminary', e)
        ev.is_preliminary = original
        page.props.flash.error = e.response?.data?.message || 'Kon voorlopig-status niet wijzigen'
    }
}

async function changeEventType(ev, type) {
    const original = { event_type_id: ev.event_type_id, title: ev.title, color: ev.color }
    ev.event_type_id = type.id
    ev.title = type.name
    ev.color = type.color || ev.color
    try {
        await axios.get('/sanctum/csrf-cookie')
        const r = await axios.put(`/api/events/${ev.id}`, { event_type_id: type.id })
        if (r.status !== 200) throw new Error('bad response')
        page.props.flash.success = `Afspraaktype gewijzigd naar "${type.name}"`
    } catch (e) {
        console.error('Failed to change event type', e)
        ev.event_type_id = original.event_type_id
        ev.title = original.title
        ev.color = original.color
        page.props.flash.error = e.response?.data?.message || 'Kon afspraaktype niet wijzigen'
    }
}

let standardEmailsForMenu = null

/** The standard e-mails, fetched on the first right-click and kept for the planner's lifetime. */
async function menuStandardEmails(eventId) {
    if (standardEmailsForMenu) return standardEmailsForMenu
    try {
        const { data } = await axios.get(`/api/events/${eventId}/standard-emails`)
        standardEmailsForMenu = data
    } catch {
        return []
    }
    return standardEmailsForMenu
}

/** How it goes out is what its "Handmatig gekozen" trigger says; without one it opens to edit first. */
function sendStandardEmailFromMenu(ev, standardEmail) {
    if (standardEmail.manual_trigger_type === 'background') {
        sendStandardEmailDirect(ev.id, standardEmail.id, 'manual')
        return
    }
    openStandardEmailPreview(ev.id, standardEmail.id, {
        trigger: 'manual',
        editable: standardEmail.manual_trigger_type !== 'confirm',
    })
}

async function deleteEvent(ev) {
    if (!confirm(`Weet je zeker dat je afspraak #${ev.id} wilt verwijderen?`)) return
    try {
        await axios.get('/sanctum/csrf-cookie')
        const r = await axios.delete(`/api/events/${ev.id}`)
        if (r.status !== 200) throw new Error('bad response')
        events.value = events.value.filter(x => x.id !== ev.id)
        if (ev.eventable_id && ev.eventable_type === '\\App\\Models\\ServiceOrder') {
            emit('service-order-unplanned', ev.eventable_id)
        }
        page.props.flash.success = 'Afspraak verwijderd'
        if (Array.isArray(r.data?.pending_standard_emails) && r.data.pending_standard_emails.length > 0) {
            pendingStandardEmailQueue.value = r.data.pending_standard_emails.map((item) => ({ ...item, eventId: ev.id }))
            processNextPendingStandardEmail()
        }
    } catch (e) {
        console.error('Failed to delete event', e)
        page.props.flash.error = e.response?.data?.message || 'Kon afspraak niet verwijderen'
    }
}

async function processNextPendingStandardEmail() {
    if (pendingStandardEmailQueue.value.length === 0) return
    const next = pendingStandardEmailQueue.value.shift()
    await openStandardEmailPreview(next.eventId, next.standard_email_id, {
        trigger: next.trigger,
        editable: next.trigger_type === 'allowedit',
    })
}

function onPendingStandardEmailSent() {
    if (pendingStandardEmailQueue.value.length > 0) {
        processNextPendingStandardEmail()
    }
}

function restOfWeekOffsets(ev) {
    const dow = new Date(ev.start).getDay() // 0=Sun … 6=Sat
    const offsets = []
    for (let d = 1; dow + d <= 5; d++) {
        offsets.push(d)
    }
    return offsets
}

async function copyEvent(ev, offsets) {
    if (offsets.length === 0) {
        page.props.flash.error = 'Geen werkdagen meer om naar te kopiëren deze week.'
        return
    }
    try {
        await axios.get('/sanctum/csrf-cookie')
        const r = await sendCheckingCollisions(
            extra => axios.post(`/api/events/${ev.id}/copy`, { offsets, ...extra }),
            'Toch kopiëren',
        )
        if (r.status !== 201) throw new Error('bad response')
        onEventsCopied(r.data)
    } catch (e) {
        if (isCollisionDeclined(e)) return
        console.error('Failed to copy event', e)
        page.props.flash.error = e.response?.data?.message || 'Kon afspraak niet kopiëren'
    }
}

const copyToDate = ref({ open: false, event: null })

function openCopyToDate(ev) {
    copyToDate.value = { open: true, event: ev }
}

function onEventsCopied(copies) {
    fetchEvents()
    const n = copies.length
    page.props.flash.success = `${n} afspraak${n !== 1 ? 'en' : ''} gekopieerd`
}

const LAST_MINUTE_OF_DAY = 1439

function minutesOfTimeString(hhmm) {
    const [h, m] = hhmm.slice(0, 5).split(':').map(Number)
    return h * 60 + m
}

function timeStringOf(minutes) {
    return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`
}

/**
 * Shifts a diverging window as MoveAppointmentAction does: past midnight it
 * stops at the edge of the day with its length intact, so the end never comes
 * before the start.
 */
function shiftTimeWindow(startHhmm, endHhmm, deltaMin) {
    const startMin = minutesOfTimeString(startHhmm)
    const endMin = minutesOfTimeString(endHhmm)
    const delta = Math.max(-startMin, Math.min(deltaMin, LAST_MINUTE_OF_DAY - endMin))
    return [timeStringOf(startMin + delta), timeStringOf(endMin + delta)]
}

/** The diverging times of whoever on the crew has them, as the server takes them. */
function divergingTimesOf(ev) {
    return Object.fromEntries(ev.executing_users
        .filter(u => u.has_diverging_times && u.diverging_start && u.diverging_end)
        .map(u => [u.id, { has_diverging_times: true, diverging_start: u.diverging_start.slice(0, 5), diverging_end: u.diverging_end.slice(0, 5) }]))
}

/**
 * The lane a moved afspraak lands in. Dropped in the lane of someone already
 * on it, it only moves in time and stays in the lane it was picked up from.
 */
function landingLane(ev, fromUserId, laneUserId) {
    return laneUserId !== fromUserId && ev.executing_user_ids.includes(laneUserId) ? fromUserId : laneUserId
}

/**
 * The crew after the part picked up from one monteur's lane is dropped in
 * another's: that monteur takes the place, everyone else stays on.
 */
function crewAfterSwap(ev, fromUserId, toUserId) {
    return toUserId === fromUserId ? null : ev.executing_user_ids.map(id => id === fromUserId ? toUserId : id)
}

function crewMemberOf(user) {
    return { id: user.id, name: user.name, avatar: user.avatar }
}

/**
 * A change of times alone is a move the server makes whole: whoever has
 * diverging times shifts along there, and the answer says where they ended
 * up. Until it comes they are shifted here by the same wall-clock amount, so
 * a move across a clock change keeps 10:00 at 10:00 as the server does.
 * A move that also changes the crew is no plain move to the server, so then
 * the times shifted here are sent along.
 */
async function persistEventChange(ev, newStart, newEnd, crewIds) {
    const isMove = newStart.getTime() !== ev.start.getTime()
        && newStart.getTime() - ev.start.getTime() === newEnd.getTime() - ev.end.getTime()
    const wallClockDelta = isMove
        ? (newStart.getHours() * 60 + newStart.getMinutes()) - (ev.start.getHours() * 60 + ev.start.getMinutes())
        : 0
    const original = {
        start: ev.start,
        end: ev.end,
        executing_user_ids: [...ev.executing_user_ids],
        executing_users: [...ev.executing_users],
        diverging: ev.executing_users.map(u => ({ id: u.id, diverging_start: u.diverging_start, diverging_end: u.diverging_end })),
    }
    ev.start = newStart
    ev.end = newEnd

    if (wallClockDelta !== 0) {
        ev.executing_users.forEach(u => {
            if (!u.has_diverging_times || !u.diverging_start || !u.diverging_end) return
            const [shiftedStart, shiftedEnd] = shiftTimeWindow(u.diverging_start, u.diverging_end, wallClockDelta)
            u.diverging_start = shiftedStart
            u.diverging_end = shiftedEnd
        })
    }

    if (crewIds) {
        ev.executing_user_ids = crewIds
        ev.executing_users = crewIds.map(id => ev.executing_users.find(u => u.id === id)
            ?? crewMemberOf(props.plannableUsers.find(u => u.id === id)))
    }
    try {
        const payload = {
            start: formatUtcDatetime(newStart).slice(0, 16),
            end: formatUtcDatetime(newEnd).slice(0, 16),
        }
        if (crewIds) {
            payload.executing_user_ids = crewIds
            if (wallClockDelta !== 0) payload.executing_user_diverging_times = divergingTimesOf(ev)
        }
        await axios.get('/sanctum/csrf-cookie')
        const response = await sendCheckingCollisions(
            extra => axios.put(`/api/events/${ev.id}`, { ...payload, ...extra }),
            'Toch verplaatsen',
        )
        if (response.status !== 200) throw new Error('bad response')
        takeSaved(ev, response.data)
        page.props.flash.success = crewIds
            ? 'Afspraak verplaatst naar andere monteur'
            : 'Afspraak bijgewerkt'
    } catch (e) {
        const declined = isCollisionDeclined(e)
        if (!declined) console.error('Failed to update event', e)
        ev.start = original.start
        ev.end = original.end
        ev.executing_user_ids = original.executing_user_ids
        ev.executing_users = original.executing_users
        original.diverging.forEach(({ id, diverging_start, diverging_end }) => {
            const u = ev.executing_users.find(u => u.id === id)
            if (u) { u.diverging_start = diverging_start; u.diverging_end = diverging_end }
        })
        if (declined) return
        page.props.flash.error = e.response?.data?.message || 'Kon afspraak niet bijwerken'
        fetchEvents()
    }
}

const plannerMinutes = ref(props.defaultPlannerMinutes)

const highlightGaps = ref(false)
const gapMinutesInput = ref(null)

const gapMinimumMinutes = computed(() =>
    typeof gapMinutesInput.value === 'number' && gapMinutesInput.value > 0
        ? gapMinutesInput.value
        : plannerMinutes.value
)

// One pass per week rather than one per lane cell: the grid asks per monteur per day on every render.
const gapSegmentsByLane = computed(() => {
    const byLane = new Map()
    if (!highlightGaps.value) return byLane
    const dayStartMin = dayStartHour.value * 60
    const totalMin = gridMinutes.value
    for (const day of weekDays.value) {
        for (const user of visibleUsers.value) {
            const segments = daySegmentsFor({
                events: events.value,
                plannableUsers: props.plannableUsers,
                userId: user.id,
                dayIso: day.iso,
                dayStartHour: dayStartHour.value,
                dayEndHour: dayEndHour.value,
                minSegmentMinutes: gapMinimumMinutes.value,
            })
            byLane.set(`${day.iso}|${user.id}`, segments
                .filter(segment => segment.kind === 'free')
                .map(segment => ({
                    left: ((segment.startMin - dayStartMin) / totalMin) * 100,
                    width: ((segment.endMin - segment.startMin) / totalMin) * 100,
                    label: formatDurationLabel(segment.endMin - segment.startMin),
                })))
        }
    }
    return byLane
})

function gapSegmentsFor(userId, dayIso) {
    return gapSegmentsByLane.value.get(`${dayIso}|${userId}`) ?? []
}
let lastSavedPlannerMinutes = props.defaultPlannerMinutes

const feedback = useEventFeedback()
const feedbackTitle = computed(() => feedback.activeEvent.value
    ? ('Terugkoppeling — ' + (feedback.activeEvent.value.name || ('#' + feedback.activeEvent.value.id)))
    : 'Terugkoppeling')
watch(feedback.changed, () => fetchEvents())

/** Snapped, day-clamped start minute for an incoming drop of the given duration. */
function dropStartMinutes(info, durationMin) {
    const snapped = snapMinutes(info.minutes)
    const maxStart = Math.max(0, info.totalMin - durationMin)
    return Math.max(0, Math.min(maxStart, snapped))
}

/** Werkbonnen from the list beside the planner, and whatever off the bakje can be planned. */
function acceptsDrag(e) {
    if (e.dataTransfer?.types?.includes('application/x-planner-payload')) return true
    return isTrayDrag(e) && canPaste(trayState.carrying?.kind, 'planner')
}

function onDragOver(e) {
    if (!acceptsDrag(e)) return
    dragPointerY = e.clientY
    startDragAutoScroll()
    const { minutes, title } = carriedOffTray(isTrayDrag(e) ? trayState.carrying?.itemIds : null, plannerMinutes.value)
    const info = cellInfoFromPoint(e.clientX, e.clientY)
    if (info) {
        const startMin = dropStartMinutes(info, minutes)
        if (isBlockedAtTime(info.userId, info.dayIso, startMin, startMin + minutes)) {
            if (!props.allowOverrideUnavailability) {
                e.dataTransfer.dropEffect = 'none'
                dragGhost.value = null
                return
            }
        }
    }
    e.dataTransfer.dropEffect = 'copy'
    updateExternalDropGhost(e.clientX, e.clientY, minutes, title)
}

function onGridDragLeave(e) {
    // Only clear when the cursor actually leaves the grid, not when crossing child cells.
    if (!e.currentTarget.contains(e.relatedTarget)) {
        dragGhost.value = null
        stopDragAutoScroll()
    }
}

// --- Auto-scroll while dragging a service order near the grid's top/bottom edge ---
// Native HTML5 drag suppresses the wheel, so we scroll the single grid container ourselves.
// A requestAnimationFrame loop recomputes speed from the latest cursor Y every frame, so the
// scroll stays smooth even though `dragover` fires irregularly, and keeps going while the cursor
// is held in the edge zone. It stops on leave/drop/dragend.
const AUTO_SCROLL_EDGE = 320 // px from an edge where auto-scroll kicks in (the deeper, the faster)
const AUTO_SCROLL_MAX_SPEED = 38 // px per frame right at the very edge
let dragPointerY = null
let autoScrollRaf = null

// Speed for a cursor `dist` px from an edge: 0 outside the zone, ramping to full at the edge with
// a steep ease-in (cubic) curve so the zone creeps slowly for fine control and the speed climbs
// dramatically as the cursor nears the very edge.
function edgeScrollSpeed(dist) {
    if (dist >= AUTO_SCROLL_EDGE) return 0
    const intensity = (AUTO_SCROLL_EDGE - dist) / AUTO_SCROLL_EDGE
    return AUTO_SCROLL_MAX_SPEED * intensity * intensity * intensity
}

function autoScrollStep() {
    const el = gridScrollRef.value
    if (!el || dragPointerY === null) {
        autoScrollRaf = null
        return
    }
    const rect = el.getBoundingClientRect()
    const vel = -edgeScrollSpeed(dragPointerY - rect.top) || edgeScrollSpeed(rect.bottom - dragPointerY)
    if (!vel) {
        autoScrollRaf = null
        return
    }
    el.scrollTop += vel
    autoScrollRaf = requestAnimationFrame(autoScrollStep)
}

function startDragAutoScroll() {
    if (autoScrollRaf === null) autoScrollRaf = requestAnimationFrame(autoScrollStep)
}

function stopDragAutoScroll() {
    dragPointerY = null
    if (autoScrollRaf !== null) {
        cancelAnimationFrame(autoScrollRaf)
        autoScrollRaf = null
    }
}

// Fires for any native drag end (drop, drop outside the grid, or Esc cancel) — clean up the
// floating preview and the auto-scroll loop so nothing stays stuck on the planner.
function onPlannerDragEnd() {
    stopDragAutoScroll()
    dragGhost.value = null
}

function updateExternalDropGhost(clientX, clientY, minutes, title) {
    const info = cellInfoFromPoint(clientX, clientY)
    if (!info || !bodyRef.value) {
        dragGhost.value = null
        return
    }
    const startMin = dropStartMinutes(info, minutes)
    const start = dateFromDayIsoAndMinutes(info.dayIso, startMin)
    const end = new Date(start.getTime() + minutes * 60000)
    const targetUser = props.plannableUsers.find(u => u.id === info.userId)
    const style = ghostStyle({ topUserId: info.userId, dayIso: info.dayIso, startMin, endMin: startMin + minutes, color: '#2563ff' })
    dragGhost.value = style && {
        title: title ?? `Nieuwe afspraak (${minutes} min)`,
        start,
        end,
        caption: targetUser ? '→ ' + targetUser.name : null,
        style,
    }
}

const draggingProjectOrder = ref(false)
const tourProjectDetailsId = ref(null)

watch(() => props.projects, forgetProjectOverviews)

/**
 * Het menu achter de rechtermuisknop op een projectbalk: het project of zijn klant
 * openen, en de status verzetten zonder de planner te verlaten. De ballon gaat
 * dicht, anders ligt hij over het menu.
 */
function onProjectContextMenu(e, project) {
    const items = [
        { label: `Project ${project.number ?? project.title}`, disabled: true },
        { label: 'Openen', onClick: () => router.visit(`/projects/${project.id}`) },
    ]
    if (project.customer && hasPermission('customer.read')) {
        items.push({
            label: `Open klant — ${project.customer.name}`,
            onClick: () => router.visit(`/customers/${project.customer.id}`),
        })
    }
    if (hasPermission('project.update') && props.projectStatuses.length) {
        items.push({
            label: 'Status',
            divided: true,
            children: props.projectStatuses.map(status => ({
                label: project.status === status.name ? `${status.name} ✓` : status.name,
                disabled: project.status === status.name,
                onClick: () => changeProjectStatus(project, status.name),
            })),
        })
    }
    hideAllPoppers()
    showContextMenu({ x: e.clientX, y: e.clientY, items })
}

/**
 * Een project dat afgerond of geannuleerd wordt verdwijnt uit de planner, en zijn
 * werkbonnen komen dan in de lijst met ongeplande werkbonnen; daarom komen die
 * allebei terug.
 */
function changeProjectStatus(project, status) {
    router.put(`/projects/${project.id}`, { status }, {
        preserveScroll: true,
        preserveState: true,
        only: ['projects', 'unplannedServiceOrders', 'flash'],
    })
}

function onProjectServiceOrderContextMenu(e, so) {
    const items = plannerServiceOrderMenu(so, (order) => emit('delete-service-order', order))
    if (!items.length) return

    e.preventDefault()
    hideAllPoppers()
    showContextMenu({ x: e.clientX, y: e.clientY, items })
}

function onProjectServiceOrderDragStart(e, so) {
    draggingProjectOrder.value = true
    setServiceOrderDragData(e, so)
    startFlyingDragImage(e)
}

/**
 * Where a drop lands on a technician's day, for how long, and what to do there:
 * at once when that time is free, or after a planner who may plan over someone's
 * absence has said so.
 */
function dropAt(e, user, day, duration, place) {
    const info = cellInfoFromPoint(e.clientX, e.clientY)
    if (!info) return
    const startMin = dropStartMinutes(info, duration)
    const start = dateFromDayIsoAndMinutes(day.iso, startMin)
    const end = new Date(start.getTime() + duration * 60000)
    const go = () => place(start, end)
    if (!isBlockedAtTime(user.id, day.iso, startMin, startMin + duration)) {
        go()
    } else if (props.allowOverrideUnavailability) {
        requestOverride(getBlockedUsers(user.id, day.iso, startMin, startMin + duration), go)
    }
}

function onExternalDrop(e, user, day) {
    dragGhost.value = null
    stopDragAutoScroll()
    if (isTrayDrag(e)) {
        dropFromTray(e, user, day)
        return
    }
    const raw = e.dataTransfer?.getData('application/x-planner-payload')
    if (!raw) return
    let payload
    try { payload = JSON.parse(raw) } catch { return }

    dropAt(e, user, day, payload.duration_minutes || plannerMinutes.value,
        (start, end) => createEventFromDrop({ start, end, userId: user.id, payload }))
}

/**
 * Something off the bakje on a technician's day. Which werkbon it goes on, or
 * whether an afspraak may land on another, is the bakje's question to ask; the
 * planner only says who, when and for how long.
 */
function dropFromTray(e, user, day) {
    const payload = readTrayDrag(e)
    endTrayDrag()
    if (!canPaste(payload?.kind, 'planner')) return

    const { minutes } = carriedOffTray(payload.item_ids, plannerMinutes.value)
    const target = (start, end) => plannerTarget(user.id, start, end, props.eventTypes[0]?.id)
    dropAt(e, user, day, minutes, (start, end) => pasteFromTray(payload.item_ids, target(start, end), (data) => {
        fetchEvents()
        data.created?.service_order_ids?.forEach(id => emit('service-order-planned', id))
    }))
}

async function createEventFromDrop({ start, end, userId, payload }) {
    if (!hasPermission('event.create')) {
        page.props.flash.error = 'Je hebt geen rechten om afspraken te maken'
        return
    }
    const eventTypeId = props.eventTypes[0]?.id
    if (!eventTypeId) {
        page.props.flash.error = 'Geen afspraaktype beschikbaar om in te plannen'
        return
    }
    const body = {
        event_type_id: eventTypeId,
        name: payload.name || '',
        description: payload.description || '',
        status: 'Gepland',
        start: formatUtcDatetime(start).slice(0, 16),
        end: formatUtcDatetime(end).slice(0, 16),
        eventable_type: payload.eventable_type || '\\App\\Models\\ServiceOrder',
        eventable_id: payload.eventable_id || null,
        executing_user_ids: [userId],
    }
    try {
        await axios.get('/sanctum/csrf-cookie')
        const r = await sendCheckingCollisions(extra => axios.post('/api/events', { ...body, ...extra }), 'Toch inplannen')
        if (r.status !== 201) throw new Error('bad response')
        page.props.flash.success = `Werkbon ingepland (${plannerMinutes.value} min)`
        if (body.eventable_id) emit('service-order-planned', body.eventable_id)
        fetchEvents()
    } catch (err) {
        if (isCollisionDeclined(err)) return
        console.error('Failed to create event from drop', err)
        page.props.flash.error = err.response?.data?.message || 'Kon werkbon niet inplannen'
    }
}

async function savePlannerMinutes() {
    try {
        await axios.get('/sanctum/csrf-cookie')
        await axios.put('/api/settings/defaultplannerminutes', { value: plannerMinutes.value })
        lastSavedPlannerMinutes = plannerMinutes.value
        page.props.flash.success = `Standaard planminuten opgeslagen (${plannerMinutes.value} min)`
    } catch (e) {
        console.error('Failed to save planner minutes', e)
        plannerMinutes.value = lastSavedPlannerMinutes
        page.props.flash.error = e.response?.data?.message || 'Kon standaard planminuten niet opslaan'
    }
}

let revertingLeadingColor = false

async function saveLeadingColor() {
    if (revertingLeadingColor) {
        revertingLeadingColor = false
        return
    }
    const value = leadingColorRole.value ? 'role' : 'event'
    try {
        await axios.get('/sanctum/csrf-cookie')
        await axios.put('/api/settings/planner_leading_color', { value })
        page.props.flash.success = value === 'role'
            ? 'Leidende kleur ingesteld op monteurrol'
            : 'Leidende kleur ingesteld op afspraaktype'
    } catch (e) {
        console.error('Failed to save leading color', e)
        revertingLeadingColor = true
        leadingColorRole.value = !leadingColorRole.value
        page.props.flash.error = e.response?.data?.message || 'Kon leidende kleur niet opslaan'
    }
}

function openCreate(initial) {
    editingExistingEvent.value = false
    modalInitial.value = {
        id: null,
        event_type_id: props.eventTypes[0]?.id || '',
        name: initial.name || '',
        description: initial.description || '',
        status: props.eventStatusses[0]?.name || 'Gepland',
        start: initial.start,
        end: initial.end,
        eventable_type: initial.eventable_type || '\\App\\Models\\ServiceOrder',
        eventable_id: initial.eventable_id || '',
        customer_id: initial.customer_id || null,
        executing_user_ids: [initial.userId],
    }
    modalOpen.value = true
}

function openEdit(ev) {
    editingExistingEvent.value = true
    modalInitial.value = {
        id: ev.id,
        event_type_id: ev.event_type_id,
        name: ev.name,
        description: ev.description,
        status: ev.status,
        start: ev.start,
        end: ev.end,
        eventable_type: ev.eventable_type,
        eventable_id: ev.eventable_id,
        customer_id: ev.customer_id,
        customer_name: ev.customer_name || null,
        location: ev.own_location || '',
        location_id: ev.location_id ?? null,
        inherited_location: ev.inherited_location || '',
        has_deviating_location: ev.has_deviating_location || false,
        executing_user_ids: [...ev.executing_user_ids],
        executing_users: [...(ev.executing_users || [])],
        can_delete: ev.can_delete === true,
        can_send_standard_email: ev.can_send_standard_email === true,
        is_preliminary: ev.is_preliminary || false,
        no_service_order: ev.no_service_order || false,
    }
    modalOpen.value = true
}

function closeModal() {
    modalOpen.value = false
    modalInitial.value = null
}

function onSaved(payload) {
    closeModal()
    fetchEvents()
    const pending = payload?.pendingStandardEmails
    if (payload?.eventId && Array.isArray(pending) && pending.length > 0) {
        pendingStandardEmailQueue.value = pending.map((item) => ({ ...item, eventId: payload.eventId }))
        processNextPendingStandardEmail()
    }
}

/**
 * Wat de rondleiding hier mag laten zien. Elke actie verandert alleen wat er op
 * het scherm staat en geeft terug hoe dat weer terug moet; plannen, kopiëren of
 * verslepen doet de rondleiding nooit echt.
 */
/** Negen uur vandaag in de rij van de eerste monteur: een uur breed, dus een plek waar je iets neerlegt. */
function todayCell() {
    const firstUser = visibleUsers.value[0]
    if (!firstUser || !gridScrollRef.value) return null
    const todayIso = formatLocalDateAsISO(new Date())
    const cell = gridScrollRef.value.querySelector(`[data-user-id="${firstUser.id}"][data-day-iso="${todayIso}"]`)
        ?? gridScrollRef.value.querySelector(`[data-user-id="${firstUser.id}"][data-day-iso]`)

    return nineOClock(cell)
}

function nineOClock(cell) {
    const hours = cell?.querySelector(':scope > .pointer-events-none')?.children

    return hours?.[Math.min(hours.length - 1, Math.max(0, 9 - dayStartHour.value))] ?? cell
}

/** Het uur in de rij van de eerste monteur recht onder een element: daar landt een werkbon die van een projectbalk wordt gesleept. */
function cellBelow(element) {
    const firstUser = visibleUsers.value[0]
    if (!element || !firstUser || !gridScrollRef.value) return null
    const x = element.getBoundingClientRect().left + 24
    const contains = (candidate) => {
        const box = candidate.getBoundingClientRect()

        return box.left <= x && x < box.right
    }
    const cell = [...gridScrollRef.value.querySelectorAll(`[data-user-id="${firstUser.id}"][data-day-iso]`)].find(contains)
    const hours = [...(cell?.querySelector(':scope > .pointer-events-none')?.children ?? [])]

    return hours.find(contains) ?? cell ?? null
}

/** De eerste projectbalk met werkbonnen eronder, samen met die werkbonnen: zo wijst de rondleiding nooit een werkbon van een ander project aan. */
function projectWithOrders() {
    const track = visibleTracks.value.find((candidate) => candidate.serviceOrders.length)
    if (!track || !gridScrollRef.value) return null
    const bar = gridScrollRef.value.querySelector(`[data-tour="planner.project"][data-tour-track="${track.id}"]`)
    const hanging = gridScrollRef.value.querySelector(`div[data-tour-track="${track.id}"]:not([data-tour])`)

    return bar ? { bar, orders: [...(hanging?.querySelectorAll('[data-tour="planner.project.order"]') ?? [])] } : null
}

function sharedAppointment() {
    if (!gridScrollRef.value) return null
    const frames = [...gridScrollRef.value.querySelectorAll('[data-tour="planner.shared"]')]
    if (!frames.length) return null
    const today = formatLocalDateAsISO(new Date())
    const todays = new Set(events.value.filter((ev) => formatLocalDateAsISO(ev.start) === today).map((ev) => String(ev.id)))
    const frame = frames.find((candidate) => todays.has(candidate.dataset.tourEvent)) ?? frames[0]
    const parts = [...gridScrollRef.value.querySelectorAll(`[data-planner-event][data-event-id="${frame.dataset.tourEvent}"]`)]

    return { frame, parts, locks: parts.flatMap((part) => [...part.querySelectorAll('[data-tour="planner.event.lock"]')]) }
}

function overlapLabel() {
    return findSpot('planner.overlap')?.nextElementSibling?.querySelector('span') ?? null
}

function overlapLaneOf(band) {
    const ids = band?.dataset.tourEvents
    if (!ids) return null
    for (const [key, lane] of laneOverlaps.value) {
        const found = lane.bands.find((candidate) => candidate.eventIds.join(',') === ids)
        if (found) return { userId: Number(key.slice(0, key.indexOf('-'))), eventIds: found.eventIds }
    }

    return null
}

useTour('planner', {
    goToToday: () => {
        const previous = weekStart.value
        const target = periodStartFor(new Date())
        if (dayjs(previous).isSame(target, 'day')) return null
        weekStart.value = target

        return () => { weekStart.value = previous }
    },
    showDayView: () => {
        if (plannerView.value === 'day') return null
        const previousWeek = weekStart.value
        const today = dayjs().startOf('day')
        const inView = !today.isBefore(dayjs(previousWeek)) && today.isBefore(dayjs(previousWeek).add(7, 'day'))
        setPlannerView('day')
        weekStart.value = inView ? today.toDate() : previousWeek

        return () => {
            setPlannerView('week')
            weekStart.value = previousWeek
        }
    },
    openSettings: () => {
        if (settingsOpen.value) return null
        settingsOpen.value = true

        return () => { settingsOpen.value = false }
    },
    showGaps: () => {
        if (highlightGaps.value) return null
        highlightGaps.value = true

        return () => { highlightGaps.value = false }
    },
    expandProjects: () => {
        const previous = allDayState.value
        if (!showProjects.value || previous === 'full') return null
        allDayState.value = 'full'

        return () => { allDayState.value = previous }
    },
    showProjectDetails: () => {
        const track = visibleTracks.value.find((candidate) => candidate.serviceOrders.length) ?? visibleTracks.value[0]
        if (!track) return null
        tourProjectDetailsId.value = track.id

        return () => { tourProjectDetailsId.value = null }
    },
    openNewAppointment: () => {
        const user = visibleUsers.value[0]
        if (modalOpen.value || !user || !hasPermission('event.create')) return null
        const start = dayjs().startOf('day').hour(Math.max(dayStartHour.value, 9)).toDate()
        openCreate({ start, end: dayjs(start).add(plannerMinutes.value, 'minute').toDate(), userId: user.id })

        return () => closeModal()
    },
    openExistingAppointment: () => {
        if (modalOpen.value || !hasPermission('event.create')) return null
        const today = formatLocalDateAsISO(new Date())
        const editable = events.value.filter(ev => ev.can_update)
        const event = editable.find((ev) => formatLocalDateAsISO(ev.start) === today) ?? editable[0]
        if (!event) return null
        openEdit(event)

        return () => closeModal()
    },
    openOverlapPick: () => {
        const lane = overlapLaneOf(findSpot('planner.overlap'))
        if (!lane || overlapPick.value.open) return null
        overlapPick.value = { open: true, userId: lane.userId, eventIds: lane.eventIds }

        return () => closeOverlapPick()
    },
    openMap: () => {
        if (!allPingsArray.value.length || mapModalOpen.value) return null
        mapModalOpen.value = true

        return () => { mapModalOpen.value = false }
    },
    showExampleLocations: () => {
        if (allPingsArray.value.length || !visibleUsers.value.length) return null
        examplePingsShown.value = examplePings(visibleUsers.value)

        return () => { examplePingsShown.value = null }
    },
    expandMiniMap: () => {
        const user = visibleUsers.value.find((candidate) => shownPings.value[candidate.id] && !collapsedUsers.value.has(candidate.id))
        if (!user || mapExpandedUsers.value.has(user.id)) return null
        toggleMapExpand(user.id)

        return () => {
            if (mapExpandedUsers.value.has(user.id)) toggleMapExpand(user.id)
        }
    },
    showExampleRoute: () => {
        const user = visibleUsers.value[0]
        if (hasRoutes() || !user) return null
        const todayIso = formatLocalDateAsISO(new Date())
        const day = weekDays.value.find((candidate) => candidate.iso === todayIso) ?? weekDays.value[0]

        return day ? showExampleRoute(exampleDayRoute(user, day.iso)) : null
    },
    openRouteTour: () => {
        requestTour(hasPermission('activitylist.read') ? 'activiteiten' : 'storingen', 'kaart')
    },
}, {
    spots: {
        'planner.cell': todayCell,
        'planner.project': () => projectWithOrders()?.bar ?? null,
        'planner.project.order': () => projectWithOrders()?.orders ?? [],
        'planner.project.cell': () => cellBelow(projectWithOrders()?.orders[0]),
        'planner.shared': () => sharedAppointment()?.frame ?? null,
        'planner.shared.parts': () => sharedAppointment()?.parts ?? [],
        'planner.shared.lock': () => sharedAppointment()?.locks ?? [],
        'planner.overlap.label': overlapLabel,
    },
})
</script>
