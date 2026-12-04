<template>
    <div>
        <div v-if="! invoice" class="py-24"><hd-spinner :size="34" label="Chargement de la facture…"></hd-spinner></div>
        <template v-else>
            <hd-page-header :title="invoice.is_invoice ? 'Facture ' + invoice.number : 'Vente ' + invoice.code" :subtitle="'Émise le ' + date( invoice.issue_date ) + ( invoice.due_date ? ' · échéance ' + date( invoice.due_date ) : '' )" :breadcrumb="[ { label: 'Factures', url: links.list }, { label: invoice.number || invoice.code } ]">
                <template #badge><hd-badge type="invoice" :value="invoice.status"></hd-badge></template>
                <template #actions>
                    <button v-if="invoice.is_invoice" type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/facture/' + invoice.id )"><i class="las la-file-pdf text-[#dc2626]"></i> Facture PDF</button>
                    <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/ticket/' + invoice.id )"><i class="las la-receipt"></i> Ticket</button>
                    <button v-if="! invoice.is_invoice && invoice.status !== 'void'" type="button" class="hd-btn soft" @click="register"><i class="las la-file-invoice"></i> Générer une facture</button>
                    <a v-if="invoice.status !== 'void'" :href="links.delivery" class="hd-btn"><i class="las la-truck"></i> Bon de livraison</a>
                    <button v-if="invoice.due > 0 && invoice.status !== 'void'" type="button" class="hd-btn primary" @click="paymentOpen = true"><i class="las la-plus"></i> Enregistrer un paiement</button>
                </template>
            </hd-page-header>

            <div class="hd-stat-grid mb-5">
                <hd-stat-tile label="Montant total" :value="money( invoice.total )" icon="la-file-invoice" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="Déjà payé" :value="money( invoice.paid )" icon="la-check-circle" tone="green"></hd-stat-tile>
                <hd-stat-tile label="Reste à payer" :value="money( invoice.due )" icon="la-hourglass-half" :tone="invoice.due > 0 ? 'orange' : 'green'"></hd-stat-tile>
                <hd-stat-tile label="Échéance" :value="date( invoice.due_date )" :hint="invoice.status === 'overdue' ? 'En retard' : ''" icon="la-calendar" :tone="invoice.status === 'overdue' ? 'red' : 'indigo'"></hd-stat-tile>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="xl:col-span-8 flex flex-col gap-5">
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Détail</h2>
                        <div class="overflow-x-auto -mx-2">
                            <table class="hd-table">
                                <thead><tr><th>Désignation</th><th class="num">Qté</th><th class="num">P.U.</th><th class="num">Remise</th><th class="num">Total</th></tr></thead>
                                <tbody>
                                    <tr v-for="item of invoice.items" :key="item.id">
                                        <td><div class="font-semibold">{{ item.name }}</div><div class="text-xs hd-muted">{{ item.unit_name }}</div></td>
                                        <td class="num">{{ number( item.quantity, 3 ) }}</td>
                                        <td class="num">{{ money( item.unit_price ) }}</td>
                                        <td class="num">{{ item.discount_percentage > 0 ? number( item.discount_percentage, 2 ) + ' %' : '—' }}</td>
                                        <td class="num font-semibold">{{ money( item.total ) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <dl class="flex flex-col gap-2 text-[14px] mt-4 ml-auto max-w-sm">
                            <div class="flex justify-between"><dt class="hd-muted">Sous-total</dt><dd>{{ money( invoice.subtotal ) }}</dd></div>
                            <div v-if="invoice.discount > 0" class="flex justify-between"><dt class="hd-muted">Remise</dt><dd class="text-[#dc2626]">− {{ money( invoice.discount ) }}</dd></div>
                            <template v-if="invoice.tax.tax_rate > 0">
                                <div class="flex justify-between"><dt class="hd-muted">Total HT</dt><dd>{{ money( invoice.tax.total_without_tax ) }}</dd></div>
                                <div class="flex justify-between"><dt class="hd-muted">TVA {{ invoice.tax.tax_rate }} % (incluse)</dt><dd>{{ money( invoice.tax.tax_amount ) }}</dd></div>
                            </template>
                            <div class="flex justify-between items-center pt-3 hd-divider"><dt class="font-bold">Total</dt><dd class="text-[22px] font-bold text-[#0b56f0]">{{ money( invoice.total ) }}</dd></div>
                        </dl>
                    </div>

                    <div class="hd-card p-6">
                        <div class="flex items-center justify-between mb-3">
                            <h2 class="hd-card-title">Paiements</h2>
                            <button v-if="invoice.due > 0 && invoice.status !== 'void'" type="button" class="hd-btn sm soft" @click="paymentOpen = true"><i class="las la-plus"></i> Ajouter</button>
                        </div>
                        <div v-if="invoice.payments.length === 0" class="hd-empty"><i class="las la-money-bill-wave"></i>Aucun paiement enregistré.</div>
                        <table v-else class="hd-table">
                            <thead><tr><th>Reçu</th><th>Date</th><th>Mode</th><th>Référence</th><th class="num">Montant</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="payment of invoice.payments" :key="payment.id">
                                    <td class="font-semibold text-[#0b56f0]">{{ payment.receipt_number || '—' }}</td>
                                    <td>{{ date( payment.date ) }}</td>
                                    <td>{{ payment.label }}</td>
                                    <td>{{ [ payment.reference, payment.bank ].filter( Boolean ).join( ' · ' ) || '—' }}</td>
                                    <td class="num font-semibold">{{ money( payment.value ) }}</td>
                                    <td class="num"><button type="button" class="hd-btn sm ghost" @click="openPdf( '/dashboard/documents/recu/' + payment.id )" aria-label="Reçu PDF"><i class="las la-file-pdf text-[#dc2626]"></i></button></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="xl:col-span-4 flex flex-col gap-5">
                    <hd-customer-card :customer="invoice.customer" label="Facturé à">
                        <div v-if="invoice.customer.owed_amount > 0" class="mt-4 rounded-xl bg-[#fff5ec] px-4 py-3 text-sm"><span class="hd-muted">Solde dû total du client :</span> <strong class="text-[#f0600a]">{{ money( invoice.customer.owed_amount ) }}</strong></div>
                    </hd-customer-card>
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Références</h2>
                        <ul class="text-sm flex flex-col gap-2">
                            <li class="flex justify-between"><span class="hd-muted">N° de vente</span><span>{{ invoice.code }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Origine</span><span>{{ sourceLabel }}</span></li>
                            <li v-if="invoice.source_quote" class="flex justify-between"><span class="hd-muted">Devis</span><a :href="links.quote( invoice.source_quote.id )" class="hd-link">{{ invoice.source_quote.code }}</a></li>
                            <li v-for="note of invoice.delivery_notes" :key="note.id" class="flex justify-between"><span class="hd-muted">BL</span><a :href="links.deliveryNote( note.id )" class="hd-link">{{ note.code }}</a></li>
                            <li class="flex justify-between"><span class="hd-muted">Vendeur</span><span>{{ invoice.author || '—' }}</span></li>
                        </ul>
                        <div v-if="invoice.notes" class="mt-4 pt-4 hd-divider text-sm"><div class="hd-label">Notes</div><p class="whitespace-pre-line">{{ invoice.notes }}</p></div>
                    </div>
                </div>
            </div>

            <hd-payment-modal v-model="paymentOpen" :order-id="invoice.id" :due="invoice.due" :payment-types="paymentTypes" @saved="load"></hd-payment-modal>
        </template>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdBadge from './components/HdBadge.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdCustomerCard from './components/HdCustomerCard.vue';
import HdPaymentModal from './components/HdPaymentModal.vue';
import { api, url, money, number, date, openPdf, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-invoice-details',
    components: { HdPageHeader, HdSpinner, HdBadge, HdStatTile, HdCustomerCard, HdPaymentModal },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const id = this.props.id;
        return {
            invoice: null as any,
            paymentOpen: false,
            paymentTypes: [] as any[],
            links: {
                list: url( '/dashboard/factures' ),
                delivery: url( `/dashboard/bons-de-livraison/nouveau?order_id=${id}` ),
                quote: ( quoteId: number ) => url( `/dashboard/devis/${quoteId}` ),
                deliveryNote: ( noteId: number ) => url( `/dashboard/bons-de-livraison/${noteId}` ),
            },
        };
    },
    computed: {
        sourceLabel() {
            return { direct: 'Facture directe', quote: 'Devis', delivery: 'Bons de livraison', pos: 'Vente comptoir (POS)' }[ this.invoice.source ] || 'Vente comptoir (POS)';
        },
    },
    async mounted() {
        this.load();
        const options = await api( 'get', url( '/api/hdental/catalog/options' ) );
        this.paymentTypes = options.payment_types;
    },
    methods: {
        money, number, date, openPdf,
        async load() {
            try {
                this.invoice = await api( 'get', url( `/api/hdental/invoices/${this.props.id}` ) );
            } catch ( error ) {
                notifyError( error );
            }
        },
        async register() {
            if ( ! await confirmAction( 'Générer une facture', 'Attribuer un numéro de facture légal à cette vente comptoir ?' ) ) {
                return;
            }
            try {
                const result = await api( 'post', url( `/api/hdental/invoices/${this.invoice.id}/register` ) );
                notifySuccess( result.message );
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
