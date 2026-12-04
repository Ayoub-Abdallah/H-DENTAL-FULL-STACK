<template>
    <div class="hd-search w-full relative" ref="root">
        <i class="las la-search hd-search-icon"></i>
        <input
            ref="input"
            v-model="query"
            @input="onInput"
            @focus="open = results.length > 0"
            @keydown.down.prevent="move( 1 )"
            @keydown.up.prevent="move( -1 )"
            @keydown.enter.prevent="go()"
            @keydown.esc="open = false"
            type="search"
            autocomplete="off"
            :aria-label="placeholder"
            :placeholder="placeholder" />
        <div v-if="open" class="hd-dropdown absolute left-0 right-0 top-full mt-2 z-50 max-h-[70vh] overflow-y-auto">
            <div v-if="loading" class="flex items-center justify-center py-6">
                <hd-spinner :size="24"></hd-spinner>
            </div>
            <template v-else>
                <div v-if="results.length === 0" class="px-5 py-6 text-sm hd-muted text-center">
                    Aucun résultat pour « {{ query }} »
                </div>
                <template v-for="group of groups" :key="group.type">
                    <div class="px-5 pt-3 pb-1 text-[11px] font-semibold uppercase tracking-wider hd-muted">{{ group.label }}</div>
                    <a v-for="item of group.items"
                        :key="item.type + item.id"
                        :href="item.url"
                        :class="{ active: flatIndex( item ) === cursor }"
                        class="hd-dropdown-item">
                        <span class="h-9 w-9 rounded-xl flex items-center justify-center text-lg bg-[#eef4ff] text-[#0b6bff] shrink-0">
                            <i :class="'las ' + item.icon"></i>
                        </span>
                        <span class="flex-auto min-w-0">
                            <span class="block font-semibold text-sm truncate">{{ item.title }}</span>
                            <span class="block text-xs hd-muted truncate">{{ item.subtitle }}</span>
                        </span>
                        <span v-if="item.meta" class="text-xs font-semibold text-right whitespace-nowrap">{{ item.meta }}</span>
                    </a>
                </template>
            </template>
        </div>
    </div>
</template>
<script lang="ts">
import HdSpinner from './components/HdSpinner.vue';
import { api, debounce, url } from './shared';

const labels: Record<string, string> = {
    product: 'Produits',
    customer: 'Clients',
    provider: 'Fournisseurs',
    quote: 'Devis',
    delivery: 'Bons de livraison',
    invoice: 'Factures',
};

export default {
    name: 'hd-global-search',
    components: { HdSpinner },
    props: {
        placeholder: { type: String, default: 'Rechercher un produit, client, référence...' },
    },
    data() {
        return {
            query: '',
            results: [] as any[],
            loading: false,
            open: false,
            cursor: -1,
        };
    },
    computed: {
        groups() {
            const order = [ 'product', 'customer', 'quote', 'delivery', 'invoice', 'provider' ];
            return order
                .map( type => ({ type, label: labels[ type ], items: this.results.filter( r => r.type === type ) }) )
                .filter( group => group.items.length > 0 );
        },
        flat() {
            return this.groups.flatMap( group => group.items );
        },
    },
    mounted() {
        this.onInput = debounce( this.search.bind( this ), 250 );
        document.addEventListener( 'click', this.onOutsideClick );
        document.addEventListener( 'keydown', this.onShortcut );
    },
    unmounted() {
        document.removeEventListener( 'click', this.onOutsideClick );
        document.removeEventListener( 'keydown', this.onShortcut );
    },
    methods: {
        onInput() {},
        onShortcut( event: KeyboardEvent ) {
            if ( ( event.ctrlKey || event.metaKey ) && event.key.toLowerCase() === 'k' ) {
                event.preventDefault();
                ( this.$refs.input as HTMLInputElement )?.focus();
            }
        },
        onOutsideClick( event: MouseEvent ) {
            const root = this.$refs.root as HTMLElement;
            if ( root && ! root.contains( event.target as Node ) ) {
                this.open = false;
            }
        },
        flatIndex( item ) {
            return this.flat.indexOf( item );
        },
        move( step: number ) {
            if ( this.flat.length === 0 ) {
                return;
            }
            this.cursor = ( this.cursor + step + this.flat.length ) % this.flat.length;
        },
        go() {
            const target = this.flat[ this.cursor ] || this.flat[ 0 ];
            if ( target ) {
                window.location.href = target.url;
            }
        },
        async search() {
            const term = this.query.trim();
            if ( term.length < 2 ) {
                this.results = [];
                this.open = false;
                return;
            }
            this.loading = true;
            this.open = true;
            this.cursor = -1;
            try {
                const response = await api( 'get', url( `/api/hdental/search?q=${encodeURIComponent( term )}` ) );
                this.results = response.results || [];
            } catch ( e ) {
                this.results = [];
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
