<template>
    <div class="relative" ref="root">
        <div class="hd-input-group">
            <i class="las la-barcode !text-[20px]"></i>
            <input ref="input" class="hd-input" v-model="search" @input="lookup" @focus="open = true; lookup()" @keydown.down.prevent="move( 1 )" @keydown.up.prevent="move( -1 )" @keydown.enter.prevent="pickFirst" @keydown.esc="open = false" :placeholder="placeholder" :aria-label="placeholder" autocomplete="off" />
        </div>
        <div v-if="open" class="hd-dropdown absolute z-40 left-0 right-0 mt-2 max-h-80 overflow-y-auto hd-scroll">
            <div v-if="loading" class="py-5 flex justify-center"><hd-spinner :size="22"></hd-spinner></div>
            <template v-else>
                <div v-if="results.length === 0" class="px-4 py-4 text-[13px] hd-muted">Aucun produit trouvé.</div>
                <button type="button" v-for="( product, index ) of results" :key="product.unit_quantity_id" class="hd-dropdown-item w-full text-left" :class="{ active: index === cursor }" @mouseenter="cursor = index" @click="choose( product )">
                    <span class="hd-thumb sm"><img v-if="product.thumbnail" :src="product.thumbnail" alt="" /><i v-else class="las la-tooth"></i></span>
                    <span class="flex-auto min-w-0">
                        <span class="block text-[13.5px] font-semibold truncate">{{ product.name }}</span>
                        <span class="block text-[12px] hd-muted truncate">Réf. {{ product.sku || '—' }} · {{ product.unit_name }}<template v-if="product.brand"> · {{ product.brand }}</template></span>
                    </span>
                    <span class="text-right shrink-0">
                        <span class="block text-[13px] font-semibold">{{ money( priceField === 'cost' ? product.cost : product.sale_price ) }}</span>
                        <span class="block text-[11.5px]" :class="product.stock <= 0 ? 'text-[#dc2626]' : ( product.stock <= product.low_quantity ? 'text-[#e0590a]' : 'hd-muted' )">Stock : {{ number( product.stock ) }}</span>
                    </span>
                </button>
            </template>
        </div>
    </div>
</template>
<script lang="ts">
import HdSpinner from './HdSpinner.vue';
import { api, url, debounce, money, number } from '../shared';

export default {
    name: 'hd-product-picker',
    components: { HdSpinner },
    props: {
        placeholder: { type: String, default: 'Ajouter un produit : nom, référence ou code-barres…' },
        priceField: { type: String, default: 'sale_price' },
    },
    emits: [ 'selected' ],
    data() {
        return { search: '', results: [] as any[], loading: false, open: false, cursor: 0 };
    },
    mounted() {
        this.lookup = debounce( this.fetch.bind( this ), 200 );
        document.addEventListener( 'click', this.outside );
    },
    unmounted() {
        document.removeEventListener( 'click', this.outside );
    },
    methods: {
        move( step: number ) {
            if ( this.results.length ) {
                this.open = true;
                this.cursor = ( this.cursor + step + this.results.length ) % this.results.length;
            }
        },
        money,
        number,
        lookup() {},
        outside( event: MouseEvent ) {
            const root = this.$refs.root as HTMLElement;
            if ( root && ! root.contains( event.target as Node ) ) {
                this.open = false;
            }
        },
        async fetch() {
            this.loading = true;
            try {
                this.results = await api( 'get', url( `/api/hdental/catalog/products?search=${encodeURIComponent( this.search )}` ) );
            } catch ( e ) {
                this.results = [];
            } finally {
                this.cursor = 0;
                this.loading = false;
            }
        },
        async pickFirst() {
            if ( this.open && this.results[ this.cursor ] && ! this.loading ) {
                this.choose( this.results[ this.cursor ] );
                return;
            }
            await this.fetch();
            if ( this.results.length > 0 ) {
                this.choose( this.results[ 0 ] );
            }
        },
        choose( product ) {
            this.$emit( 'selected', product );
            this.search = '';
            this.open = false;
            this.results = [];
            this.$nextTick( () => ( this.$refs.input as HTMLInputElement )?.focus() );
        },
    },
};
</script>
