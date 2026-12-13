<template>
    <div>
        <div v-if="! note" class="py-24"><hd-spinner :size="34" label="Chargement du bon de livraison…"></hd-spinner></div>
        <template v-else>
            <hd-page-header :title="'Bon de livraison ' + note.code" :subtitle="'Livraison du ' + date( note.delivery_date )" :breadcrumb="[ { label: 'Bons de livraison', url: links.list }, { label: note.code } ]">
                <template #badge><hd-badge type="delivery" :value="note.status"></hd-badge></template>
                <template #actions>
                    <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/bl/' + note.id )"><i class="las la-file-pdf text-[#dc2626]"></i> BL PDF</button>
                    <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/bl/' + note.id + '?sans_prix=1' )"><i class="las la-file-pdf"></i> BL sans prix</button>
                    <a v-if="note.editable && note.can_edit" :href="links.edit" class="hd-btn"><i class="las la-pen"></i> Modifier</a>
                </template>
            </hd-page-header>

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="xl:col-span-8 flex flex-col gap-5">
                    <div class="hd-card p-5 flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold hd-navy mr-2">Actions :</span>
                        <button v-if="note.status === 'draft'" type="button" class="hd-btn sm primary" @click="validate"><i class="las la-check-circle"></i> Valider la livraison</button>
                        <button v-if="canInvoice" type="button" class="hd-btn sm primary" @click="invoice"><i class="las la-file-invoice"></i> Facturer ce BL</button>
                        <a v-if="note.status === 'partial' && ( note.quote_id || note.order_id )" :href="links.complement" class="hd-btn sm"><i class="las la-truck"></i> Livrer le reste</a>
                        <span class="flex-auto"></span>
                        <button v-if="[ 'partial', 'delivered' ].includes( note.status ) && ! note.invoice" type="button" class="hd-btn sm danger" @click="cancel"><i class="las la-undo"></i> Annuler (retour stock)</button>
                        <button v-if="note.status === 'draft'" type="button" class="hd-btn sm danger" @click="remove"><i class="las la-trash"></i> Supprimer</button>
                        <a v-if="note.invoice && [ 'invoiced', 'partial', 'delivered' ].includes( note.status )" :href="links.invoice( note.invoice.order_id ) + '?action=retour'" class="hd-btn sm" title="Le client rend des produits : retour sur la facture (stock, remboursement ou avoir)"><i class="las la-undo-alt"></i> Retour de marchandise</a>
                        <a v-else-if="[ 'partial', 'delivered' ].includes( note.status ) && note.can_edit" :href="links.edit" class="hd-btn sm" title="Le client rend des produits : réduisez les quantités livrées, le stock est réintégré"><i class="las la-undo-alt"></i> Retour de marchandise</a>
                        <span v-if="note.invoice" class="text-sm">Facture : <a :href="links.invoice( note.invoice.order_id )" class="hd-link">{{ note.invoice.number }}</a></span>
                    </div>

                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Articles</h2>
                        <div class="overflow-x-auto -mx-2">
                            <table class="hd-table">
                                <thead><tr><th>Désignation</th><th class="num">Commandée</th><th class="num">Livrée</th><th class="num">Reste</th><th class="num">P.U.</th><th class="num">Montant</th></tr></thead>
                                <tbody>
                                    <tr v-for="item of note.items" :key="item.id">
                                        <td><div class="font-semibold">{{ item.name }}</div><div class="text-xs hd-muted">Réf. {{ item.sku || '—' }} · {{ item.unit_name }}</div></td>
                                        <td class="num">{{ number( item.quantity_ordered, 3 ) }}</td>
                                        <td class="num font-semibold">{{ number( item.quantity_delivered, 3 ) }}</td>
                                        <td class="num" :class="item.quantity_remaining > 0 ? 'text-[#f0600a] font-semibold' : 'text-[#0e9f6e]'">{{ number( item.quantity_remaining, 3 ) }}</td>
                                        <td class="num">{{ money( item.unit_price ) }}</td>
                                        <td class="num font-semibold">{{ money( item.total ) }}</td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr><td colspan="5">Valeur livrée{{ note.tax && note.tax.tax_rate > 0 ? ' HT' : '' }}</td><td class="num">{{ money( note.total ) }}</td></tr>
                                    <template v-if="note.tax && note.tax.tax_rate > 0">
                                        <tr><td colspan="5">TVA {{ note.tax.tax_rate }} %</td><td class="num">+ {{ money( note.tax.tax_amount ) }}</td></tr>
                                        <tr><td colspan="5"><strong>Total TTC</strong></td><td class="num"><strong>{{ money( note.tax.total ) }}</strong></td></tr>
                                    </template>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <div v-if="note.notes" class="hd-card p-6 text-sm"><div class="hd-label">Observations</div><p class="whitespace-pre-line">{{ note.notes }}</p></div>

                    <div v-if="note.revisions && note.revisions.length" class="hd-card p-6">
                        <h2 class="hd-card-title mb-3 flex items-center gap-2"><i class="las la-history text-xl text-[#f0600a]"></i> Historique des modifications</h2>
                        <ol class="flex flex-col gap-3">
                            <li v-for="revision of note.revisions" :key="revision.id" class="rounded-xl border border-[#e8edf7] p-4">
                                <div class="flex items-center justify-between gap-3 flex-wrap">
                                    <span class="font-semibold hd-navy">Modification n° {{ revision.revision }}</span>
                                    <span class="text-[13px] hd-muted">{{ date( revision.date, true ) }} · {{ revision.author || '—' }}</span>
                                </div>
                                <p class="text-[14px] mt-1">{{ revision.reason }}</p>
                                <p class="text-[13px] hd-muted mt-1">Valeur livrée : {{ money( revision.total_before ) }} → <strong class="text-[#0b56f0]">{{ money( revision.total_after ) }}</strong><template v-if="revision.linked && revision.linked.invoice"> · facture {{ revision.linked.invoice }} mise à jour</template></p>
                            </li>
                        </ol>
                    </div>
                </div>

                <div class="xl:col-span-4 flex flex-col gap-5">
                    <hd-customer-card :customer="note.customer" label="Livré à"></hd-customer-card>
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Livraison</h2>
                        <ul class="text-sm flex flex-col gap-2">
                            <li class="flex justify-between gap-3"><span class="hd-muted">Origine</span>
                                <a v-if="note.quote" :href="links.quote( note.quote.id )" class="hd-link">Devis {{ note.quote.code }}</a>
                                <a v-else-if="note.order_id && note.invoice" :href="links.invoice( note.order_id )" class="hd-link">Facture {{ note.invoice.number }}</a>
                                <span v-else>Livraison directe</span>
                            </li>
                            <li v-if="note.delivery_address" class="flex justify-between gap-3"><span class="hd-muted">Adresse</span><span class="text-right">{{ note.delivery_address }}</span></li>
                            <li v-if="note.recipient_name" class="flex justify-between"><span class="hd-muted">Réceptionnaire</span><span>{{ note.recipient_name }}</span></li>
                            <li v-if="note.driver_name" class="flex justify-between"><span class="hd-muted">Livreur</span><span>{{ note.driver_name }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Stock</span><span>{{ note.stock_moved ? 'Sorti par ce BL' : ( note.status === 'draft' ? 'Non sorti (brouillon)' : 'Géré par la facture' ) }}</span></li>
                            <li v-if="note.validated_at" class="flex justify-between"><span class="hd-muted">Validé le</span><span>{{ date( note.validated_at, true ) }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Créé par</span><span>{{ note.author || '—' }}</span></li>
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
import HdBadge from './components/HdBadge.vue';
import HdCustomerCard from './components/HdCustomerCard.vue';
import { api, url, money, number, date, openPdf, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-delivery-note-details',
    components: { HdPageHeader, HdSpinner, HdBadge, HdCustomerCard },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const id = this.props.id;
        return {
            note: null as any,
            links: {
                list: url( '/dashboard/bons-de-livraison' ),
                edit: url( `/dashboard/bons-de-livraison/${id}/modifier` ),
                complement: '',
                quote: ( quoteId: number ) => url( `/dashboard/devis/${quoteId}` ),
                invoice: ( orderId: number ) => url( `/dashboard/factures/${orderId}` ),
            },
        };
    },
    computed: {
        canInvoice() {
            return this.note && [ 'partial', 'delivered' ].includes( this.note.status ) && ! this.note.invoice && ! this.note.order_id;
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        money, number, date, openPdf,
        async load() {
            try {
                this.note = await api( 'get', url( `/api/hdental/delivery-notes/${this.props.id}` ) );
                this.links.complement = url( `/dashboard/bons-de-livraison/nouveau?${this.note.quote_id ? 'quote_id=' + this.note.quote_id : 'order_id=' + this.note.order_id}` );
            } catch ( error ) {
                notifyError( error );
            }
        },
        async run( title: string, message: string, method: 'post' | 'delete', endpoint: string, after?: ( result: any ) => void ) {
            if ( ! await confirmAction( title, message ) ) {
                return;
            }
            try {
                const result = await api( method, url( endpoint ) );
                notifySuccess( result.message );
                after ? after( result ) : this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
        validate() {
            this.run( 'Valider la livraison', 'Les quantités livrées vont sortir du stock. Continuer ?', 'post', `/api/hdental/delivery-notes/${this.note.id}/validate` );
        },
        cancel() {
            this.run( 'Annuler le bon de livraison', 'Le BL sera annulé et les quantités retournées en stock. Continuer ?', 'post', `/api/hdental/delivery-notes/${this.note.id}/cancel` );
        },
        remove() {
            this.run( 'Supprimer le brouillon', 'Ce bon de livraison sera supprimé définitivement.', 'delete', `/api/hdental/delivery-notes/${this.note.id}`, () => ( window.location.href = this.links.list ) );
        },
        async invoice() {
            if ( ! await confirmAction( 'Facturer ce BL', `Émettre une facture pour les quantités livrées du BL ${this.note.code} ?` ) ) {
                return;
            }
            try {
                const result = await api( 'post', url( '/api/hdental/delivery-notes/invoice' ), { delivery_note_ids: [ this.note.id ] } );
                notifySuccess( result.message );
                window.location.href = url( `/dashboard/factures/${result.data.order_id}` );
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
