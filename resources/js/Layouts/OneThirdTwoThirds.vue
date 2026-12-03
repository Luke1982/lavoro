<template>
    <div class="grid grid-cols-12 gap-x-6">
        <div class="col-span-12 md:col-span-4">
            <div aria-hidden="true"></div>
            <div ref="narrow">
                <slot name="narrow"></slot>
            </div>
        </div>
        <div class="col-span-12 md:col-span-8 mt-5 md:mt-0">
            <div aria-hidden="true"></div>
            <div ref="wide">
                <slot name="wide"></slot>
            </div>
        </div>
    </div>
</template>

<script setup>
import { useTemplateRef } from 'vue'
import { useStickyColumns } from '@/Composables/useStickyColumns.js'

useStickyColumns(useTemplateRef('narrow'), useTemplateRef('wide'))
</script>
