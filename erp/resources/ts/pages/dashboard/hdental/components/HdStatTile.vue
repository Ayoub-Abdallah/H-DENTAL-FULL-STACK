<template>
    <component :is="href ? 'a' : 'div'" :href="href || undefined" class="hd-card hd-stat" :class="{ 'transition hover:-translate-y-0.5': href }">
        <div class="hd-stat-top">
            <span class="hd-stat-icon" :class="'hd-tone-' + tone"><i class="las" :class="icon"></i></span>
            <span class="hd-stat-label">{{ label }}</span>
        </div>
        <div class="hd-stat-value">{{ value }}</div>
        <div v-if="hint || $slots.hint" class="hd-stat-hint"><slot name="hint">{{ hint }}</slot></div>
    </component>
</template>
<script lang="ts">
export default {
    name: 'hd-stat-tile',
    props: {
        label: { type: String, required: true },
        value: { type: [ String, Number ], default: '' },
        hint: { type: String, default: '' },
        icon: { type: String, default: 'la-chart-bar' },
        tone: { type: String, default: 'blue' },
        href: { type: String, default: '' },
    },
};
</script>
