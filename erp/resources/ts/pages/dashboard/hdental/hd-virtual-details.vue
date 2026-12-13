<template>
    <div>
        <div v-if="! document" class="py-24"><hd-spinner :size="34" label="Chargement…"></hd-spinner></div>
        <template v-else>
            <hd-page-header :title="( document.type === 'delivery' ? 'BL virtuel ' : 'Facture virtuelle ' ) + document.number" :subtitle="'Émis le ' + date( document.issue_date ) + ' · ' + document.customer.name" :breadcrumb="[ { label: document.type === 'delivery' ? 'BL virtuels' : 'Factures virtuelles', url: url( `/dashboard/virtuel?type=${document.type}` ) }, { label: document.number } ]">
                <template #actions>
                    <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/virtuel/' + document.id )"><i class="las la-file-pdf"></i> PDF</button>
                    <button v-if="document.type === 'delivery'" type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/virtuel/' + document.id + '?sans_prix=1' )"><i class="las la-file-alt"></i> PDF sans prix</button>
                    <a :href="url( `/dashboard/virtuel/nouveau?type=${document.type}&copie=${document.id}` )" class="hd-btn"><i class="las la-copy"></i> Dupliquer</a>
                    <a v-if="document.status !== 'cancelled'" :href="url( `/dashboard/virtuel/${document.id}/modifier` )" class="hd-btn primary virtual-accent"><i class="las la-pen"></i> Modifier</a>
                    <button v-if="document.status !== 'cancelled'" type="button" class="hd-btn danger" @click="cancel"><i class="las la-ban"></i> Annuler</button>
                </template>
            </hd-page-header>

            <div class="virtual-banner mb-5"><i class="las la-clone"></i> Document virtuel : n'a modifié ni le stock, ni les ventes, ni les paiements.<span v-if="document.status === 'cancelled'" class="ml-auto hd-badge red">Annulé</span></div>

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="xl:col-span-8 hd-card p-6">
                    <table class="hd-table">
                        <thead><tr><th>Désignation</th><th class="num">Qté</th><th class="num">P.U. HT</th><th class="num">Remise</th><th class="num">Total HT</th></tr></thead>
                        <tbody>
                            <tr v-for="item of document.items" :key="item.id">
                                <td><div class="font-semibold">{{ item.name }}</div><div class="text-xs hd-muted">Réf. {{ item.sku || '—' }}<template v-if="item.unit_name"> · {{ item.unit_name }}</template></div></td>
                                <td class="num">{{ number( item.quantity, 3 ) }}</td>
                                <td class="num">{{ money( item.unit_price ) }}</td>
                                <td class="num">{{ item.discount_percentage > 0 ? number( item.discount_percentage, 2 ) + ' %' : '—' }}</td>
                                <td class="num font-semibold">{{ money( item.total ) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <dl class="flex flex-col gap-2 text-[14px] mt-4 ml-auto max-w-sm">
                        <div class="flex justify-between"><dt class="hd-muted">Sous-total</dt><dd>{{ money( document.totals.subtotal ) }}</dd></div>
                        <div v-if="document.totals.discount_amount > 0" class="flex justify-between"><dt class="hd-muted">Remise</dt><dd class="text-[#dc2626]">− {{ money( document.totals.discount_amount ) }}</dd></div>
                        <template v-if="document.totals.tax_rate > 0">
                            <div class="flex justify-between"><dt class="hd-navy font-semibold">Total HT</dt><dd class="font-semibold">{{ money( document.totals.total_without_tax ) }}</dd></div>
                            <div class="flex justify-between"><dt class="hd-muted">TVA {{ document.totals.tax_rate }} %</dt><dd>+ {{ money( document.totals.tax_amount ) }}</dd></div>
                        </template>
                        <div class="flex justify-between items-center pt-3 hd-divider"><dt class="font-bold">{{ document.totals.tax_rate > 0 ? 'Total TTC' : 'Total' }}</dt><dd class="text-[22px] font-bold text-[#d91c1c]">{{ money( document.totals.total ) }}</dd></div>
                    </dl>
                </div>
                <div class="xl:col-span-4 flex flex-col gap-5">
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Client</h2>
                        <div class="font-semibold hd-navy">{{ document.customer.name }}</div>
                        <div v-if="document.customer.phone" class="text-[13px] hd-muted">{{ document.customer.phone }}</div>
                    </div>
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Suivi</h2>
                        <ul class="text-sm flex flex-col gap-2">
                            <li class="flex justify-between"><span class="hd-muted">Créé le</span><span>{{ date( document.created_at, true ) }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Par</span><span>{{ document.author || '—' }}</span></li>
                            <li v-if="document.due_date" class="flex justify-between"><span class="hd-muted">Échéance</span><span>{{ date( document.due_date ) }}</span></li>
                            <li v-if="document.type === 'invoice'" class="flex justify-between"><span class="hd-muted">Montant réglé (affiché)</span><span>{{ money( document.paid ) }}</span></li>
                            <li v-if="document.notes" class="flex flex-col"><span class="hd-muted">Notes</span><span>{{ document.notes }}</span></li>
                        </ul>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import { api, url, money, number, date, openPdf, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-virtual-details',
    components: { HdPageHeader, HdSpinner },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return { document: null as any };
    },
    async mounted() {
        await this.load();
    },
    methods: {
        url, money, number, date, openPdf,
        async load() {
            try {
                this.document = await api( 'get', url( `/api/hdental/virtual/${this.props.id}` ) );
            } catch ( error ) {
                notifyError( error );
            }
        },
        async cancel() {
            if ( ! await confirmAction( 'Annuler le document', `Annuler ${this.document.number} ? Il reste dans la liste, marqué « Annulé ».`, { confirmLabel: 'Annuler le document', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'delete', url( `/api/hdental/virtual/${this.document.id}` ) );
                notifySuccess( result.message );
                await this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
<style scoped>
.virtual-banner { display: flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 12px; background: #fdecec; color: #991b1b; border: 1px solid #f8c4c4; font-size: 13.5px; font-weight: 600; }
.virtual-accent { background: #d91c1c !important; border-color: #d91c1c !important; }
</style>
