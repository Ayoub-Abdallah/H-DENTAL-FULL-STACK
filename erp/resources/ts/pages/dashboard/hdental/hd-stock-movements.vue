<template>
    <div>
        <hd-page-header :title="props.product_name ? 'Mouvements · ' + props.product_name : 'Mouvements de stock'" subtitle="Journal complet : réceptions, ventes, retours, entrées et sorties manuelles, inventaires." :breadcrumb="[ { label: 'Stock', url: url( '/dashboard/stock' ) }, { label: 'Mouvements' } ]">
            <template #actions>
                <a v-if="props.product_id" :href="url( '/dashboard/stock/mouvements' )" class="hd-btn"><i class="las la-times"></i> Tous les produits</a>
                <a :href="url( '/dashboard/stock/ajustement' )" class="hd-btn primary"><i class="las la-exchange-alt"></i> Entrée / sortie</a>
            </template>
        </hd-page-header>

        <hd-data-list
            endpoint="/api/hdental/stock/movements"
            :columns="columns"
            :tabs="tabs"
            tab-param="direction"
            :query="query"
            :per-page="25"
            search-placeholder="Produit, référence, motif…"
            empty-text="Aucun mouvement sur cette période."
            empty-icon="la-exchange-alt"
            @loaded="onLoaded">
            <template #filters>
                <hd-select v-model="type" :options="typeOptions" size="sm" :block="false" min-width="190px" icon="la-filter" placeholder="Tous les types"></hd-select>
                <input type="date" v-model="from" class="hd-input sm !w-[150px]" aria-label="Du" />
                <input type="date" v-model="to" class="hd-input sm !w-[150px]" aria-label="Au" />
            </template>
            <template #cell-date="{ row }"><span class="whitespace-nowrap">{{ date( row.date, true ) }}</span></template>
            <template #cell-product="{ row }">
                <a :href="url( '/dashboard/stock/mouvements/' + row.product_id )" class="hd-cell-main hover:text-[#0f5ffd]">{{ row.product }}</a>
                <div class="hd-cell-sub">Réf. {{ row.sku || '—' }}</div>
            </template>
            <template #cell-label="{ row }">
                <span class="hd-badge" :class="row.direction === 'in' ? 'green' : ( row.direction === 'out' ? 'orange' : 'blue' )">
                    <i class="las" :class="row.direction === 'in' ? 'la-arrow-down' : ( row.direction === 'out' ? 'la-arrow-up' : 'la-clipboard-check' )"></i>{{ row.label }}
                </span>
            </template>
            <template #cell-quantity="{ row }">
                <span class="font-semibold hd-num" :class="row.quantity > 0 && row.direction !== 'set' ? 'text-[#0e9f6e]' : ( row.quantity < 0 ? 'text-[#e0590a]' : '' )">{{ row.direction === 'set' ? '= ' + number( row.after, 2 ) : ( row.quantity > 0 ? '+' : '' ) + number( row.quantity, 2 ) }}</span>
                <span class="hd-muted text-[12px]"> {{ row.unit }}</span>
            </template>
            <template #cell-stock="{ row }"><span class="hd-num hd-muted">{{ number( row.before, 2 ) }} → </span><span class="hd-num font-semibold">{{ number( row.after, 2 ) }}</span></template>
            <template #cell-total="{ row }"><span class="hd-num">{{ row.total ? money( row.total ) : '—' }}</span></template>
            <template #cell-reference="{ row }">
                <a v-if="row.order_id && row.reference" :href="url( '/dashboard/ventes?vente=' + row.order_id )" class="hd-link !text-[13px]">{{ row.reference }}</a>
                <span v-else class="text-[13px] hd-soft">{{ row.description || '—' }}</span>
            </template>
        </hd-data-list>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdDataList from './components/HdDataList.vue';
import HdSelect from './components/HdSelect.vue';
import { url, money, number, date } from './shared';

export default {
    name: 'hd-stock-movements',
    components: { HdPageHeader, HdDataList, HdSelect },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            type: '',
            from: '',
            to: '',
            types: [] as any[],
            tabs: [
                { value: '', label: 'Tous' },
                { value: 'in', label: 'Entrées' },
                { value: 'out', label: 'Sorties' },
                { value: 'set', label: 'Inventaires' },
            ],
            columns: [
                { key: 'date', label: 'Date' },
                { key: 'product', label: 'Produit' },
                { key: 'label', label: 'Mouvement' },
                { key: 'quantity', label: 'Quantité', align: 'right' },
                { key: 'stock', label: 'Stock avant → après', align: 'right' },
                { key: 'total', label: 'Valeur', align: 'right' },
                { key: 'reference', label: 'Référence / motif' },
            ],
        };
    },
    computed: {
        query() {
            return { type: this.type, from: this.from, to: this.to, product_id: this.props.product_id };
        },
        typeOptions() {
            return [ { value: '', label: 'Tous les types' }, ...this.types.map( t => ({ value: t.value, label: t.label }) ) ];
        },
    },
    methods: {
        url, money, number, date,
        onLoaded( response ) {
            if ( response.types && this.types.length === 0 ) {
                this.types = response.types;
            }
        },
    },
};
</script>
