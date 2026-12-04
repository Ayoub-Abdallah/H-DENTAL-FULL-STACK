<template>
    <div>
        <hd-page-header title="Achats & import" subtitle="Commandes fournisseurs, frais d'approche (transport, douane, transit) et réceptions.">
            <template #actions>
                <a :href="links.receptions" class="hd-btn"><i class="las la-dolly"></i> Réceptions</a>
                <a :href="links.create" class="hd-btn primary"><i class="las la-plus"></i> Nouvelle commande</a>
            </template>
        </hd-page-header>
        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Brouillons" :value="counts.draft || 0" icon="la-pen" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Commandées (en attente)" :value="counts.ordered || 0" icon="la-shipping-fast" tone="indigo"></hd-stat-tile>
            <hd-stat-tile label="Réceptions partielles" :value="counts.partially_received || 0" icon="la-truck-loading" tone="orange"></hd-stat-tile>
            <hd-stat-tile label="Reçues" :value="counts.received || 0" icon="la-check-circle" tone="green"></hd-stat-tile>
        </div>
        <hd-data-list endpoint="/api/hdental/purchases" :columns="columns" :tabs="tabs" :row-url="row => links.show( row.id )"
            search-placeholder="N° commande, fournisseur, référence…" empty-text="Aucune commande fournisseur." empty-icon="la-shopping-cart" @loaded="onLoaded">
            <template #cell-code="{ row }"><span class="font-semibold text-[#0b56f0]">{{ row.code }}</span></template>
            <template #cell-provider="{ row }"><span class="font-medium">{{ row.provider.name }}</span></template>
            <template #cell-origin="{ row }"><span class="hd-badge" :class="row.origin === 'import' ? 'purple' : 'gray'">{{ row.origin === 'import' ? 'Import · ' + row.currency : 'Local' }}</span></template>
            <template #cell-order_date="{ row }">{{ date( row.order_date ) }}</template>
            <template #cell-progress="{ row }">
                <div class="flex items-center gap-2 min-w-[120px]">
                    <div class="hd-progress flex-auto"><span class="ok" :style="{ width: Math.round( row.progress * 100 ) + '%' }"></span></div>
                    <span class="text-xs hd-muted w-9 text-right">{{ Math.round( row.progress * 100 ) }}%</span>
                </div>
            </template>
            <template #cell-total="{ row }"><span class="font-semibold">{{ money( row.total ) }}</span></template>
            <template #cell-status="{ row }"><hd-badge type="purchase" :value="row.status"></hd-badge></template>
            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <button type="button" class="hd-btn sm ghost" @click="openPdf( '/dashboard/documents/commande/' + row.id )" aria-label="Bon de commande PDF"><i class="las la-file-pdf text-[#dc2626]"></i></button>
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
    name: 'hd-purchases-list',
    components: { HdPageHeader, HdDataList, HdBadge, HdStatTile },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            counts: {} as Record<string, number>,
            links: {
                create: url( '/dashboard/achats/nouvelle' ),
                receptions: url( '/dashboard/achats/receptions' ),
                show: ( id: number ) => url( `/dashboard/achats/${id}` ),
            },
            columns: [
                { key: 'code', label: 'N° commande' },
                { key: 'provider', label: 'Fournisseur' },
                { key: 'origin', label: 'Type' },
                { key: 'order_date', label: 'Date' },
                { key: 'progress', label: 'Réception' },
                { key: 'total', label: 'Coût total', align: 'right' },
                { key: 'status', label: 'Statut' },
                { key: 'actions', label: '', align: 'right' },
            ],
            tabs: [
                { value: '', label: 'Toutes' },
                { value: 'draft', label: 'Brouillons' },
                { value: 'ordered', label: 'Commandées' },
                { value: 'partially_received', label: 'Partielles' },
                { value: 'received', label: 'Reçues' },
                { value: 'cancelled', label: 'Annulées' },
            ],
        };
    },
    methods: {
        money, date, openPdf,
        onLoaded( response ) {
            this.counts = response.counts || {};
        },
    },
};
</script>
