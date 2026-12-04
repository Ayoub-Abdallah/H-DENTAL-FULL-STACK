<template>
    <div class="relative" :class="block ? 'w-full' : 'inline-block'" ref="root">
        <button
            ref="trigger"
            type="button"
            :id="id || undefined"
            :disabled="disabled"
            :aria-expanded="open ? 'true' : 'false'"
            aria-haspopup="listbox"
            :aria-label="ariaLabel || placeholder"
            class="hd-select text-left flex items-center gap-2"
            :class="[ size, { invalid, 'w-full': block, 'hd-select-active': open } ]"
            :style="minWidth ? { minWidth } : undefined"
            @click="toggle"
            @keydown.down.prevent="openAndMove( 1 )"
            @keydown.up.prevent="openAndMove( -1 )">
            <i v-if="icon" class="las text-[16px] hd-muted shrink-0" :class="icon"></i>
            <span class="flex-auto min-w-0 truncate" :class="selected ? '' : 'hd-muted'">
                <template v-if="selected">{{ prefix }}{{ selected.label }}</template>
                <template v-else>{{ placeholder }}</template>
            </span>
        </button>
        <teleport to="body">
            <div v-if="open" ref="panel" class="hd-dropdown fixed z-[95] flex flex-col" :style="panelStyle" role="listbox" @keydown.esc.stop="close">
                <div v-if="isSearchable" class="p-2 border-b border-[#eef2fb]">
                    <div class="hd-input-group">
                        <i class="las la-search"></i>
                        <input ref="filter" v-model="query" class="hd-input sm" placeholder="Filtrer…" aria-label="Filtrer la liste"
                            @keydown.down.prevent="move( 1 )" @keydown.up.prevent="move( -1 )" @keydown.enter.prevent="chooseCursor" @keydown.esc.stop="close" />
                    </div>
                </div>
                <div class="overflow-y-auto py-1 hd-scroll" :style="{ maxHeight: listMaxHeight }">
                    <button v-if="clearable && selected" type="button" class="hd-dropdown-item w-full text-left hd-muted" @click="pick( null )">
                        <i class="las la-times-circle text-[16px]"></i><span>{{ clearLabel }}</span>
                    </button>
                    <template v-for="( option, index ) of filtered" :key="String( option.value ) + index">
                        <div v-if="option.group" class="hd-dropdown-label">{{ option.group }}</div>
                        <button v-else type="button" role="option" :aria-selected="isSelected( option ) ? 'true' : 'false'"
                            class="hd-dropdown-item w-full text-left"
                            :class="{ active: cursor === index, 'is-selected': isSelected( option ) }"
                            :disabled="option.disabled"
                            @mouseenter="cursor = index"
                            @click="pick( option )">
                            <i v-if="option.icon" class="las text-[17px] shrink-0" :class="option.icon"></i>
                            <span class="flex-auto min-w-0">
                                <span class="block truncate">{{ option.label }}</span>
                                <span v-if="option.hint" class="block text-[11.5px] hd-muted truncate font-normal">{{ option.hint }}</span>
                            </span>
                            <span v-if="option.meta" class="text-[11.5px] hd-muted shrink-0">{{ option.meta }}</span>
                            <i v-if="isSelected( option )" class="las la-check text-[15px] shrink-0"></i>
                        </button>
                    </template>
                    <div v-if="filtered.length === 0" class="px-4 py-3 text-[13px] hd-muted">Aucun résultat.</div>
                </div>
            </div>
        </teleport>
    </div>
</template>
<script lang="ts">
/**
 * Custom select used across the H Dental pages: styled list, keyboard
 * navigation, optional filter, rendered in <body> so it is never clipped
 * by cards or scroll containers.
 */
