<template>
    <div>
        <hd-page-header title="Factures" subtitle="Factures émises, paiements partiels et reste à payer.">
            <template #actions>
                <a :href="links.payments" class="hd-btn"><i class="las la-money-bill-wave"></i> Paiements</a>
                <a :href="links.create" class="hd-btn primary"><i class="las la-plus"></i> Nouvelle facture</a>
            </template>
        </hd-page-header>
        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Total facturé" :value="money( totals.invoiced || 0 )" icon="la-file-invoice" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Encaissé" :value="money( totals.paid || 0 )" icon="la-check-circle" tone="green"></hd-stat-tile>
            <hd-stat-tile label="Reste à encaisser" :value="money( totals.due || 0 )" icon="la-hourglass-half" tone="orange"></hd-stat-tile>
            <hd-stat-tile label="Factures en retard" :value="totals.overdue_count || 0" icon="la-exclamation-triangle" tone="red"></hd-stat-tile>
        </div>
        <hd-data-list endpoint="/api/hdental/invoices" :columns="columns" :tabs="tabs" :query="{ scope }" :row-url="row => links.show( row.id )"
            search-placeholder="N° facture, vente ou client…" empty-text="Aucune facture pour ces critères." empty-icon="la-file-invoice" @loaded="onLoaded">
            <template #filters>
                <hd-select v-model="scope" :options="[ { value: 'invoices', label: 'Factures' }, { value: 'sales', label: 'Ventes comptoir' }, { value: 'all', label: 'Tout' } ]" size="sm" :block="false" min-width="160px" icon="la-file-invoice" aria-label="Type de documents"></hd-select>
            </template>
            <template #cell-number="{ row }">
                <span class="font-semibold text-[#0b56f0]">{{ row.number || row.code }}</span>
                <div v-if="! row.is_invoice" class="text-xs hd-muted">Vente POS</div>
            </template>
            <template #cell-customer="{ row }"><span class="font-medium">{{ row.customer.name }}</span></template>
            <template #cell-issue_date="{ row }">{{ date( row.issue_date ) }}</template>
            <template #cell-due_date="{ row }"><span :class="row.status === 'overdue' ? 'text-[#dc2626] font-semibold' : ''">{{ date( row.due_date ) }}</span></template>
            <template #cell-total="{ row }"><span class="font-semibold">{{ money( row.total ) }}</span></template>
            <template #cell-paid="{ row }">{{ money( row.paid ) }}</template>
            <template #cell-due="{ row }"><span :class="row.due > 0 ? 'font-semibold text-[#f0600a]' : 'hd-muted'">{{ money( row.due ) }}</span></template>
            <template #cell-status="{ row }"><hd-badge type="invoice" :value="row.status"></hd-badge></template>
            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <button type="button" class="hd-btn sm ghost" @click="openPdf( ( row.is_invoice ? '/dashboard/documents/facture/' : '/dashboard/documents/ticket/' ) + row.id )" aria-label="Télécharger le PDF"><i class="las la-file-pdf text-[#dc2626]"></i></button>
                    <a :href="links.show( row.id )" class="hd-btn sm ghost" aria-label="Ouvrir"><i class="las la-angle-right"></i></a>
                </div>
            </template>
        </hd-data-list>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdDataList from './components/HdDataList.vue';
import HdBadge from './components/HdBadge.vue';
import HdStatTile from './components/HdStatTile.vue';
import { money, date, url, openPdf } from './shared';

export default {
    name: 'hd-invoices-list',
    components: { HdSelect, HdPageHeader, HdDataList, HdBadge, HdStatTile },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            scope: 'invoices',
            totals: {} as Record<string, number>,
            links: {
                create: url( '/dashboard/factures/nouvelle' ),
                payments: url( '/dashboard/paiements' ),
                show: ( id: number ) => url( `/dashboard/factures/${id}` ),
            },
            columns: [
                { key: 'number', label: 'N° facture' },
                { key: 'customer', label: 'Client' },
                { key: 'issue_date', label: 'Date' },
                { key: 'due_date', label: 'Échéance' },
                { key: 'total', label: 'Montant', align: 'right' },
                { key: 'paid', label: 'Payé', align: 'right' },
                { key: 'due', label: 'Reste', align: 'right' },
                { key: 'status', label: 'Statut' },
                { key: 'actions', label: '', align: 'right' },
            ],
            tabs: [
                { value: '', label: 'Toutes' },
                { value: 'issued', label: 'Émises' },
                { value: 'partially_paid', label: 'Partiellement payées' },
                { value: 'paid', label: 'Payées' },
                { value: 'overdue', label: 'En retard' },
            ],
        };
    },
    methods: {
        money, date, openPdf,
        onLoaded( response ) {
            this.totals = response.totals || {};
        },
    },
};
</script>
