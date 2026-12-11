<template>
    <div class="relative">
        <input v-bind="$attrs" :type="shown ? 'text' : 'password'" :value="modelValue" class="hd-input !pr-11" @input="onInput" />
        <button type="button" class="hd-password-eye" :aria-label="shown ? 'Masquer' : 'Afficher'" :title="shown ? 'Masquer' : 'Afficher'" :aria-pressed="shown" @click="shown = ! shown">
            <i class="las" :class="shown ? 'la-eye-slash' : 'la-eye'"></i>
        </button>
    </div>
</template>
<script lang="ts">
/**
 * Password / secret input with an eye button to show what was typed.
 */
export default {
    name: 'hd-password-input',
    inheritAttrs: false,
    props: {
        modelValue: { type: String, default: '' },
        modelModifiers: { type: Object, default: () => ({}) },
    },
    emits: [ 'update:modelValue' ],
    data() {
        return { shown: false };
    },
    methods: {
        onInput( event: Event ) {
            const value = ( event.target as HTMLInputElement ).value;
            this.$emit( 'update:modelValue', this.modelModifiers.trim ? value.trim() : value );
        },
    },
};
</script>
