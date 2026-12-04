<template>
    <div class="inline-flex" ref="root">
        <button ref="trigger" type="button" class="hd-btn icon sm ghost" :aria-expanded="open ? 'true' : 'false'" aria-haspopup="menu" :aria-label="label" :title="label" @click.stop="toggle">
            <i class="las la-ellipsis-h text-[18px]"></i>
        </button>
        <teleport to="body">
            <div v-if="open" ref="panel" class="hd-menu !fixed !right-auto" :style="style" role="menu" @click.stop>
                <template v-for="( item, index ) of visibleItems" :key="index">
                    <div v-if="item.divider" class="my-1 border-t border-[#eef2fb]"></div>
                    <a v-else-if="item.href" :href="item.href" :target="item.target || undefined" class="hd-menu-item" :class="{ 'is-danger': item.tone === 'danger' }" role="menuitem" @click="close">
                        <i class="las" :class="item.icon || 'la-angle-right'"></i><span>{{ item.label }}</span>
                    </a>
                    <button v-else type="button" class="hd-menu-item" :class="{ 'is-danger': item.tone === 'danger' }" role="menuitem" @click="run( item )">
                        <i class="las" :class="item.icon || 'la-angle-right'"></i><span>{{ item.label }}</span>
                    </button>
                </template>
            </div>
        </teleport>
    </div>
</template>
<script lang="ts">
export default {
    name: 'hd-action-menu',
    props: {
        items: { type: Array as () => any[], default: () => [] },
        label: { type: String, default: 'Plus d\'actions' },
    },
    data() {
        return { open: false, style: {} as Record<string, string> };
    },
    computed: {
        visibleItems() {
            return this.items.filter( item => item && ! item.hidden );
        },
    },
    unmounted() {
        this.unbind();
    },
    methods: {
        toggle() {
            this.open ? this.close() : this.show();
        },
        show() {
            const rect = ( this.$refs.trigger as HTMLElement ).getBoundingClientRect();
            const width = 240;
            const height = Math.min( 360, this.visibleItems.length * 40 + 16 );
            const left = Math.max( 8, Math.min( rect.right - width, window.innerWidth - width - 8 ) );
            const below = window.innerHeight - rect.bottom > height + 12;
            this.style = below
                ? { left: `${left}px`, top: `${rect.bottom + 6}px`, width: `${width}px` }
                : { left: `${left}px`, top: `${Math.max( 8, rect.top - height - 6 )}px`, width: `${width}px` };
            this.open = true;
            document.addEventListener( 'mousedown', this.onOutside, true );
            document.addEventListener( 'keydown', this.onKey );
            window.addEventListener( 'scroll', this.close, true );
            window.addEventListener( 'resize', this.close );
        },
        close() {
            this.open = false;
            this.unbind();
        },
        unbind() {
            document.removeEventListener( 'mousedown', this.onOutside, true );
            document.removeEventListener( 'keydown', this.onKey );
            window.removeEventListener( 'scroll', this.close, true );
            window.removeEventListener( 'resize', this.close );
        },
        onOutside( event: MouseEvent ) {
            const target = event.target as Node;
            if ( ( this.$refs.panel as HTMLElement )?.contains( target ) || ( this.$refs.root as HTMLElement )?.contains( target ) ) {
                return;
            }
            this.close();
        },
        onKey( event: KeyboardEvent ) {
            if ( event.key === 'Escape' ) {
                this.close();
            }
        },
        run( item: any ) {
            this.close();
            item.action?.();
        },
    },
};
</script>
