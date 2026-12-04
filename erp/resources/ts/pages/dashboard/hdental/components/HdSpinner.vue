<template>
    <div class="flex flex-col items-center justify-center gap-2" role="status" :aria-label="label || 'Chargement'">
        <span class="hd-spinner" :style="{ width: size + 'px', height: size + 'px' }"></span>
        <span v-if="label" class="text-xs hd-muted">{{ label }}</span>
    </div>
</template>
<script lang="ts">
export default {
    name: 'hd-spinner',
    props: {
        size: { type: Number, default: 28 },
        label: { type: String, default: '' },
    },
};
</script>
