<template>
    <teleport to="body">
        <div v-if="modelValue" class="hd-drawer-host">
            <div class="hd-overlay" @click="close" aria-hidden="true"></div>
            <aside role="dialog" aria-modal="true" :aria-label="title" class="hd-drawer" :class="size">
                <div class="hd-drawer-head">
                    <div class="min-w-0">
                        <slot name="title">
                            <h3 class="text-[18px] font-bold hd-navy leading-snug">{{ title }}</h3>
                            <p v-if="subtitle" class="text-[13px] hd-muted mt-0.5">{{ subtitle }}</p>
                        </slot>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <slot name="head-actions"></slot>
                        <button type="button" class="hd-btn icon sm ghost" @click="close" aria-label="Fermer"><i class="las la-times"></i></button>
                    </div>
                </div>
                <div class="hd-drawer-body hd-scroll">
                    <slot></slot>
                </div>
                <div v-if="$slots.footer" class="hd-drawer-foot">
                    <slot name="footer"></slot>
                </div>
            </aside>
        </div>
    </teleport>
</template>
<script lang="ts">
export default {
    name: 'hd-drawer',
    props: {
        modelValue: { type: Boolean, default: false },
        title: { type: String, default: '' },
        subtitle: { type: String, default: '' },
        size: { type: String, default: '' },
    },
    emits: [ 'update:modelValue', 'close' ],
    watch: {
        modelValue( open: boolean ) {
            if ( open ) {
                document.addEventListener( 'keydown', this.onKeydown );
            } else {
                document.removeEventListener( 'keydown', this.onKeydown );
            }
        },
    },
    unmounted() {
        document.removeEventListener( 'keydown', this.onKeydown );
    },
    methods: {
        onKeydown( event: KeyboardEvent ) {
            if ( event.key === 'Escape' && ! document.querySelector( '.hd-modal-host' ) ) {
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
