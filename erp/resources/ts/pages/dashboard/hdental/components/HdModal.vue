<template>
    <teleport to="body">
        <div v-if="modelValue" class="hd-modal-host" @mousedown.self="closeOnBackdrop">
            <div class="hd-overlay" @click="closeOnBackdrop" aria-hidden="true"></div>
            <div ref="dialog" role="dialog" aria-modal="true" :aria-label="title" tabindex="-1" class="hd-modal outline-none" :class="widthClass">
                <div class="hd-modal-head">
                    <div class="flex items-start gap-3 min-w-0">
                        <span v-if="icon" class="hd-stat-icon shrink-0" :class="'hd-tone-' + tone"><i class="las" :class="icon"></i></span>
                        <div class="min-w-0">
                            <h3 class="text-[17px] font-bold hd-navy leading-snug">{{ title }}</h3>
                            <p v-if="subtitle" class="text-[13px] hd-muted mt-0.5">{{ subtitle }}</p>
                        </div>
                    </div>
                    <button type="button" class="hd-btn icon sm ghost -mr-1 -mt-1" @click="close" aria-label="Fermer"><i class="las la-times"></i></button>
                </div>
                <div class="hd-modal-body">
                    <slot></slot>
                </div>
                <div v-if="$slots.footer" class="hd-modal-foot">
                    <slot name="footer"></slot>
                </div>
            </div>
        </div>
    </teleport>
</template>
<script lang="ts">
export default {
    name: 'hd-modal',
    props: {
        modelValue: { type: Boolean, default: false },
        title: { type: String, default: '' },
        subtitle: { type: String, default: '' },
        size: { type: String, default: 'md' },
        icon: { type: String, default: '' },
        tone: { type: String, default: 'blue' },
        persistent: { type: Boolean, default: false },
    },
    emits: [ 'update:modelValue', 'close' ],
    computed: {
        widthClass() {
            return { xs: 'max-w-sm', sm: 'max-w-md', md: 'max-w-xl', lg: 'max-w-3xl', xl: 'max-w-5xl' }[ this.size ] || 'max-w-xl';
        },
    },
    watch: {
        modelValue: {
            immediate: true,
            handler( open: boolean ) {
                if ( open ) {
                    document.addEventListener( 'keydown', this.onKeydown );
                    this.$nextTick( () => {
                        const dialog = this.$refs.dialog as HTMLElement | undefined;
                        const autofocus = dialog?.querySelector( '[autofocus], input:not([type=hidden]):not([disabled]), select, textarea' ) as HTMLElement | null;
                        ( autofocus || dialog )?.focus();
                    });
                } else {
                    document.removeEventListener( 'keydown', this.onKeydown );
                }
            },
        },
    },
    unmounted() {
        document.removeEventListener( 'keydown', this.onKeydown );
    },
    methods: {
        onKeydown( event: KeyboardEvent ) {
            if ( event.key === 'Escape' ) {
                event.stopPropagation();
                this.close();
            }
        },
        closeOnBackdrop() {
            if ( ! this.persistent ) {
                this.close();
            }
        },
        close() {
            this.$emit( 'update:modelValue', false );
            this.$emit( 'close' );
        },
    },
};
</script>
