<template>
    <div>
        <div v-if="! quote" class="py-24"><hd-spinner :size="34" label="Chargement du devis…"></hd-spinner></div>
        <template v-else>
            <hd-page-header :title="'Devis ' + quote.code" :subtitle="'Émis le ' + date( quote.issue_date ) + ' · valable jusqu\'au ' + date( quote.valid_until )" :breadcrumb="[ { label: 'Devis', url: links.list }, { label: quote.code } ]">
                <template #badge><hd-badge type="quote" :value="quote.status"></hd-badge></template>
                <template #actions>
                    <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/devis/' + quote.id )"><i class="las la-file-pdf text-[#dc2626]"></i> Devis PDF</button>
                    <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/devis/' + quote.id + '?proforma=1' )"><i class="las la-file-pdf"></i> Proforma</button>
                    <a v-if="quote.editable" :href="links.edit" class="hd-btn"><i class="las la-pen"></i> Modifier</a>
                    <button type="button" class="hd-btn" @click="duplicate"><i class="las la-copy"></i> Dupliquer</button>
                </template>
            </hd-page-header>

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="xl:col-span-8 flex flex-col gap-5">
                    <div v-if="! quote.invoice" class="hd-card p-5 flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold hd-navy mr-2">Actions :</span>
                        <button v-if="quote.status === 'draft'" type="button" class="hd-btn sm soft" @click="setStatus( 'sent' )"><i class="las la-paper-plane"></i> Marquer envoyé</button>
                        <button v-if="[ 'draft', 'sent', 'expired' ].includes( quote.status )" type="button" class="hd-btn sm success" @click="setStatus( 'accepted' )"><i class="las la-check"></i> Accepté</button>
                        <button v-if="[ 'draft', 'sent', 'accepted', 'expired' ].includes( quote.status )" type="button" class="hd-btn sm danger" @click="setStatus( 'refused' )"><i class="las la-times"></i> Refusé</button>
                        <span class="flex-auto"></span>
                        <a v-if="quote.status !== 'refused' && hasRemaining" :href="links.delivery" class="hd-btn sm"><i class="las la-truck"></i> Créer un bon de livraison</a>
                        <button v-if="quote.status !== 'refused'" type="button" class="hd-btn sm primary" @click="convertOpen = true"><i class="las la-file-invoice"></i> Convertir en facture</button>
                    </div>
                    <div v-else class="hd-card p-5 flex items-center gap-3 text-sm">
                        <i class="las la-check-circle text-2xl text-[#0e9f6e]"></i>
                        <span>Ce devis a été facturé : <a :href="links.invoice( quote.invoice.order_id )" class="hd-link">{{ quote.invoice.number }}</a></span>
                    </div>

                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Produits</h2>
                        <div class="overflow-x-auto -mx-2">
                            <table class="hd-table">
                                <thead><tr><th>Désignation</th><th class="num">Qté</th><th class="num">P.U.</th><th class="num">Remise</th><th class="num">Total</th><th class="num">Livré</th></tr></thead>
                                <tbody>
                                    <tr v-for="item of quote.items" :key="item.id">
                                        <td><div class="font-semibold">{{ item.name }}</div><div class="text-xs hd-muted">Réf. {{ item.sku || '—' }} · {{ item.unit_name }}</div></td>
                                        <td class="num">{{ number( item.quantity, 3 ) }}</td>
                                        <td class="num">{{ money( item.unit_price ) }}</td>
                                        <td class="num">{{ item.discount_percentage > 0 ? number( item.discount_percentage, 2 ) + ' %' : '—' }}</td>
                                        <td class="num font-semibold">{{ money( item.total ) }}</td>
                                        <td class="num">
                                            <span :class="delivered( item ) >= item.quantity ? 'text-[#0e9f6e] font-semibold' : ( delivered( item ) > 0 ? 'text-[#f0600a] font-semibold' : 'hd-muted' )">{{ number( delivered( item ), 3 ) }} / {{ number( item.quantity, 3 ) }}</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div v-if="quote.notes || quote.terms" class="hd-card p-6 text-sm flex flex-col gap-3">
                        <div v-if="quote.notes"><div class="hd-label">Notes</div><p class="whitespace-pre-line">{{ quote.notes }}</p></div>
                        <div v-if="quote.terms"><div class="hd-label">Conditions</div><p class="whitespace-pre-line hd-muted">{{ quote.terms }}</p></div>
                    </div>
                </div>

                <div class="xl:col-span-4 flex flex-col gap-5">
                    <hd-customer-card :customer="quote.customer"></hd-customer-card>
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Montants</h2>
                        <dl class="flex flex-col gap-2 text-[14px]">
                            <div class="flex justify-between"><dt class="hd-muted">Sous-total</dt><dd>{{ money( quote.subtotal ) }}</dd></div>
                            <div v-if="quote.discount_amount > 0" class="flex justify-between"><dt class="hd-muted">Remise</dt><dd class="text-[#dc2626]">− {{ money( quote.discount_amount ) }}</dd></div>
                            <template v-if="quote.tax_rate > 0">
                                <div class="flex justify-between"><dt class="hd-navy font-semibold">Total HT</dt><dd class="font-semibold">{{ money( quote.subtotal - quote.discount_amount ) }}</dd></div>
                                <div class="flex justify-between"><dt class="hd-muted">TVA {{ quote.tax_rate }} %</dt><dd>+ {{ money( quote.tax_amount ) }}</dd></div>
                            </template>
                            <div class="flex justify-between items-center pt-3 hd-divider"><dt class="font-bold">{{ quote.tax_rate > 0 ? 'Total TTC' : 'Total' }}</dt><dd class="text-[22px] font-bold text-[#0b56f0]">{{ money( quote.total ) }}</dd></div>
                        </dl>
                    </div>
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Suivi</h2>
                        <ul class="text-sm flex flex-col gap-2">
                            <li class="flex justify-between"><span class="hd-muted">Créé le</span><span>{{ date( quote.created_at, true ) }}</span></li>
                            <li v-if="quote.sent_at" class="flex justify-between"><span class="hd-muted">Envoyé le</span><span>{{ date( quote.sent_at, true ) }}</span></li>
                            <li v-if="quote.accepted_at" class="flex justify-between"><span class="hd-muted">Accepté le</span><span>{{ date( quote.accepted_at, true ) }}</span></li>
                            <li v-if="quote.refused_at" class="flex justify-between"><span class="hd-muted">Refusé le</span><span>{{ date( quote.refused_at, true ) }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Établi par</span><span>{{ quote.author || '—' }}</span></li>
                        </ul>
                        <div v-if="quote.delivery_notes.length" class="mt-4 pt-4 hd-divider">
                            <div class="hd-label">Bons de livraison</div>
                            <a v-for="note of quote.delivery_notes" :key="note.id" :href="links.deliveryNote( note.id )" class="flex items-center justify-between py-1.5 text-sm hover:underline">
                                <span class="font-semibold text-[#0b56f0]">{{ note.code }}</span>
                                <hd-badge type="delivery" :value="note.status"></hd-badge>
                            </a>
                        </div>
                    </div>
                    <button v-if="! quote.invoice && quote.delivery_notes.length === 0" type="button" class="hd-btn danger w-full" @click="remove"><i class="las la-trash"></i> Supprimer le devis</button>
                </div>
            </div>

            <hd-modal v-model="convertOpen" title="Convertir en facture" :subtitle="'Total : ' + money( quote.total )">
                <p class="text-sm text-[#36406e] mb-4">Une facture sera émise pour l'intégralité du devis. Les quantités déjà livrées par BL sont reprises sans double sortie de stock.</p>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2"><label class="hd-label" for="cv_due">Échéance</label><input id="cv_due" type="date" class="hd-input" v-model="convert.due_date" /></div>
                    <div>
                        <label class="hd-label">Acompte — mode</label>
                        <hd-select v-model="convert.identifier" :options="paymentTypes.map( type => ({ value: type.identifier, label: type.label }) )"></hd-select>
                    </div>
                    <div><label class="hd-label" for="cv_value">Montant encaissé</label><input id="cv_value" type="number" min="0" step="0.01" class="hd-input text-right" v-model.number="convert.value" /></div>
                </div>
                <template #footer>
                    <button type="button" class="hd-btn" @click="convertOpen = false">Annuler</button>
                    <button type="button" class="hd-btn primary" :disabled="busy" @click="convertToInvoice"><i class="las la-file-invoice"></i> Émettre la facture</button>
                </template>
            </hd-modal>
        </template>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdBadge from './components/HdBadge.vue';
import HdModal from './components/HdModal.vue';
import HdCustomerCard from './components/HdCustomerCard.vue';
import { api, url, money, number, date, openPdf, addDaysIso, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-quote-details',
    components: { HdSelect, HdPageHeader, HdSpinner, HdBadge, HdModal, HdCustomerCard },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const id = this.props.id;
        return {
            quote: null as any,
            busy: false,
            convertOpen: false,
            paymentTypes: [] as any[],
            convert: { due_date: addDaysIso( 30 ), identifier: 'cash-payment', value: 0 },
            links: {
                list: url( '/dashboard/devis' ),
                edit: url( `/dashboard/devis/${id}/modifier` ),
                delivery: url( `/dashboard/bons-de-livraison/nouveau?quote_id=${id}` ),
                invoice: ( orderId: number ) => url( `/dashboard/factures/${orderId}` ),
                deliveryNote: ( noteId: number ) => url( `/dashboard/bons-de-livraison/${noteId}` ),
            },
        };
    },
    computed: {
        hasRemaining() {
            return Object.values( this.quote?.delivery || {} ).some( ( line: any ) => line.remaining > 0 );
        },
    },
    async mounted() {
        this.load();
        const options = await api( 'get', url( '/api/hdental/catalog/options' ) );
        this.paymentTypes = options.payment_types;
        this.convert.due_date = addDaysIso( options.company.invoice_due_days || 30 );
    },
    methods: {
        money, number, date, openPdf,
        delivered( item ) {
            return Number( this.quote.delivery?.[ item.id ]?.delivered || 0 );
        },
        async load() {
            try {
                this.quote = await api( 'get', url( `/api/hdental/quotes/${this.props.id}` ) );
            } catch ( error ) {
                notifyError( error );
            }
        },
        async setStatus( status: string ) {
            const labels = { sent: 'envoyé', accepted: 'accepté', refused: 'refusé' };
            if ( ! await confirmAction( 'Changer le statut', `Marquer le devis ${this.quote.code} comme ${labels[ status ]} ?` ) ) {
                return;
            }
            try {
                const result = await api( 'post', url( `/api/hdental/quotes/${this.quote.id}/status` ), { status } );
                notifySuccess( result.message );
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
        async duplicate() {
            try {
                const result = await api( 'post', url( `/api/hdental/quotes/${this.quote.id}/duplicate` ) );
                notifySuccess( result.message );
                window.location.href = url( `/dashboard/devis/${result.data.id}/modifier` );
            } catch ( error ) {
                notifyError( error );
            }
        },
        async remove() {
            if ( ! await confirmAction( 'Supprimer le devis', `Le devis ${this.quote.code} sera définitivement supprimé. Continuer ?` ) ) {
                return;
            }
            try {
                await api( 'delete', url( `/api/hdental/quotes/${this.quote.id}` ) );
                notifySuccess( 'Devis supprimé.' );
                window.location.href = this.links.list;
            } catch ( error ) {
                notifyError( error );
            }
        },
        async convertToInvoice() {
            this.busy = true;
            try {
                const payments = Number( this.convert.value ) > 0 ? [ { identifier: this.convert.identifier, value: Number( this.convert.value ) } ] : [];
                const result = await api( 'post', url( `/api/hdental/quotes/${this.quote.id}/invoice` ), { due_date: this.convert.due_date, payments } );
                notifySuccess( result.message );
                window.location.href = url( `/dashboard/factures/${result.data.order_id}` );
            } catch ( error ) {
                notifyError( error );
                this.busy = false;
            }
        },
    },
};
</script>
