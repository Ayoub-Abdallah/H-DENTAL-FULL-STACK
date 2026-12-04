<template>
    <label class="flex items-center justify-between gap-4 cursor-pointer select-none" :class="{ 'opacity-60 pointer-events-none': disabled }">
        <span class="min-w-0">
            <span class="block text-[13.5px] font-semibold hd-navy">{{ label }}</span>
            <span v-if="help" class="block text-[12px] hd-muted mt-0.5">{{ help }}</span>
        </span>
        <span class="hd-switch" :class="{ on: modelValue }" role="switch" :aria-checked="!! modelValue" :aria-label="label" tabindex="0"
            @click.prevent="toggle" @keydown.space.prevent="toggle" @keydown.enter.prevent="toggle"></span>
    </label>
</template>
<script lang="ts">
export default {
    name: 'hd-switch',
    props: {
        modelValue: { type: Boolean, default: false },
        label: { type: String, required: true },
        help: { type: String, default: '' },
        disabled: { type: Boolean, default: false },
    },
    emits: [ 'update:modelValue' ],
    methods: {
        toggle() {
            if ( ! this.disabled ) {
                this.$emit( 'update:modelValue', ! this.modelValue );
            }
        },
    },
};
</script>
