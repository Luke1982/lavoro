<template>
    <div data-spreadsheet-card :class="CARD">
        <div class="flex items-center gap-3">
            <span :class="[TILE, EMERALD]"><TableCellsIcon class="size-4 stroke-2" /></span>
            <div class="min-w-0 flex-1">
                <p class="truncate" :class="CARD_TITLE">{{ download.title }}</p>
                <p :class="META">{{ summary }}</p>
            </div>
            <ExcelExportButton :url="'/assistant/spreadsheets/' + download.spreadsheet"
                :params="{ columns: chosen, details: chosenDetails }" :disabled="!complete" class="shrink-0" />
        </div>

        <div v-if="sheets.length" class="mt-3 space-y-2">
            <div v-for="(sheet, index) in sheets" :key="index">
                <p class="mb-1 truncate" :class="META">
                    {{ sheets.length > 1 ? sheet.name + ' · ' + rowsText(sheet.rows) : 'Kolommen' }}
                </p>
                <AssistantColumnChips v-model="chosen[index]" :proposed="sheet.columns ?? []"
                    :offered="sheet.options ?? []" :max="MAX_COLUMNS" />
                <template v-if="sheet.details">
                    <p class="mb-1 mt-2 truncate" :class="META">{{ sheet.details.name }}</p>
                    <AssistantColumnChips v-model="chosenDetails[index]" :proposed="sheet.details.columns ?? []"
                        :offered="sheet.details.options ?? []" :max="MAX_COLUMNS" />
                </template>
                <p v-if="!sheetComplete(index)" class="mt-1.5 text-xs text-amber-700 dark:text-amber-300">
                    Kies minstens één kolom om te kunnen exporteren.
                </p>
                <p v-else-if="index === 0" class="mt-1.5 text-xs text-gray-400">
                    Klik op een kolom om hem weg te laten of toe te voegen; een kolom die je toevoegt komt achteraan.
                </p>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, reactive } from 'vue'
import { TableCellsIcon } from '@heroicons/vue/24/outline'
import ExcelExportButton from '@/Components/UI/ExcelExportButton.vue'
import AssistantColumnChips from '@/Components/Assistant/AssistantColumnChips.vue'
import { CARD, CARD_TITLE, EMERALD, META, TILE } from '@/Components/Assistant/assistantStyles.js'

/**
 * An Excel file the assistant offered, as a proposal: the columns it chose are
 * ticked, the others it can offer are one click away, and the file is made from
 * whatever is ticked at the moment of downloading, in the order shown. A sheet
 * with records under each row has a second row of columns for those.
 */
const props = defineProps({
    download: { type: Object, required: true },
})

/** As many as the server takes in one sheet (Columns::MAX). */
const MAX_COLUMNS = 30

const sheets = computed(() => props.download.sheets ?? [])

const fieldsOf = (columns) => (columns ?? []).map((column) => column.field)

const chosen = reactive(sheets.value.map((sheet) => fieldsOf(sheet.columns)))
const chosenDetails = reactive(sheets.value.map((sheet) => (sheet.details ? fieldsOf(sheet.details.columns) : [])))

const sheetComplete = (index) => chosen[index].length > 0 && (!sheets.value[index].details || chosenDetails[index].length > 0)

const complete = computed(() => chosen.length > 0 && sheets.value.every((sheet, index) => sheetComplete(index)))

const rowsText = (rows) => (rows === 1 ? '1 rij' : rows + ' rijen')

const summary = computed(() => {
    const rows = rowsText(props.download.rows) + ' · Excel'
    const tabs = sheets.value.reduce((total, sheet) => total + Math.max(sheet.tabs || 0, 1), 0)

    return tabs > 1 ? tabs + ' werkbladen · ' + rows : rows
})
</script>
