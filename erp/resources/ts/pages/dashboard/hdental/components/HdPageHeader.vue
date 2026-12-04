<template>
    <div class="hd-page-head">
        <div class="min-w-0">
            <nav v-if="breadcrumb" class="hd-breadcrumb" aria-label="Fil d'Ariane">
                <template v-for="( crumb, index ) of breadcrumb" :key="index">
                    <a v-if="crumb.url" :href="crumb.url">{{ crumb.label }}</a>
                    <span v-else>{{ crumb.label }}</span>
                    <i v-if="index < breadcrumb.length - 1" class="las la-angle-right text-[11px]"></i>
                </template>
            </nav>
            <h1 class="hd-page-title flex items-center gap-3 flex-wrap">
                <span class="min-w-0">{{ title }}</span>
                <slot name="badge"></slot>
            </h1>
            <p v-if="subtitle" class="hd-page-subtitle">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.actions" class="hd-page-actions">
            <slot name="actions"></slot>
        </div>
    </div>
</template>
<script lang="ts">
export default {
    name: 'hd-page-header',
    props: {
        title: { type: String, required: true },
        subtitle: { type: String, default: '' },
        breadcrumb: { type: Array, default: null },
    },
};
</script>
