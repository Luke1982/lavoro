<template>
    <div class="relative size-full rounded-2xl border-2 transition-[border-color,box-shadow,background-color] duration-300 motion-reduce:transition-none"
        :class="selected ? 'shadow-[0_0_0_3px_rgba(37,99,255,0.18)]' : ''"
        :style="{ borderColor: selected ? '#2563ff' : tint.border, backgroundColor: tint.background }">
        <div class="flex items-center gap-2.5 overflow-hidden whitespace-nowrap px-4 py-2.5 pr-6">
            <span class="truncate text-sm font-bold" :style="{ color: tint.text }">{{ data.name }}</span>
            <span class="rounded-full border border-slate-200 bg-white px-2.5 py-0.5 text-xs font-medium text-slate-700 transition-colors dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
                {{ summary ?? 'Nog geen afwijking' }}
            </span>
            <Transition enter-active-class="transition duration-200 motion-reduce:transition-none" enter-from-class="opacity-0 scale-90"
                leave-active-class="transition duration-150 motion-reduce:transition-none" leave-to-class="opacity-0 scale-90">
                <span v-if="editor.panel.value === 'trial' && failures" key="fail"
                    class="rounded-full bg-red-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                    {{ failures }} buiten
                </span>
            </Transition>
        </div>
        <Handle type="source" id="port" :position="Position.Right" :connectable="editor.canUpdate"
            class="!top-5 !size-5 !border-2 !border-white" :style="{ background: tint.text, boxShadow: `0 0 0 1px ${tint.text}` }"
            title="Sleep naar een andere groep om ze te vergelijken" />
        <button v-if="editor.canUpdate" type="button" aria-label="Groepgrootte aanpassen"
            class="nodrag absolute bottom-1 right-1 flex size-6 cursor-nwse-resize items-center justify-center text-slate-400 hover:text-slate-600"
            @pointerdown.stop.prevent="startResize">
            <svg viewBox="0 0 12 12" class="size-3" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path d="M11 4 4 11M11 8 8 11" stroke-linecap="round" />
            </svg>
        </button>
    </div>
</template>

<script setup>
import { computed, inject, onBeforeUnmount } from 'vue'
import { Handle, Position, useVueFlow } from '@vue-flow/core'
import { FAULT_EDITOR_KEY, GROUP_TINTS, setSummary } from './faultEditor'

/**
 * A fault group: a box the keurpunten are dragged into. Inside it they have the
 * group's fault and only that one. Its port compares it with another group.
 */
const props = defineProps({
    id: { type: String, required: true },
    data: { type: Object, required: true },
    selected: { type: Boolean, default: false },
})

const editor = inject(FAULT_EDITOR_KEY)
const { findNode, viewport } = useVueFlow()

const tint = computed(() => GROUP_TINTS[props.data.tint ?? 0] ?? GROUP_TINTS[0])
const summary = computed(() => setSummary(props.data, editor.groupUnit(props.id)))

const failures = computed(() => Object.values(editor.results.value?.checks ?? {})
    .filter(check => check.group?.key === props.id && check.status === 'fail').length)

const MIN_WIDTH = 200
const MIN_HEIGHT = 120

/** Stops listening to a resize under way, without finishing it: set while one is. */
let endResize = null

function startResize(event) {
    if (!findNode(props.id)) return
    const start = { x: event.clientX, y: event.clientY, width: props.data.width, height: props.data.height }

    const move = moveEvent => {
        const zoom = viewport.value.zoom || 1
        const width = Math.max(MIN_WIDTH, Math.round(start.width + (moveEvent.clientX - start.x) / zoom))
        const height = Math.max(MIN_HEIGHT, Math.round(start.height + (moveEvent.clientY - start.y) / zoom))
        editor.resizeGroup(props.id, width, height)
    }
    const end = () => {
        window.removeEventListener('pointermove', move)
        window.removeEventListener('pointerup', finish)
        endResize = null
    }
    const finish = () => {
        end()
        editor.groupResized(props.id)
    }

    endResize = end
    window.addEventListener('pointermove', move)
    window.addEventListener('pointerup', finish)
}

onBeforeUnmount(() => endResize?.())
</script>
