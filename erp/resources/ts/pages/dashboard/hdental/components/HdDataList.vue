<template>
    <div class="hd-card overflow-hidden">
        <div class="flex flex-wrap items-center gap-3 px-5 py-4">
            <div v-if="tabs && tabs.length" class="hd-segment" role="tablist">
                <button v-for="tab of tabs" :key="tab.value" type="button" role="tab" :aria-selected="activeTab === tab.value"
                    :class="{ active: activeTab === tab.value }" @click="setTab( tab.value )">
                    {{ tab.label }}<span v-if="tab.count !== undefined && tab.count !== null" class="hd-count">{{ tab.count }}</span>
                </button>
            </div>
            <slot name="toolbar-start"></slot>
            <div class="flex flex-wrap items-center gap-2 ml-auto w-full sm:w-auto">
                <slot name="filters"></slot>
                <div class="hd-input-group flex-auto sm:flex-none">
                    <i class="las la-search"></i>
                    <input v-model="search" @input="debouncedReload" class="hd-input sm w-full sm:w-64" :placeholder="searchPlaceholder" :aria-label="searchPlaceholder" type="search" />
                </div>
                <button type="button" class="hd-btn icon sm" @click="reload()" aria-label="Actualiser" title="Actualiser"><i class="las la-redo-alt" :class="{ 'animate-spin': loading }"></i></button>
            </div>
        </div>
        <div v-if="selectable && selected.length" class="flex flex-wrap items-center gap-2 px-5 py-2.5 bg-[#eef4ff] border-y border-[#d6e4ff] text-[13.5px]">
            <span class="font-semibold hd-navy"><i class="las la-check-square text-[#0b6bff]"></i> {{ selected.length }} sélectionné{{ selected.length > 1 ? 's' : '' }}</span>
            <button type="button" class="hd-btn xs ghost" @click="$emit( 'update:selected', [] )">Tout désélectionner</button>
            <div class="flex flex-wrap items-center gap-2 ml-auto"><slot name="bulk" :selected="selected"></slot></div>
        </div>
        <div class="hd-table-wrap relative min-h-[180px]">
            <table class="hd-table">
                <thead>
                    <tr>
                        <th v-if="selectable" style="width: 38px;"><input type="checkbox" class="hd-check" :checked="allSelected" :indeterminate.prop="someSelected" aria-label="Tout sélectionner sur la page" @change="toggleAll" /></th>
                        <th v-for="column of columns" :key="column.key" :class="[ column.align === 'right' ? 'num' : '', column.align === 'center' ? 'center' : '', column.headerClass ]" :style="column.width ? { width: column.width } : undefined">{{ column.label }}</th>
                    </tr>
                </thead>
                <tbody v-if="! loaded">
                    <tr v-for="n in 6" :key="'s' + n">
                        <td v-if="selectable"></td>
                        <td v-for="column of columns" :key="column.key"><div class="hd-skeleton h-4" :class="column.align === 'right' ? 'w-16 ml-auto' : 'w-3/4'"></div></td>
                    </tr>
                </tbody>
                <tbody v-else>
                    <tr v-for="( row, index ) of rows" :key="row.id || index" :class="[ { clickable: !! rowUrl || clickable, 'hd-row-selected': selectable && selected.includes( row.id ) }, rowClass ? rowClass( row ) : '' ]" @click="open( row, $event )">
                        <td v-if="selectable"><input type="checkbox" class="hd-check" :checked="selected.includes( row.id )" :aria-label="'Sélectionner ' + ( row.name || row.id )" @change="toggleRow( row )" /></td>
                        <td v-for="column of columns" :key="column.key" :class="[ column.align === 'right' ? 'num' : '', column.align === 'center' ? 'center' : '', column.class ]">
                            <slot :name="'cell-' + column.key" :row="row" :value="row[ column.key ]">{{ row[ column.key ] ?? '—' }}</slot>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="loaded && ! loading && rows.length === 0" class="hd-empty">
                <i class="las" :class="emptyIcon"></i>
                <span class="hd-empty-title">{{ emptyText }}</span>
                <span v-if="search">Aucun résultat pour « {{ search }} ».</span>
                <slot name="empty-actions"></slot>
            </div>
            <div v-if="loading && loaded" class="absolute inset-0 bg-white/50 flex items-start justify-center pt-16 pointer-events-none"><hd-spinner :size="26"></hd-spinner></div>
        </div>
        <hd-pagination :meta="meta" @change="goTo"></hd-pagination>
    </div>
