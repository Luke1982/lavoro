<template>
    <div data-spreadsheet-card :class="CARD">
        <div class="flex items-center gap-3">
            <span :class="[TILE, EMERALD]"><TableCellsIcon class="size-4 stroke-2" /></span>
            <div class="min-w-0 flex-1">
                <p class="truncate" :class="CARD_TITLE">{{ download.title }}</p>
                <p :class="META">{{ summary }}</p>
            </div>
            <ExcelExportButton :url="'/assistant/spreadsheets/' + download.spreadsheet" :params="{ columns: chosen }"
                :disabled="!complete" class="shrink-0" />
        </div>

        <div v-if="sheets.length" class="mt-3 space-y-2">
            <div v-for="(sheet, index) in sheets" :key="index">
                <p class="mb-1 truncate" :class="META">
                    {{ sheets.length > 1 ? sheet.name + ' · ' + rowsText(sheet.rows) : 'Kolommen' }}
                </p>
                <div class="flex flex-wrap gap-1.5">
                    <button v-for="column in shown(index)" :key="column.field" type="button"
                        :aria-pressed="isChosen(index, column.field)"
                        :disabled="!isChosen(index, column.field) && chosen[index].length >= MAX_COLUMNS"
                        class="disabled:opacity-40" :class="isChosen(index, column.field) ? CHIP_ON : CHIP_OFF"
                        @click="toggle(index, column.field)">
                        {{ column.label }}
                    </button>
                    <button v-if="expanded[index] || hiddenCount(index) > 0" type="button" :aria-expanded="expanded[index]"
                        class="px-1 text-xs font-medium text-lavoro-blue hover:underline dark:text-blue-400"
                        @click="expanded[index] = !expanded[index]">
                        {{ expanded[index] ? 'Minder' : '+ ' + hiddenCount(index) + (hiddenCount(index) === 1 ? ' kolom' : ' kolommen') }}
                    </button>
                </div>
                <p v-if="!chosen[index].length" class="mt-1.5 text-xs text-amber-700 dark:text-amber-300">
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
import { CARD, CARD_TITLE, CHIP_OFF, CHIP_ON, EMERALD, META, TILE } from '@/Components/Assistant/assistantStyles.js'

/**
 * An Excel file the assistant offered, as a proposal: the columns it chose are
 * ticked, the others it can offer are one click away, and the file is made from
 * whatever is ticked at the moment of downloading, in the order shown.
 */
const props = defineProps({
    download: { type: Object, required: true },
})

/** As many as the server takes in one sheet (Columns::MAX). */
const MAX_COLUMNS = 30

const sheets = computed(() => props.download.sheets ?? [])

const chosen = reactive(sheets.value.map((sheet) => (sheet.columns ?? []).map((column) => column.field)))
const expanded = reactive(sheets.value.map(() => false))

const complete = computed(() => chosen.length > 0 && chosen.every((fields) => fields.length > 0))

const rowsText = (rows) => (rows === 1 ? '1 rij' : rows + ' rijen')

const summary = computed(() => {
    const rows = rowsText(props.download.rows) + ' · Excel'
    const tabs = sheets.value.reduce((total, sheet) => total + Math.max(sheet.tabs || 0, 1), 0)

    return tabs > 1 ? tabs + ' werkbladen · ' + rows : rows
})

const isChosen = (index, field) => chosen[index].includes(field)

const proposed = (index) => sheets.value[index].columns ?? []

const offered = (index) => sheets.value[index].options ?? []

/**
 * The ticked columns in the order the file will have them, then the proposed
 * ones taken off, so they can be put back, then the rest when opened.
 */
function shown(index) {
    const every = [...proposed(index), ...offered(index)]
    const ticked = chosen[index].map((field) => every.find((column) => column.field === field)).filter(Boolean)
    const unticked = (columns) => columns.filter((column) => !isChosen(index, column.field))

    return [...ticked, ...unticked(proposed(index)), ...(expanded[index] ? unticked(offered(index)) : [])]
}

const hiddenCount = (index) => offered(index).filter((column) => !isChosen(index, column.field)).length

function toggle(index, field) {
    const fields = chosen[index]
    const at = fields.indexOf(field)

    if (at === -1) {
        fields.push(field)
    } else {
        fields.splice(at, 1)
    }
}
</script>