export default {
    name: 'hd-select',
    props: {
        modelValue: { default: null },
        options: { type: Array as () => any[], default: () => [] },
        placeholder: { type: String, default: 'Choisir…' },
        ariaLabel: { type: String, default: '' },
        size: { type: String, default: '' },
        icon: { type: String, default: '' },
        prefix: { type: String, default: '' },
        searchable: { type: Boolean, default: null },
        clearable: { type: Boolean, default: false },
        clearLabel: { type: String, default: 'Effacer la sélection' },
        disabled: { type: Boolean, default: false },
        invalid: { type: Boolean, default: false },
        block: { type: Boolean, default: true },
        minWidth: { type: String, default: '' },
        id: { type: String, default: '' },
    },
    emits: [ 'update:modelValue', 'change' ],
    data() {
        return { open: false, query: '', cursor: -1, rect: null as DOMRect | null, placeAbove: false };
    },
    computed: {
        normalized() {
            return ( this.options || [] ).map( ( option: any ) => {
                if ( option !== null && typeof option === 'object' ) {
                    return option;
                }
                return { value: option, label: String( option ) };
            });
        },
        selected() {
            return this.normalized.find( ( option: any ) => ! option.group && this.same( option.value, this.modelValue ) ) || null;
        },
        isSearchable() {
            return this.searchable === null ? this.normalized.length > 8 : this.searchable;
        },
        filtered() {
            const term = this.query.trim().toLowerCase();
            if ( ! term ) {
                return this.normalized;
            }
            return this.normalized.filter( ( option: any ) => ! option.group && `${option.label} ${option.hint || ''}`.toLowerCase().includes( term ) );
        },
        listMaxHeight() {
            return '280px';
        },
        panelStyle() {
            if ( ! this.rect ) {
                return {};
            }
            const width = Math.max( this.rect.width, 200 );
            const left = Math.min( this.rect.left, window.innerWidth - width - 8 );
            const style: Record<string, string> = { left: `${Math.max( 8, left )}px`, width: `${width}px` };
            if ( this.placeAbove ) {
                style.bottom = `${window.innerHeight - this.rect.top + 6}px`;
            } else {
                style.top = `${this.rect.bottom + 6}px`;
            }
            return style;
        },
    },
    unmounted() {
        this.unbind();
    },
    methods: {
        same( a: any, b: any ) {
            if ( a === null || a === undefined || a === '' ) {
                return b === null || b === undefined || b === '';
            }
            return String( a ) === String( b );
        },
        isSelected( option: any ) {
            return this.same( option.value, this.modelValue );
        },
        measure() {
            const trigger = this.$refs.trigger as HTMLElement | undefined;
            if ( ! trigger ) {
                return;
            }
            this.rect = trigger.getBoundingClientRect();
            const spaceBelow = window.innerHeight - this.rect.bottom;
            this.placeAbove = spaceBelow < 260 && this.rect.top > spaceBelow;
        },
        toggle() {
            this.open ? this.close() : this.show();
        },
        show() {
            if ( this.disabled ) {
                return;
            }
            this.measure();
            this.open = true;
            this.query = '';
            this.cursor = this.filtered.findIndex( ( option: any ) => this.isSelected( option ) );
            this.bind();
            this.$nextTick( () => {
                ( this.$refs.filter as HTMLInputElement | undefined )?.focus();
                this.scrollToCursor();
            });
        },
        close() {
            this.open = false;
            this.unbind();
        },
        bind() {
            document.addEventListener( 'mousedown', this.onOutside, true );
            document.addEventListener( 'keydown', this.onKeydown );
            window.addEventListener( 'resize', this.close );
            window.addEventListener( 'scroll', this.onScroll, true );
        },
        unbind() {
            document.removeEventListener( 'mousedown', this.onOutside, true );
            document.removeEventListener( 'keydown', this.onKeydown );
            window.removeEventListener( 'resize', this.close );
            window.removeEventListener( 'scroll', this.onScroll, true );
        },
        onScroll( event: Event ) {
            const panel = this.$refs.panel as HTMLElement | undefined;
            if ( panel && panel.contains( event.target as Node ) ) {
                return;
            }
            this.measure();
        },
        onOutside( event: MouseEvent ) {
            const root = this.$refs.root as HTMLElement | undefined;
            const panel = this.$refs.panel as HTMLElement | undefined;
            const target = event.target as Node;
            if ( root?.contains( target ) || panel?.contains( target ) ) {
                return;
            }
            this.close();
        },
        onKeydown( event: KeyboardEvent ) {
            if ( ! this.open ) {
                return;
            }
            if ( event.key === 'Escape' ) {
                event.stopPropagation();
                this.close();
                ( this.$refs.trigger as HTMLElement | undefined )?.focus();
            } else if ( ! this.isSearchable ) {
                if ( event.key === 'ArrowDown' ) { event.preventDefault(); this.move( 1 ); }
                if ( event.key === 'ArrowUp' ) { event.preventDefault(); this.move( -1 ); }
                if ( event.key === 'Enter' ) { event.preventDefault(); this.chooseCursor(); }
            }
        },
        openAndMove( step: number ) {
            if ( ! this.open ) {
                this.show();
                return;
            }
            this.move( step );
        },
        move( step: number ) {
            const items = this.filtered;
            if ( items.length === 0 ) {
                return;
            }
            let index = this.cursor;
            for ( let i = 0; i < items.length; i++ ) {
                index = ( index + step + items.length ) % items.length;
                if ( ! items[ index ].group && ! items[ index ].disabled ) {
                    break;
                }
            }
            this.cursor = index;
            this.$nextTick( this.scrollToCursor );
        },
        scrollToCursor() {
            const panel = this.$refs.panel as HTMLElement | undefined;
            panel?.querySelector( '.hd-dropdown-item.active' )?.scrollIntoView( { block: 'nearest' } );
        },
        chooseCursor() {
            const option = this.filtered[ this.cursor ] || this.filtered.find( ( item: any ) => ! item.group );
            if ( option && ! option.group ) {
                this.pick( option );
            }
        },
        pick( option: any ) {
            const value = option ? option.value : null;
            this.$emit( 'update:modelValue', value );
            this.$emit( 'change', value, option );
            this.close();
            ( this.$refs.trigger as HTMLElement | undefined )?.focus();
        },
    },
};
</script>