</template>
<script lang="ts">
import HdSpinner from './HdSpinner.vue';
import HdPagination from './HdPagination.vue';
import { api, url, debounce, notifyError } from '../shared';

export default {
    name: 'hd-data-list',
    components: { HdSpinner, HdPagination },
    props: {
        endpoint: { type: String, required: true },
        columns: { type: Array as () => any[], required: true },
        tabs: { type: Array as () => any[], default: null },
        tabParam: { type: String, default: 'status' },
        query: { type: Object, default: () => ({}) },
        rowUrl: { type: Function, default: null },
        searchPlaceholder: { type: String, default: 'Rechercher…' },
        emptyText: { type: String, default: 'Aucun élément à afficher.' },
        emptyIcon: { type: String, default: 'la-inbox' },
        perPage: { type: Number, default: 15 },
        initialTab: { type: String, default: '' },
        clickable: { type: Boolean, default: false },
        rowClass: { type: Function, default: null },
        selectable: { type: Boolean, default: false },
        selected: { type: Array as () => any[], default: () => [] },
    },
    emits: [ 'loaded', 'row-click', 'update:selected' ],
    computed: {
        allSelected(): boolean {
            return this.rows.length > 0 && this.rows.every( row => this.selected.includes( row.id ) );
        },
        someSelected(): boolean {
            return ! this.allSelected && this.rows.some( row => this.selected.includes( row.id ) );
        },
    },
    data() {
        return { rows: [] as any[], meta: null as any, loading: false, loaded: false, search: '', page: 1, activeTab: this.initialTab };
    },
    watch: {
        /**
         * Pages pass filters as inline objects (:query="{ scope }"): every re-render of the page
         * creates a new object. Reload only when a filter value really changed, otherwise
         * loading → "loaded" → page re-render → new object → loading… loops forever.
         */
        query: {
            deep: true,
            handler( value, previous ) {
                if ( JSON.stringify( value || {} ) !== JSON.stringify( previous || {} ) ) {
                    this.reload();
                }
            },
        },
    },
    created() {
        this.debouncedReload = debounce( () => this.reload(), 300 );
    },
    mounted() {
        this.load();
    },
    methods: {
        debouncedReload() {},
        toggleRow( row: any ) {
            const selected = this.selected.includes( row.id ) ? this.selected.filter( id => id !== row.id ) : [ ...this.selected, row.id ];
            this.$emit( 'update:selected', selected );
        },
        toggleAll() {
            const ids = this.rows.map( row => row.id );
            const selected = this.allSelected
                ? this.selected.filter( id => ! ids.includes( id ) )
                : [ ...new Set( [ ...this.selected, ...ids ] ) ];
            this.$emit( 'update:selected', selected );
        },
        setTab( value: string ) {
            this.activeTab = value;
            this.reload();
        },
        reload() {
            this.page = 1;
            this.load();
        },
        goTo( page: number ) {
            this.page = page;
            this.load();
        },
        open( row: any, event: MouseEvent ) {
            const target = event.target as HTMLElement;
            if ( target.closest( 'a, button, input, label, select' ) ) {
                return;
            }
            this.$emit( 'row-click', row );
            if ( ! this.rowUrl ) {
                return;
            }
            const destination = this.rowUrl( row );
            if ( destination ) {
                window.location.href = destination;
            }
        },
        async load() {
            this.loading = true;
            const params = new URLSearchParams();
            params.set( 'page', String( this.page ) );
            params.set( 'per_page', String( this.perPage ) );
            if ( this.search ) {
                params.set( 'search', this.search );
            }
            if ( this.activeTab ) {
                params.set( this.tabParam, this.activeTab );
            }
            Object.entries( this.query || {} ).forEach( ( [ key, value ] ) => {
                if ( value !== null && value !== undefined && value !== '' ) {
                    params.set( key, String( value ) );
                }
            });
            try {
                const separator = this.endpoint.includes( '?' ) ? '&' : '?';
                const response = await api( 'get', url( `${this.endpoint}${separator}${params.toString()}` ) );
                this.rows = response.data || [];
                this.meta = response.meta || null;
                this.$emit( 'loaded', response );
            } catch ( error ) {
                notifyError( error, 'Impossible de charger la liste.' );
            } finally {
                this.loading = false;
                this.loaded = true;
            }
        },
    },
};
</script>
