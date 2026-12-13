<template>
    <div>
        <hd-page-header :title="type === 'delivery' ? 'BL virtuels' : 'Factures virtuelles'" subtitle="Édition virtuelle : mêmes clients, produits et modèle que les vrais documents, sans effet sur le stock, les ventes ni les paiements.">
            <template #actions>
                <a :href="url( `/dashboard/virtuel/nouveau?type=${type}` )" class="hd-btn primary virtual-accent"><i class="las la-plus"></i> {{ type === 'delivery' ? 'Nouveau BL' : 'Nouvelle facture' }}</a>
            </template>
        </hd-page-header>

        <div class="virtual-banner mb-5"><i class="las la-clone"></i> Documents virtuels — numérotation séparée ({{ type === 'delivery' ? 'BLV' : 'FV' }}-…), aucun mouvement de stock.</div>

        <hd-data-list
            ref="list"
            endpoint="/api/hdental/virtual"
            :columns="columns"
            :tabs="tabs"
            tab-param="type"
            :initial-tab="type"
            :row-url="row => url( '/dashboard/virtuel/' + row.id )"
            search-placeholder="Numéro, client…"
            empty-text="Aucun document virtuel."
            empty-icon="la-clone"
            @loaded="onLoaded">
            <template #cell-number="{ row }">
                <div class="hd-cell-main">{{ row.number }}</div>
                <div class="hd-cell-sub">{{ row.items_count }} ligne(s) · {{ row.author || '—' }}</div>
            </template>
            <template #cell-customer="{ row }">{{ row.customer.name }}</template>
            <template #cell-issue_date="{ row }">{{ date( row.issue_date ) }}</template>
            <template #cell-total="{ row }">
                <div class="font-semibold">{{ money( row.total ) }}</div>
                <div v-if="row.tax_rate > 0" class="hd-cell-sub">TTC (TVA {{ row.tax_rate }} %)</div>
            </template>
            <template #cell-status="{ row }">
                <span class="hd-badge" :class="row.status === 'cancelled' ? 'red' : 'green'">{{ row.status === 'cancelled' ? 'Annulé' : ( row.type === 'delivery' ? 'Livré' : 'Émise' ) }}</span>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <button type="button" class="hd-btn sm" @click="openPdf( '/dashboard/documents/virtuel/' + row.id )"><i class="las la-file-pdf"></i> PDF</button>
                </div>
            </template>
        </hd-data-list>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdDataList from './components/HdDataList.vue';
import { url, money, date, openPdf } from './shared';

export default {
    name: 'hd-virtual-list',
    components: { HdPageHeader, HdDataList },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            type: this.props.type === 'delivery' ? 'delivery' : 'invoice',
            counts: { invoice: 0, delivery: 0 },
            columns: [
                { key: 'number', label: 'Numéro' },
                { key: 'customer', label: 'Client' },
                { key: 'issue_date', label: 'Date' },
                { key: 'total', label: 'Montant', align: 'right' },
                { key: 'status', label: 'Statut' },
                { key: 'actions', label: '', align: 'right' },
            ],
        };
    },
    computed: {
        tabs() {
            return [
                { value: 'invoice', label: 'Factures', count: this.counts.invoice },
                { value: 'delivery', label: 'Bons de livraison', count: this.counts.delivery },
            ];
        },
    },
    methods: {
        url, money, date, openPdf,
        onLoaded( response ) {
            if ( response.counts ) {
                this.counts = response.counts;
            }
            const active = ( this.$refs.list as any )?.activeTab;
            if ( active && active !== this.type ) {
                this.type = active;
                history.replaceState( null, '', `?type=${active}` );
            }
        },
    },
};
</script>
<style scoped>
.virtual-banner { display: flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 12px; background: #fdecec; color: #991b1b; border: 1px solid #f8c4c4; font-size: 13.5px; font-weight: 600; }
.virtual-accent { background: #d91c1c !important; border-color: #d91c1c !important; }
</style>
