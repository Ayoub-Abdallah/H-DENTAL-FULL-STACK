<template>
    <div class="relative" ref="root">
        <div v-if="selected" class="flex items-center gap-3 rounded-[14px] border border-[#dfe7fa] bg-white" :class="compact ? 'px-3 py-2' : 'px-4 py-3'">
            <span class="rounded-full flex items-center justify-center font-semibold text-white bg-gradient-to-br from-[#1a6dff] to-[#0b4de1] shrink-0" :class="compact ? 'h-9 w-9 text-[12px]' : 'h-10 w-10 text-[13px]'">{{ initials( selected.name ) }}</span>
            <div class="flex-auto min-w-0">
                <div class="font-semibold hd-navy truncate text-[14px]">{{ selected.name }}</div>
                <div class="text-[12px] hd-muted truncate">
                    {{ [ selected.group, selected.phone ].filter( Boolean ).join( ' · ' ) || 'Client' }}
                    <span v-if="selected.owed_amount > 0" class="text-[#dc2626] font-semibold"> · Dû {{ money( selected.owed_amount ) }}</span>
                </div>
            </div>
            <button v-if="! disabled" type="button" class="hd-btn xs ghost shrink-0" @click="clear" :aria-label="changeLabel"><i class="las la-exchange-alt"></i> {{ changeLabel }}</button>
        </div>
        <template v-else>
            <div class="hd-input-group">
                <i class="las la-user"></i>
                <input ref="input" class="hd-input" :class="{ invalid: invalid }" v-model="search" @input="lookup" @focus="open = true; lookup()" @keydown.down.prevent="move( 1 )" @keydown.up.prevent="move( -1 )" @keydown.enter.prevent="chooseCursor" @keydown.esc="open = false" :placeholder="placeholder" :aria-label="placeholder" autocomplete="off" />
            </div>
            <div v-if="open" class="hd-dropdown absolute z-50 left-0 right-0 mt-2 max-h-72 overflow-y-auto hd-scroll">
                <div v-if="loading" class="py-5 flex justify-center"><hd-spinner :size="22"></hd-spinner></div>
                <template v-else>
                    <div v-if="results.length === 0" class="px-4 py-4 text-[13px] hd-muted">Aucun client trouvé.</div>
                    <button type="button" v-for="( customer, index ) of results" :key="customer.id" class="hd-dropdown-item w-full text-left" :class="{ active: index === cursor }" @mouseenter="cursor = index" @click="choose( customer )">
                        <span class="h-8 w-8 rounded-full flex items-center justify-center text-[11px] font-bold bg-[#eef4ff] text-[#0b6bff] shrink-0">{{ initials( customer.name ) }}</span>
                        <span class="flex-auto min-w-0">
                            <span class="block text-[13.5px] font-semibold truncate">{{ customer.name }}</span>
                            <span class="block text-[12px] hd-muted truncate">{{ [ customer.group, customer.phone ].filter( Boolean ).join( ' · ' ) || 'Client' }}</span>
                        </span>
                        <span v-if="customer.owed_amount > 0" class="text-[11.5px] font-semibold text-[#dc2626] shrink-0">Dû {{ money( customer.owed_amount ) }}</span>
                    </button>
                </template>
            </div>
        </template>
    </div>
</template>
<script lang="ts">
import HdSpinner from './HdSpinner.vue';
import { api, url, debounce, money, initials } from '../shared';

export default {
    name: 'hd-customer-picker',
    components: { HdSpinner },
    props: {
        modelValue: { type: [ Number, String ], default: null },
        initial: { type: Object, default: null },
        disabled: { type: Boolean, default: false },
        invalid: { type: Boolean, default: false },
        compact: { type: Boolean, default: false },
        changeLabel: { type: String, default: 'Changer' },
        placeholder: { type: String, default: 'Rechercher un client (nom, téléphone, e-mail)…' },
    },
    emits: [ 'update:modelValue', 'selected' ],
    data() {
        return { search: '', results: [] as any[], loading: false, open: false, cursor: -1, selected: this.initial as any };
    },
    watch: {
        initial( value ) {
            this.selected = value;
        },
    },
    mounted() {
        this.lookup = debounce( this.fetch.bind( this ), 250 );
        document.addEventListener( 'mousedown', this.outside );
        if ( this.modelValue && ! this.selected ) {
            api( 'get', url( `/api/hdental/catalog/customers/${this.modelValue}` ) ).then( customer => {
                this.selected = customer;
                this.$emit( 'selected', customer );
            }).catch( () => {} );
        }
    },
    unmounted() {
        document.removeEventListener( 'mousedown', this.outside );
    },
    methods: {
        money, initials,
        lookup() {},
        focus() {
            if ( this.selected ) {
                this.clear();
                return;
            }
            ( this.$refs.input as HTMLInputElement )?.focus();
        },
        outside( event: MouseEvent ) {
            const root = this.$refs.root as HTMLElement;
            if ( root && ! root.contains( event.target as Node ) ) {
                this.open = false;
            }
        },
        move( step: number ) {
            if ( ! this.open ) {
                this.open = true;
            }
            if ( this.results.length ) {
                this.cursor = ( this.cursor + step + this.results.length ) % this.results.length;
            }
        },
        chooseCursor() {
            const target = this.results[ this.cursor ] || this.results[ 0 ];
            if ( target ) {
                this.choose( target );
            }
        },
        async fetch() {
            this.loading = true;
            try {
                this.results = await api( 'get', url( `/api/hdental/catalog/customers?search=${encodeURIComponent( this.search )}` ) );
                this.cursor = this.results.length ? 0 : -1;
            } catch ( e ) {
                this.results = [];
            } finally {
                this.loading = false;
            }
        },
        choose( customer ) {
            this.selected = customer;
            this.open = false;
            this.$emit( 'update:modelValue', customer.id );
            this.$emit( 'selected', customer );
        },
        clear() {
            this.selected = null;
            this.search = '';
            this.$emit( 'update:modelValue', null );
            this.$emit( 'selected', null );
            this.$nextTick( () => ( this.$refs.input as HTMLInputElement )?.focus() );
        },
    },
};
</script>
