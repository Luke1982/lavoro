<template>
    <div>
        <div class="overflow-hidden transition-[max-height] duration-300 ease-in-out"
            :class="{ 'clamped-fade': clamped && !open }" :style="{ maxHeight: boxHeight }">
            <div ref="content">
                <slot />
            </div>
        </div>
        <button v-if="clamped" type="button" @click="open = !open" :aria-expanded="open.toString()"
            class="mt-0.5 text-[11px] font-medium text-indigo-600 hover:underline dark:text-indigo-400">
            {{ open ? 'Minder' : 'Lees verder' }}
        </button>
    </div>
</template>

<script setup>
/**
 * Text that shows its first few lines and folds open on "Lees verder". Whether it
 * is long is measured, not counted in characters: the same remark is three lines
 * on a desktop and eight on a phone. The text classes go on this component, so the
 * line height it measures is the one the text is drawn with.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    lines: { type: Number, default: 4 },
});

const content = ref(null);
const open = ref(false);
const fullHeight = ref(0);
const lineHeight = ref(20);

const limit = computed(() => props.lines * lineHeight.value);
const clamped = computed(() => fullHeight.value > limit.value + 2);
const boxHeight = computed(() => {
    if (!clamped.value) return 'none';

    return (open.value ? fullHeight.value : limit.value) + 'px';
});

function measure() {
    const element = content.value;
    if (!element) return;

    const style = getComputedStyle(element.firstElementChild ?? element);
    const line_height = parseFloat(style.lineHeight);

    lineHeight.value = Number.isNaN(line_height) ? parseFloat(style.fontSize) * 1.5 : line_height;
    fullHeight.value = element.scrollHeight;
}

let observer = null;

onMounted(() => {
    measure();
    observer = new ResizeObserver(measure);
    observer.observe(content.value);
});

onBeforeUnmount(() => observer?.disconnect());
</script>

<style scoped>
.clamped-fade {
    mask-image: linear-gradient(to bottom, black calc(100% - 1.25em), transparent);
}
</style>
