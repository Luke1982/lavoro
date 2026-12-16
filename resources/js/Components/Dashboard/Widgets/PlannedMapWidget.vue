<template>
    <DashCard fill class="overflow-hidden">
        <WidgetHeader title="Werkbonnen op locatie" subtitle="Ingepland in deze periode" />
        <div class="min-h-0 flex-1">
            <DashboardMap :points="data.points" :planned="data.planned" :unplaced="data.unplaced" />
        </div>
    </DashCard>
</template>

<script setup>
import DashCard from '@/Components/Dashboard/DashCard.vue';
import DashboardMap from '@/Components/Dashboard/DashboardMap.vue';
import WidgetHeader from '@/Components/Dashboard/WidgetHeader.vue';

defineProps({
    data: { type: Object, required: true },
});
</script>
