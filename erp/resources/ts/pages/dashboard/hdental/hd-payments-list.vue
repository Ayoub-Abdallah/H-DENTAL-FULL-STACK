<template>
    <div>
        <hd-page-header title="Paiements" subtitle="Tous les encaissements : espèces, virements et chèques, avec leurs reçus.">
            <template #actions>
                <a :href="links.invoices" class="hd-btn"><i class="las la-file-invoice"></i> Factures</a>
            </template>
        </hd-page-header>
        <div class="hd-stat-grid mb-5">
            <hd-stat-tile v-for="total of totals" :key="total.identifier" :label="total.label" :value="money( total.total )" :hint="total.count + ' paiement(s)'" :icon="icon( total.identifier )" :tone="tone( total.identifier )"></hd-stat-tile>
        </div>
        <hd-data-list endpoint="/api/hdental/payments" :columns="columns" :query="{ identifier, from, to }" :per-page="20" :row-url="row => links.invoice( row.order_id )"
            search-placeholder="N° reçu, facture, référence ou client…" empty-text="Aucun paiement." empty-icon="la-money-bill-wave" @loaded="onLoaded">
            <template #filters>
                <hd-select v-model="identifier" :options="[ { value: '', label: 'Tous les modes' }, ...paymentTypes.map( type => ({ value: type.identifier, label: type.label }) ) ]" size="sm" :block="false" min-width="170px" icon="la-wallet" aria-label="Mode de paiement"></hd-select>
                <input type="date" v-model="from" class="hd-input sm !w-auto" aria-label="Du" />
                <input type="date" v-model="to" class="hd-input sm !w-auto" aria-label="Au" />
            </template>
            <template #cell-receipt_number="{ row }"><span class="font-semibold text-[#0b56f0]">{{ row.receipt_number || '—' }}</span></template>
            <template #cell-date="{ row }">{{ date( row.date ) }}</template>
            <template #cell-label="{ row }"><span class="hd-badge" :class="tone( row.identifier ) === 'green' ? 'green' : ( tone( row.identifier ) === 'orange' ? 'orange' : 'blue' )">{{ row.label }}</span></template>
            <template #cell-reference="{ row }">{{ [ row.reference, row.bank ].filter( Boolean ).join( ' · ' ) || '—' }}</template>
            <template #cell-value="{ row }"><span class="font-semibold">{{ money( row.value ) }}</span></template>
            <template #cell-actions="{ row }">
                <button type="button" class="hd-btn sm ghost" @click="openPdf( '/dashboard/documents/recu/' + row.id )" aria-label="Reçu PDF"><i class="las la-file-pdf text-[#dc2626]"></i> Reçu</button>
            </template>
        </hd-data-list>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdDataList from './components/HdDataList.vue';
import HdStatTile from './components/HdStatTile.vue';
import { money, date, url, openPdf, api } from './shared';

export default {
    name: 'hd-payments-list',
    components: { HdSelect, HdPageHeader, HdDataList, HdStatTile },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            identifier: '',
            from: '',
            to: '',
            totals: [] as any[],
            paymentTypes: [] as any[],
            links: { invoices: url( '/dashboard/factures' ), invoice: ( id: number ) => url( `/dashboard/factures/${id}` ) },
            columns: [
                { key: 'receipt_number', label: 'N° reçu' },
                { key: 'date', label: 'Date' },
                { key: 'invoice_number', label: 'Facture' },
                { key: 'customer', label: 'Client' },
                { key: 'label', label: 'Mode' },
                { key: 'reference', label: 'Référence' },
                { key: 'value', label: 'Montant', align: 'right' },
                { key: 'actions', label: '', align: 'right' },
            ],
        };
    },
    async mounted() {
        const options = await api( 'get', url( '/api/hdental/catalog/options' ) );
        this.paymentTypes = options.payment_types;
    },
    methods: {
        money, date, openPdf,
        onLoaded( response ) {
            this.totals = response.totals || [];
        },
        icon( identifier: string ) {
            return { 'cash-payment': 'la-money-bill', 'bank-payment': 'la-university', 'cheque-payment': 'la-money-check', 'account-payment': 'la-wallet' }[ identifier ] || 'la-credit-card';
        },
        tone( identifier: string ) {
            return { 'cash-payment': 'green', 'bank-payment': 'blue', 'cheque-payment': 'orange', 'account-payment': 'purple' }[ identifier ] || 'blue';
        },
    },
};
</script>
