<template>
    <div>
        <hd-page-header title="Réceptions" subtitle="Bons de réception : entrées en stock des commandes fournisseurs.">
            <template #actions>
                <a :href="links.purchases" class="hd-btn"><i class="las la-shopping-cart"></i> Commandes</a>
            </template>
        </hd-page-header>
        <hd-data-list endpoint="/api/hdental/purchases/receptions" :columns="columns" :row-url="row => links.purchase( row.purchase.id )"
            search-placeholder="N° réception, commande, BL fournisseur…" empty-text="Aucune réception enregistrée." empty-icon="la-dolly">
            <template #cell-code="{ row }"><span class="font-semibold text-[#0b56f0]">{{ row.code }}</span></template>
            <template #cell-reception_date="{ row }">{{ date( row.reception_date ) }}</template>
            <template #cell-purchase="{ row }"><a :href="links.purchase( row.purchase.id )" class="hd-link !font-medium">{{ row.purchase.code }}</a></template>
            <template #cell-total_cost="{ row }"><span class="font-semibold">{{ money( row.total_cost ) }}</span></template>
            <template #cell-actions="{ row }">
                <button type="button" class="hd-btn sm ghost" @click="openPdf( '/dashboard/documents/reception/' + row.id )" aria-label="Bon de réception PDF"><i class="las la-file-pdf text-[#dc2626]"></i></button>
            </template>
        </hd-data-list>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdDataList from './components/HdDataList.vue';
import { money, date, url, openPdf } from './shared';

export default {
    name: 'hd-receptions-list',
    components: { HdPageHeader, HdDataList },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            links: { purchases: url( '/dashboard/achats' ), purchase: ( id: number ) => url( `/dashboard/achats/${id}` ) },
            columns: [
                { key: 'code', label: 'N° réception' },
                { key: 'reception_date', label: 'Date' },
                { key: 'purchase', label: 'Commande' },
                { key: 'provider', label: 'Fournisseur' },
                { key: 'supplier_delivery_reference', label: 'BL fournisseur' },
                { key: 'items_count', label: 'Lignes', align: 'right' },
                { key: 'total_cost', label: 'Valeur', align: 'right' },
                { key: 'actions', label: '', align: 'right' },
            ],
        };
    },
    methods: { money, date, openPdf },
};
</script>
