<template>
    <div class="hd-modal-host" @mousedown.self="answer( false )">
        <div class="hd-overlay" @click="answer( false )" aria-hidden="true"></div>
        <div role="alertdialog" aria-modal="true" :aria-label="title" class="hd-modal max-w-md" ref="dialog" tabindex="-1">
            <div class="hd-modal-head">
                <div class="flex items-start gap-3 min-w-0">
                    <span class="hd-stat-icon shrink-0" :class="tone === 'danger' ? 'hd-tone-red' : 'hd-tone-blue'"><i class="las" :class="icon || ( tone === 'danger' ? 'la-exclamation-triangle' : 'la-question-circle' )"></i></span>
                    <div class="min-w-0">
                        <h3 class="text-[17px] font-bold hd-navy leading-snug">{{ title }}</h3>
                        <p class="text-[13.5px] hd-soft mt-1 leading-relaxed whitespace-pre-line">{{ message }}</p>
                    </div>
                </div>
            </div>
            <div v-if="input" class="hd-modal-body">
                <label class="hd-label" for="hd_confirm_input">{{ input.label }}</label>
                <textarea v-if="input.multiline" id="hd_confirm_input" ref="field" v-model="value" class="hd-textarea" :placeholder="input.placeholder || ''"></textarea>
                <input v-else id="hd_confirm_input" ref="field" v-model="value" class="hd-input" :placeholder="input.placeholder || ''" @keydown.enter.prevent="answer( true )" />
                <p v-if="error" class="hd-error">{{ error }}</p>
            </div>
            <div class="hd-modal-foot">
                <button type="button" class="hd-btn" @click="answer( false )">{{ cancelLabel }}</button>
                <button type="button" ref="confirm" class="hd-btn" :class="tone === 'danger' ? 'danger-solid' : 'primary'" @click="answer( true )">{{ confirmLabel }}</button>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
export default {
    name: 'hd-confirm',
    props: {
        title: { type: String, default: 'Confirmation' },
        message: { type: String, default: '' },
        confirmLabel: { type: String, default: 'Confirmer' },
        cancelLabel: { type: String, default: 'Annuler' },
        tone: { type: String, default: 'primary' },
        icon: { type: String, default: '' },
        input: { type: Object, default: null },
        onResolve: { type: Function, required: true },
    },
    data() {
        return { value: this.input?.value || '', error: '' };
    },
    mounted() {
        document.addEventListener( 'keydown', this.onKeydown );
        this.$nextTick( () => {
            const target = ( this.$refs.field || this.$refs.confirm ) as HTMLElement | undefined;
            target?.focus();
        });
    },
    unmounted() {
        document.removeEventListener( 'keydown', this.onKeydown );
    },
    methods: {
        onKeydown( event: KeyboardEvent ) {
            if ( event.key === 'Escape' ) {
                event.stopPropagation();
                this.answer( false );
            }
        },
        answer( confirmed: boolean ) {
            if ( confirmed && this.input?.required && ! String( this.value ).trim() ) {
                this.error = this.input.requiredMessage || 'Ce champ est obligatoire.';
                return;
            }
            this.onResolve( confirmed, this.value );
        },
    },
};
</script>
