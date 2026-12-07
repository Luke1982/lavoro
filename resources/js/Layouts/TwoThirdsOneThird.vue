<template>
    <div class="grid grid-cols-12 gap-x-6">
        <div :class="['col-span-12', $slots.sidebar ? 'md:col-span-8' : '']">
            <div aria-hidden="true"></div>
            <div ref="main">
                <slot name="main"></slot>
            </div>
        </div>
        <div v-if="$slots.sidebar" class="col-span-12 md:col-span-4">
            <div aria-hidden="true"></div>
            <div ref="sidebar">
                <slot name="sidebar"></slot>
            </div>
        </div>
    </div>
</template>

<script setup>
import { useTemplateRef } from 'vue'
import { useStickyColumns } from '@/Composables/useStickyColumns.js'

useStickyColumns(useTemplateRef('main'), useTemplateRef('sidebar'))
</script>
