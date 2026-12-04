<template>
    <div>
        <div v-if="! purchase" class="py-24"><hd-spinner :size="34" label="Chargement de la commande…"></hd-spinner></div>
        <template v-else>
            <hd-page-header :title="'Commande ' + purchase.code" :subtitle="purchase.provider.name + ' · ' + date( purchase.order_date ) + ( purchase.origin === 'import' ? ' · Importation (' + purchase.currency + ')' : ' · Achat local' )" :breadcrumb="[ { label: 'Achats', url: links.list }, { label: purchase.code } ]">
                <template #badge><hd-badge type="purchase" :value="purchase.status"></hd-badge></template>
                <template #actions>
                    <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/commande/' + purchase.id )"><i class="las la-file-pdf text-[#dc2626]"></i> Bon de commande</button>
                    <a v-if="[ 'draft', 'ordered' ].includes( purchase.status )" :href="links.edit" class="hd-btn"><i class="las la-pen"></i> Modifier</a>
                    <button v-if="purchase.status === 'draft'" type="button" class="hd-btn soft" @click="act( 'order', 'Passer la commande', 'Marquer cette commande comme envoyée au fournisseur ?' )"><i class="las la-paper-plane"></i> Commander</button>
                    <button v-if="[ 'ordered', 'partially_received' ].includes( purchase.status )" type="button" class="hd-btn primary" @click="openReception"><i class="las la-dolly"></i> Réceptionner</button>
                </template>
            </hd-page-header>

            <div class="hd-stat-grid mb-5">
                <hd-stat-tile :label="'Marchandises (' + purchase.currency + ')'" :value="number( purchase.subtotal, 2 )" icon="la-box" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="Frais d'approche" :value="money( purchase.total_fees )" :hint="'Transport ' + money( purchase.transport_fees ) + ' · Douane ' + money( purchase.customs_fees )" icon="la-ship" tone="orange"></hd-stat-tile>
                <hd-stat-tile label="Coût total (DA)" :value="money( purchase.total )" icon="la-coins" tone="indigo"></hd-stat-tile>
                <hd-stat-tile label="Réception" :value="Math.round( purchase.progress * 100 ) + ' %'" :hint="purchase.receptions.length + ' réception(s)'" icon="la-check-circle" tone="green"></hd-stat-tile>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="xl:col-span-8 flex flex-col gap-5">
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Commandé vs reçu</h2>
                        <div class="overflow-x-auto -mx-2">
                            <table class="hd-table">
                                <thead><tr><th>Produit</th><th class="num">Commandé</th><th class="num">Reçu</th><th class="num">Reste</th><th class="num">P.U. ({{ purchase.currency }})</th><th class="num">Frais / u.</th><th class="num">Prix de revient</th></tr></thead>
                                <tbody>
                                    <tr v-for="item of purchase.items" :key="item.id">
                                        <td><div class="hd-cell-main min-w-[180px]">{{ item.name }}</div><div class="hd-cell-sub">Réf. {{ item.sku || '—' }} · {{ item.unit_name }}</div></td>
                                        <td class="num">{{ number( item.quantity_ordered ) }}</td>
                                        <td class="num font-semibold" :class="item.quantity_received >= item.quantity_ordered ? 'text-[#0e9f6e]' : ''">{{ number( item.quantity_received ) }}</td>
                                        <td class="num" :class="item.quantity_remaining > 0 ? 'text-[#f0600a] font-semibold' : 'hd-muted'">{{ number( item.quantity_remaining ) }}</td>
                                        <td class="num">{{ number( item.unit_price, 2 ) }}</td>
                                        <td class="num">{{ money( item.fees_per_unit ) }}</td>
                                        <td class="num font-semibold text-[#0b56f0]">{{ money( item.landed_unit_cost ) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3">Réceptions</h2>
                        <div v-if="purchase.receptions.length === 0" class="hd-empty"><i class="las la-dolly"></i>Aucune réception pour cette commande.</div>
                        <div v-for="reception of purchase.receptions" :key="reception.id" class="border border-[#e6ecfa] rounded-2xl p-4 mb-3">
                            <div class="flex items-center justify-between gap-2 flex-wrap mb-2">
                                <div><span class="font-semibold text-[#0b56f0]">{{ reception.code }}</span> <span class="hd-muted text-sm">· {{ date( reception.reception_date ) }}<template v-if="reception.supplier_delivery_reference"> · BL fournisseur {{ reception.supplier_delivery_reference }}</template></span></div>
                                <div class="flex items-center gap-2"><span class="font-semibold">{{ money( reception.total_cost ) }}</span><button type="button" class="hd-btn sm ghost" @click="openPdf( '/dashboard/documents/reception/' + reception.id )" aria-label="Bon de réception PDF"><i class="las la-file-pdf text-[#dc2626]"></i></button></div>
                            </div>
                            <table class="hd-table text-[13px]">
                                <thead><tr><th>Produit</th><th>Lot</th><th>Péremption</th><th class="num">Qté</th><th class="num">Coût u.</th></tr></thead>
                                <tbody>
                                    <tr v-for="( item, index ) of reception.items" :key="index">
                                        <td>{{ item.name }}</td><td>{{ item.lot_number || '—' }}</td><td>{{ date( item.expiration_date ) }}</td><td class="num">{{ number( item.quantity ) }}</td><td class="num">{{ money( item.unit_cost ) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="xl:col-span-4 flex flex-col gap-5">
                    <div class="hd-card p-6">
                        <div class="text-[12px] uppercase tracking-wider font-semibold hd-muted mb-3">Fournisseur</div>
                        <div class="font-bold hd-navy text-[16px]">{{ purchase.provider.name }}</div>
                        <div v-if="purchase.provider.phone" class="text-sm hd-muted"><i class="las la-phone"></i> {{ purchase.provider.phone }}</div>
                        <div v-if="purchase.provider.email" class="text-sm hd-muted"><i class="las la-envelope"></i> {{ purchase.provider.email }}</div>
                        <ul class="text-sm flex flex-col gap-2 mt-4 pt-4 hd-divider">
                            <li class="flex justify-between"><span class="hd-muted">Réf. fournisseur</span><span>{{ purchase.supplier_reference || '—' }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Livraison prévue</span><span>{{ date( purchase.expected_date ) }}</span></li>
                            <li v-if="purchase.currency !== 'DZD'" class="flex justify-between"><span class="hd-muted">Taux de change</span><span>1 {{ purchase.currency }} = {{ number( purchase.exchange_rate, 4 ) }} DA</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Transit</span><span>{{ money( purchase.transit_fees ) }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Autres frais</span><span>{{ money( purchase.other_fees ) }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Répartition</span><span>{{ purchase.fees_allocation === 'quantity' ? 'Par quantité' : 'Par valeur' }}</span></li>
                            <li class="flex justify-between"><span class="hd-muted">Créée par</span><span>{{ purchase.author || '—' }}</span></li>
                        </ul>
                        <div v-if="purchase.notes" class="mt-4 pt-4 hd-divider text-sm whitespace-pre-line">{{ purchase.notes }}</div>
                    </div>
                    <button v-if="[ 'draft', 'ordered' ].includes( purchase.status ) && purchase.receptions.length === 0" type="button" class="hd-btn danger w-full" @click="act( 'cancel', 'Annuler la commande', 'Annuler cette commande fournisseur ?' )"><i class="las la-ban"></i> Annuler la commande</button>
                </div>
            </div>

            <hd-modal v-model="receptionOpen" size="xl" title="Réception de marchandises" subtitle="Saisissez les quantités reçues, le numéro de lot et la date de péremption. Le stock est mis à jour au prix de revient.">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
                    <div><label class="hd-label" for="rc_date">Date de réception</label><input id="rc_date" type="date" class="hd-input" v-model="reception.reception_date" /></div>
                    <div><label class="hd-label" for="rc_ref">BL fournisseur</label><input id="rc_ref" class="hd-input" v-model="reception.supplier_delivery_reference" /></div>
                    <div><label class="hd-label" for="rc_notes">Notes</label><input id="rc_notes" class="hd-input" v-model="reception.notes" /></div>
                </div>
                <div class="overflow-x-auto">
                    <table class="hd-table">
                        <thead><tr><th>Produit</th><th class="num">Reste</th><th class="num w-[110px]">Reçu</th><th class="w-[150px]">N° de lot</th><th class="w-[160px]">Péremption</th></tr></thead>
                        <tbody>
                            <tr v-for="line of reception.items" :key="line.purchase_order_item_id">
                                <td><div class="font-semibold">{{ line.name }}</div><div class="text-xs hd-muted">Prix de revient {{ money( line.landed_unit_cost ) }}</div></td>
                                <td class="num">{{ number( line.remaining ) }}</td>
                                <td class="num"><input type="number" min="0" :max="line.remaining" class="hd-input sm text-right" v-model.number="line.quantity" aria-label="Quantité reçue" /></td>
                                <td><input class="hd-input sm" v-model="line.lot_number" placeholder="LOT…" aria-label="Numéro de lot" /></td>
                                <td><input type="date" class="hd-input sm" v-model="line.expiration_date" aria-label="Date de péremption" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <template #footer>
                    <button type="button" class="hd-btn" @click="receptionOpen = false">Annuler</button>
                    <button type="button" class="hd-btn primary" :disabled="busy" @click="receive"><i class="las la-check"></i> Valider la réception</button>
                </template>
            </hd-modal>
        </template>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdBadge from './components/HdBadge.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdModal from './components/HdModal.vue';
import { api, url, money, number, date, openPdf, todayIso, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-purchase-details',
    components: { HdPageHeader, HdSpinner, HdBadge, HdStatTile, HdModal },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const id = this.props.id;
        return {
            purchase: null as any,
            busy: false,
            receptionOpen: false,
            reception: { reception_date: todayIso(), supplier_delivery_reference: '', notes: '', items: [] as any[] },
            links: { list: url( '/dashboard/achats' ), edit: url( `/dashboard/achats/${id}/modifier` ) },
        };
    },
    mounted() {
        this.load();
    },
    methods: {
        money, number, date, openPdf,
        async load() {
            try {
                this.purchase = await api( 'get', url( `/api/hdental/purchases/${this.props.id}` ) );
            } catch ( error ) {
                notifyError( error );
            }
        },
        openReception() {
            this.reception = {
                reception_date: todayIso(),
                supplier_delivery_reference: '',
                notes: '',
                items: this.purchase.items.filter( item => item.quantity_remaining > 0 ).map( item => ({
                    purchase_order_item_id: item.id,
                    name: item.name,
                    remaining: item.quantity_remaining,
                    quantity: item.quantity_remaining,
                    landed_unit_cost: item.landed_unit_cost,
                    lot_number: '',
                    expiration_date: '',
                }) ),
            };
            this.receptionOpen = true;
        },
        async receive() {
            const over = this.reception.items.find( line => Number( line.quantity ) > line.remaining );
            if ( over ) {
                notifyError( { message: `Quantité reçue trop élevée pour « ${over.name} ».` } );
                return;
            }
            if ( ! this.reception.items.some( line => Number( line.quantity ) > 0 ) ) {
                notifyError( { message: 'Saisissez au moins une quantité reçue.' } );
                return;
            }
            this.busy = true;
            try {
                const result = await api( 'post', url( `/api/hdental/purchases/${this.purchase.id}/receive` ), this.reception );
                notifySuccess( result.message );
                this.receptionOpen = false;
                this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.busy = false;
            }
        },
        async act( action: string, title: string, message: string ) {
            if ( ! await confirmAction( title, message ) ) {
                return;
            }
            try {
                const result = await api( 'post', url( `/api/hdental/purchases/${this.purchase.id}/${action}` ) );
                notifySuccess( result.message );
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
