<template>
    <div>
        <hd-page-header title="Devis / Proforma" subtitle="Propositions commerciales, proformas et suivi de leur statut.">
            <template #actions>
                <a :href="links.create" class="hd-btn primary"><i class="las la-plus"></i> Nouveau devis</a>
            </template>
        </hd-page-header>
        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Brouillons & envoyés" :value="count( 'draft' ) + count( 'sent' )" :hint="money( amount( 'draft' ) + amount( 'sent' ) )" icon="la-file-alt" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Acceptés" :value="count( 'accepted' )" :hint="money( amount( 'accepted' ) )" icon="la-check-circle" tone="green"></hd-stat-tile>
            <hd-stat-tile label="Convertis en facture" :value="count( 'converted' )" :hint="money( amount( 'converted' ) )" icon="la-file-invoice" tone="purple"></hd-stat-tile>
            <hd-stat-tile label="Refusés / expirés" :value="count( 'refused' ) + count( 'expired' )" icon="la-times-circle" tone="red"></hd-stat-tile>
        </div>
        <hd-data-list endpoint="/api/hdental/quotes" :columns="columns" :tabs="tabs" :row-url="row => links.show( row.id )"
            search-placeholder="N° de devis ou client…" empty-text="Aucun devis pour ces critères." empty-icon="la-file-alt" @loaded="onLoaded">
            <template #cell-code="{ row }"><span class="font-semibold text-[#0b56f0]">{{ row.code }}</span></template>
            <template #cell-customer="{ row }"><span class="font-medium">{{ row.customer.name }}</span></template>
            <template #cell-issue_date="{ row }">{{ date( row.issue_date ) }}</template>
            <template #cell-valid_until="{ row }">{{ date( row.valid_until ) }}</template>
            <template #cell-total="{ row }"><span class="font-semibold">{{ money( row.total ) }}</span></template>
            <template #cell-status="{ row }"><hd-badge type="quote" :value="row.status"></hd-badge></template>
            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <button type="button" class="hd-btn sm ghost" @click="openPdf( '/dashboard/documents/devis/' + row.id )" aria-label="Télécharger le PDF"><i class="las la-file-pdf text-[#dc2626]"></i></button>
                    <a :href="links.show( row.id )" class="hd-btn sm ghost" aria-label="Ouvrir"><i class="las la-angle-right"></i></a>
                </div>
            </template>
        </hd-data-list>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdDataList from './components/HdDataList.vue';
import HdBadge from './components/HdBadge.vue';
import HdStatTile from './components/HdStatTile.vue';
import { money, date, url, openPdf } from './shared';

export default {
    name: 'hd-quotes-list',
    components: { HdPageHeader, HdDataList, HdBadge, HdStatTile },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            counts: {} as Record<string, any>,
            links: { create: url( '/dashboard/devis/nouveau' ), show: ( id: number ) => url( `/dashboard/devis/${id}` ) },
            columns: [
                { key: 'code', label: 'N° devis' },
                { key: 'customer', label: 'Client' },
                { key: 'issue_date', label: 'Date' },
                { key: 'valid_until', label: 'Validité' },
                { key: 'items_count', label: 'Articles', align: 'right' },
                { key: 'total', label: 'Montant', align: 'right' },
                { key: 'status', label: 'Statut' },
                { key: 'actions', label: '', align: 'right' },
            ],
        };
    },
    computed: {
        tabs() {
            return [
                { value: '', label: 'Tous' },
                { value: 'draft', label: 'Brouillons' },
                { value: 'sent', label: 'Envoyés' },
                { value: 'accepted', label: 'Acceptés' },
                { value: 'refused', label: 'Refusés' },
                { value: 'expired', label: 'Expirés' },
                { value: 'converted', label: 'Convertis' },
            ];
        },
    },
    methods: {
        money, date, openPdf,
        onLoaded( response ) {
            this.counts = response.counts || {};
        },
        count( status: string ) {
            return Number( this.counts[ status ]?.total || 0 );
        },
        amount( status: string ) {
            return Number( this.counts[ status ]?.amount || 0 );
        },
    },
};
</script>
