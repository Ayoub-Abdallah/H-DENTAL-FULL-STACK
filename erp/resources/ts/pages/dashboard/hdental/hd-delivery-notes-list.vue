<template>
    <div>
        <hd-page-header title="Bons de livraison" subtitle="Livraisons totales ou partielles, quantités livrées et restantes.">
            <template #actions>
                <button v-if="selected.length" type="button" class="hd-btn soft" @click="invoiceSelected"><i class="las la-file-invoice"></i> Facturer la sélection ({{ selected.length }})</button>
                <a :href="links.create" class="hd-btn primary"><i class="las la-plus"></i> Nouveau BL</a>
            </template>
        </hd-page-header>
        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Brouillons" :value="counts.draft || 0" icon="la-pen" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Livraisons partielles" :value="counts.partial || 0" icon="la-truck-loading" tone="orange"></hd-stat-tile>
            <hd-stat-tile label="Livrés à facturer" :value="counts.delivered || 0" icon="la-truck" tone="indigo"></hd-stat-tile>
            <hd-stat-tile label="Facturés" :value="counts.invoiced || 0" icon="la-file-invoice" tone="green"></hd-stat-tile>
        </div>
        <hd-data-list ref="list" endpoint="/api/hdental/delivery-notes" :columns="columns" :tabs="tabs" :row-url="row => links.show( row.id )"
            search-placeholder="N° de BL ou client…" empty-text="Aucun bon de livraison." empty-icon="la-truck" @loaded="onLoaded">
            <template #cell-select="{ row }">
                <input v-if="row.status === 'partial' || row.status === 'delivered'" type="checkbox" class="w-4 h-4 accent-[#0f5ffd]" :value="row.id" v-model="selected" :disabled="!! row.invoice" :aria-label="'Sélectionner ' + row.code" />
            </template>
            <template #cell-code="{ row }"><span class="font-semibold text-[#0b56f0]">{{ row.code }}</span></template>
            <template #cell-customer="{ row }"><span class="font-medium">{{ row.customer.name }}</span></template>
            <template #cell-delivery_date="{ row }">{{ date( row.delivery_date ) }}</template>
            <template #cell-source="{ row }">
                <a v-if="row.quote" :href="links.quote( row.quote.id )" class="hd-link !font-medium">{{ row.quote.code }}</a>
                <a v-else-if="row.invoice" :href="links.invoice( row.invoice.order_id )" class="hd-link !font-medium">{{ row.invoice.number }}</a>
                <span v-else class="hd-muted">Direct</span>
            </template>
            <template #cell-total="{ row }"><span class="font-semibold">{{ money( row.total ) }}</span></template>
            <template #cell-status="{ row }"><hd-badge type="delivery" :value="row.status"></hd-badge></template>
            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <button type="button" class="hd-btn sm ghost" @click="openPdf( '/dashboard/documents/bl/' + row.id )" aria-label="Télécharger le PDF"><i class="las la-file-pdf text-[#dc2626]"></i></button>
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
import { money, date, url, openPdf, api, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-delivery-notes-list',
    components: { HdPageHeader, HdDataList, HdBadge, HdStatTile },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            counts: {} as Record<string, number>,
            selected: [] as number[],
            links: {
                create: url( '/dashboard/bons-de-livraison/nouveau' ),
                show: ( id: number ) => url( `/dashboard/bons-de-livraison/${id}` ),
                quote: ( id: number ) => url( `/dashboard/devis/${id}` ),
                invoice: ( id: number ) => url( `/dashboard/factures/${id}` ),
            },
            columns: [
                { key: 'select', label: '' },
                { key: 'code', label: 'N° BL' },
                { key: 'customer', label: 'Client' },
                { key: 'delivery_date', label: 'Date' },
                { key: 'source', label: 'Origine' },
                { key: 'items_count', label: 'Articles', align: 'right' },
                { key: 'total', label: 'Valeur', align: 'right' },
                { key: 'status', label: 'Statut' },
                { key: 'actions', label: '', align: 'right' },
            ],
            tabs: [
                { value: '', label: 'Tous' },
                { value: 'draft', label: 'Brouillons' },
                { value: 'partial', label: 'Partiels' },
                { value: 'delivered', label: 'Livrés' },
                { value: 'invoiced', label: 'Facturés' },
                { value: 'cancelled', label: 'Annulés' },
            ],
        };
    },
    methods: {
        money, date, openPdf,
        onLoaded( response ) {
            this.counts = response.counts || {};
        },
        async invoiceSelected() {
            if ( ! await confirmAction( 'Facturer les BL', `Créer une facture regroupant ${this.selected.length} bon(s) de livraison ? Ils doivent appartenir au même client.` ) ) {
                return;
            }
            try {
                const result = await api( 'post', url( '/api/hdental/delivery-notes/invoice' ), { delivery_note_ids: this.selected } );
                notifySuccess( result.message );
                window.location.href = url( `/dashboard/factures/${result.data.order_id}` );
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
