<template>
    <div v-if="blocks.length" v-auto-animate class="space-y-6">
        <section v-for="block in blocks" :key="block.key">
            <SectionHeader :icon="ICON_MAP[block.icon] ?? ICON_MAP.Layers" :title="block.title"
                :subtitle="block.subtitle" chapter="attributes" />
            <div v-auto-animate class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div v-for="field in block.fields" :key="field.key">
                    <div v-if="field.type === 'boolean'" class="flex items-center justify-between gap-3 py-1">
                        <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ field.label }}</span>
                        <SwitchComponent :model-value="values[block.key][field.key]" :disabled="!block.editable"
                            @update:model-value="value => save(block, field, value)" />
                    </div>
                    <EditableTextField v-else v-model="values[block.key][field.key]"
                        :type="field.type === 'select' ? 'combobox' : 'input'"
                        :input-type="field.type === 'date' ? 'date' : 'text'" :options="field.options"
                        :label="field.label" :placeholder="field.placeholder"
                        :clearable="field.type === 'date' && field.nullable" :disabled="!block.editable"
                        :error="errorsFor(block)[field.key]" @update="value => save(block, field, value)"
                        @revert="reset(block)" />
                    <p v-if="errorsFor(block)[field.key] && field.type === 'boolean'"
                        class="text-sm text-red-600 dark:text-red-400 mt-1">{{ errorsFor(block)[field.key] }}</p>
                    <p v-if="field.help" class="text-xs text-gray-500 dark:text-slate-400 mt-1">{{ field.help }}</p>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup>
import { reactive, watch } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import SectionHeader from '@/Components/UI/SectionHeader.vue'
import EditableTextField from '@/Components/UI/EditableTextField.vue'
import SwitchComponent from '@/Components/UI/SwitchComponent.vue'
import { ICON_MAP } from '@/Utilities/lucideIconMap.js'

/**
 * The blocks a branch module adds to a record's page (the moduleBlocks prop). Every
 * block is drawn the same way and saves one field at a time to its own url; which
 * module a block belongs to is none of this component's business.
 */
const props = defineProps({
    blocks: { type: Array, default: () => [] },
})

const page = usePage()
const values = reactive({})

function reset(block) {
    values[block.key] = Object.fromEntries(block.fields.map(field => [
        field.key,
        field.value === null && field.type !== 'select' ? '' : field.value,
    ]))
}

watch(() => props.blocks, (blocks) => blocks.forEach(reset), { immediate: true, deep: true })

function errorsFor(block) {
    return page.props.errors?.[block.key] ?? {}
}

function save(block, field, value) {
    if ((value ?? null) === (field.value ?? null)) return

    router.put(block.url, { [field.key]: value === '' ? null : value }, {
        preserveScroll: true,
        preserveState: true,
        errorBag: block.key,
        onError: () => {
            if (field.type === 'boolean') reset(block)
        },
    })
}
</script>
