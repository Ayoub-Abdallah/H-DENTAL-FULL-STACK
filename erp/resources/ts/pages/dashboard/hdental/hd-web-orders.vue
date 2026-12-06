<template>
    <div>
        <hd-page-header title="Commandes web" subtitle="Commandes passées sur la boutique en ligne, par l'assistant du site et sur WhatsApp.">
            <template #badge>
                <span v-if="shop.enabled" class="hd-badge green"><span class="hd-dot bg-current !w-1.5 !h-1.5"></span> Boutique connectée</span>
                <span v-else class="hd-badge gray">Boutique non connectée</span>
            </template>
            <template #actions>
                <span v-if="shop.last_sync_at" class="text-[12.5px] hd-muted hidden md:inline">Synchronisé {{ relativeTime( shop.last_sync_at ) }}</span>
                <a v-if="props.canConfigure" :href="url( '/dashboard/boutique/connexion' )" class="hd-btn"><i class="las la-plug"></i> Connexion</a>
                <button v-if="props.canManage" type="button" class="hd-btn primary" :disabled="syncing || ! shop.configured" @click="sync"><i class="las la-sync" :class="{ 'animate-spin': syncing }"></i> Synchroniser</button>
            </template>
        </hd-page-header>

        <div v-if="shop.last_error" class="rounded-xl border border-[#fde2c4] bg-[#fff8f0] px-4 py-3 text-[13.5px] text-[#9a4a00] mb-5 flex items-start gap-3">
            <i class="las la-exclamation-triangle text-[18px] mt-0.5"></i>
            <div class="min-w-0"><b>Dernière synchronisation en échec.</b> {{ shop.last_error }}</div>
        </div>

        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="À traiter" :value="String( counts.pending || 0 )" hint="Commandes en attente de confirmation" icon="la-inbox" :tone="counts.pending ? 'orange' : 'gray'"></hd-stat-tile>
            <hd-stat-tile label="Confirmées / en préparation" :value="String( ( counts.confirmed || 0 ) + ( counts.processing || 0 ) )" hint="À préparer et expédier" icon="la-box" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Expédiées" :value="String( counts.shipped || 0 )" hint="En cours de livraison" icon="la-shipping-fast" tone="sky"></hd-stat-tile>
            <hd-stat-tile label="Livrées" :value="String( counts.delivered || 0 )" hint="Commandes terminées" icon="la-check-circle" tone="green"></hd-stat-tile>
        </div>

        <hd-data-list
            ref="list"
            endpoint="/api/hdental/web-orders"
            :columns="columns"
            :tabs="tabs"
            :query="{ source }"
            :per-page="20"
            clickable
            :row-class="row => row.is_new ? 'font-semibold bg-[#fbfcff]' : ''"
            search-placeholder="N° de commande, client, téléphone, wilaya…"
            empty-text="Aucune commande web pour le moment."
            empty-icon="la-shopping-bag"
            @row-click="openOrder"
            @loaded="onLoaded">
            <template #filters>
                <hd-select v-model="source" :options="sourceOptions" size="sm" :block="false" min-width="170px" icon="la-filter" aria-label="Origine"></hd-select>
            </template>
            <template #cell-number="{ row }">
                <div class="hd-cell-main flex items-center gap-2"><span v-if="row.is_new" class="hd-dot bg-[#0f5ffd]" title="Nouvelle"></span>{{ row.number }}</div>
                <div class="hd-cell-sub">{{ date( row.placed_at, true ) }}</div>
            </template>
            <template #cell-source="{ row }">
                <span class="hd-badge sm" :class="sourceOf( row.source ).color"><i :class="sourceOf( row.source ).icon"></i>{{ sourceOf( row.source ).label }}</span>
            </template>
            <template #cell-customer_name="{ row }">
                <div class="hd-cell-main truncate max-w-[220px]">{{ row.customer_name }}</div>
                <div class="hd-cell-sub">{{ row.phone || row.email || '—' }}</div>
            </template>
            <template #cell-wilaya="{ row }">{{ row.wilaya || '—' }}</template>
            <template #cell-items_count="{ row }"><span class="hd-num">{{ number( row.items_count, 2 ) }}</span></template>
            <template #cell-total="{ row }"><span class="font-semibold">{{ money( row.total ) }}</span></template>
            <template #cell-status="{ row }">
                <div class="flex items-center gap-1.5">
                    <hd-badge type="webOrder" :value="row.status"></hd-badge>
                    <i v-if="row.order_id" class="las la-file-invoice text-[#0e9f6e] text-[17px]" title="Facturée"></i>
                    <i v-if="row.has_push_error" class="las la-exclamation-circle text-[#e0590a] text-[17px]" title="Statut pas encore transmis à la boutique"></i>
                </div>
            </template>
            <template #cell-open><i class="las la-angle-right text-[18px] hd-muted"></i></template>
        </hd-data-list>

        <hd-drawer v-model="drawerOpen" size="lg" @close="order = null">
            <template #title>
                <div v-if="order" class="flex items-center gap-3 flex-wrap">
                    <h3 class="text-[19px] font-bold hd-navy">Commande {{ order.number }}</h3>
                    <hd-badge type="webOrder" :value="order.status"></hd-badge>
                </div>
                <p v-if="order" class="text-[13px] hd-muted mt-1">{{ date( order.placed_at, true ) }} · {{ sourceOf( order.source ).label }}</p>
                <div v-else class="hd-skeleton h-6 w-48"></div>
            </template>
            <div v-if="! order" class="flex justify-center py-16"><hd-spinner :size="30"></hd-spinner></div>
            <div v-else class="flex flex-col gap-5">
                <div v-if="order.push_error" class="rounded-xl border border-[#fde2c4] bg-[#fff8f0] px-4 py-3 text-[13px] text-[#9a4a00]">
                    <b>Statut pas encore transmis à la boutique</b> : nouvel essai automatique à la prochaine synchronisation.
                </div>

                <!-- Workflow -->
                <div class="hd-panel">
                    <div class="flex items-center gap-1 overflow-x-auto hd-scroll pb-1">
                        <template v-for="( step, index ) of workflow" :key="step.value">
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="h-7 w-7 rounded-full flex items-center justify-center text-[13px]" :class="stepClass( step.value )"><i class="las" :class="stepDone( step.value ) ? 'la-check' : step.icon"></i></span>
                                <span class="text-[12.5px] font-semibold" :class="order.status === step.value ? 'hd-navy' : 'hd-muted'">{{ step.label }}</span>
                            </div>
                            <span v-if="index < workflow.length - 1" class="h-px w-6 bg-[#dfe6f5] shrink-0"></span>
                        </template>
                    </div>
                    <div v-if="props.canManage && order.status !== 'cancelled' && order.status !== 'delivered'" class="flex flex-wrap gap-2 mt-4">
                        <button v-if="nextStep" type="button" class="hd-btn primary sm" :disabled="saving" @click="changeStatus( nextStep.value )"><i class="las" :class="nextStep.icon"></i> {{ nextStep.action }}</button>
                        <button v-if="! order.invoice && props.canInvoice" type="button" class="hd-btn sm" :disabled="saving" @click="openInvoice"><i class="las la-file-invoice"></i> Facturer</button>
                        <button type="button" class="hd-btn sm ghost danger" :disabled="saving" @click="cancelOrder"><i class="las la-ban"></i> Annuler la commande</button>
                    </div>
                    <div v-if="props.canConfigure && ! order.invoice" class="mt-3">
                        <button type="button" class="hd-btn xs ghost danger" :disabled="saving" @click="deleteOrder"><i class="las la-trash"></i> Supprimer la commande (test, doublon…)</button>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="hd-panel">
                        <div class="text-[12px] hd-muted mb-1">Client</div>
                        <div class="font-semibold hd-navy">{{ order.customer_name }}</div>
                        <div v-if="order.company" class="text-[12.5px] hd-muted">{{ order.company }}</div>
                        <div class="flex flex-wrap gap-2 mt-2.5">
                            <a v-if="order.phone" :href="'tel:' + order.phone" class="hd-btn xs"><i class="las la-phone"></i> {{ order.phone }}</a>
                            <a v-if="order.phone" :href="whatsAppLink( order.phone )" target="_blank" rel="noopener" class="hd-btn xs"><i class="lab la-whatsapp text-[#1faa59]"></i> WhatsApp</a>
                            <a v-if="order.email" :href="'mailto:' + order.email" class="hd-btn xs"><i class="las la-envelope"></i> E-mail</a>
                        </div>
                        <a v-if="order.customer_id" :href="url( '/dashboard/clients/' + order.customer_id )" class="hd-link text-[12.5px] mt-2 inline-block">Voir la fiche client</a>
                    </div>
                    <div class="hd-panel">
                        <div class="text-[12px] hd-muted mb-1">Livraison</div>
                        <div class="font-semibold hd-navy">{{ [ order.commune, order.wilaya ].filter( Boolean ).join( ', ' ) || '—' }}</div>
                        <div v-if="order.address" class="text-[13px] mt-0.5">{{ order.address }}</div>
                        <div class="text-[12.5px] hd-muted mt-2">Paiement : {{ paymentLabel( order.payment_method ) }}</div>
                    </div>
                </div>

                <div v-if="order.notes" class="hd-panel text-[13.5px]"><div class="text-[12px] hd-muted mb-1">Note du client</div>{{ order.notes }}</div>

                <div class="hd-card !shadow-none border !border-[#e6ecfa] overflow-hidden">
                    <div class="hd-table-wrap">
                        <table class="hd-table compact">
                            <thead><tr><th>Article</th><th class="num">Qté</th><th class="num">P.U.</th><th class="num">Total</th></tr></thead>
                            <tbody>
                                <tr v-for="( item, index ) of order.items" :key="index">
                                    <td>
                                        <div class="hd-cell-main">{{ item.name }}</div>
                                        <div class="hd-cell-sub flex flex-wrap items-center gap-x-2">
                                            <span>Réf. {{ item.sku || '—' }}</span>
                                            <span v-if="! item.product_id" class="text-[#dc2626] font-semibold"><i class="las la-unlink"></i> Non associé au POS</span>
                                            <span v-else-if="! item.enough_stock" class="text-[#e0590a] font-semibold"><i class="las la-exclamation-triangle"></i> Stock POS : {{ number( item.stock, 2 ) }}</span>
                                            <span v-else class="text-[#0e9f6e]"><i class="las la-check"></i> Stock POS : {{ number( item.stock, 2 ) }}</span>
                                        </div>
                                    </td>
                                    <td class="num">{{ number( item.quantity, 2 ) }}</td>
                                    <td class="num">{{ money( item.unit_price ) }}</td>
                                    <td class="num font-semibold">{{ money( item.line_total ) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-5 py-3 border-t border-[#eef2fb] bg-[#fafbff]">
                        <div class="max-w-[320px] ml-auto">
                            <div class="hd-kv"><span>Sous-total</span><span>{{ money( order.subtotal ) }}</span></div>
                            <div class="hd-kv"><span>Livraison</span><span>{{ order.shipping_fee > 0 ? money( order.shipping_fee ) : 'À confirmer' }}</span></div>
                            <div class="hd-kv !text-[15px]"><span class="!text-[#0a0e45] font-semibold">Total</span><span class="!text-[17px]">{{ money( order.total ) }}</span></div>
                        </div>
                    </div>
                </div>
                <p v-if="unlinkedCount && props.canConfigure" class="text-[13px] hd-muted -mt-2">
                    {{ unlinkedCount }} article(s) à associer avant facturation : <a :href="url( '/dashboard/boutique/produits' )" class="hd-link">Catalogue en ligne › Correspondances</a>.
                </p>

                <div v-if="order.invoice" class="hd-panel flex items-center gap-3">
                    <span class="hd-stat-icon hd-tone-green !w-10 !h-10"><i class="las la-file-invoice"></i></span>
                    <div class="min-w-0 flex-auto">
                        <div class="text-[12px] hd-muted">Facture</div>
                        <a :href="order.invoice.url" class="font-semibold hd-navy hover:text-[#0f5ffd]">{{ order.invoice.code }}</a>
                        <div class="text-[12px] hd-muted">{{ money( order.invoice.total ) }} · {{ order.invoice.payment_status === 'paid' ? 'Payée' : 'Non soldée' }}</div>
                    </div>
                    <a :href="order.invoice.url" class="hd-btn sm">Ouvrir</a>
                </div>

                <div v-if="order.conversation_id" class="hd-panel flex items-center gap-3">
                    <span class="hd-stat-icon hd-tone-purple !w-10 !h-10"><i class="las la-comments"></i></span>
                    <div class="min-w-0 flex-auto">
                        <div class="text-[13.5px] font-semibold hd-navy">Commande préparée par l'assistant</div>
                        <div class="text-[12px] hd-muted">Prix et frais de livraison à confirmer avec le client.</div>
                    </div>
                    <a :href="url( '/dashboard/assistant?conversation=' + order.conversation_id )" class="hd-btn sm">Conversation</a>
                </div>

                <div v-if="order.events.length">
                    <h4 class="text-[13px] font-bold uppercase tracking-wider hd-muted mb-2">Historique</h4>
                    <div class="flex flex-col">
                        <div v-for="( event, index ) of [ ...order.events ].reverse()" :key="index" class="flex gap-3 py-2 border-b border-[#eef2fb] last:border-0">
                            <span class="hd-dot mt-1.5" :style="{ background: dotColor( event.status ) }"></span>
                            <div class="min-w-0 text-[13px]">
                                <b>{{ statusLabel( event.status ) }}</b>
                                <span class="hd-muted"> · {{ date( event.createdAt, true ) }}<template v-if="event.by === 'pos'"> · depuis le POS</template></span>
                                <div v-if="event.note" class="hd-muted">{{ event.note }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </hd-drawer>

        <hd-modal v-model="invoiceOpen" title="Facturer la commande" :subtitle="order ? order.number + ' · ' + money( order.total ) : ''" icon="la-file-invoice" size="sm">
            <div class="flex flex-col gap-4">
                <p class="text-[13.5px]">La facture sort les articles du stock du POS et rattache la commande au client (retrouvé par téléphone ou e-mail, sinon créé).</p>
                <hd-switch v-model="invoiceForm.paid" label="Déjà payée" help="Enregistre le paiement complet sur la facture."></hd-switch>
                <div v-if="invoiceForm.paid">
                    <label class="hd-label">Mode de paiement</label>
                    <hd-select v-model="invoiceForm.payment_identifier" :options="paymentOptions"></hd-select>
                </div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn ghost" @click="invoiceOpen = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="saving" @click="createInvoice"><i class="las la-check"></i> Créer la facture</button>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdDataList from './components/HdDataList.vue';
import HdBadge from './components/HdBadge.vue';
import HdDrawer from './components/HdDrawer.vue';
import HdModal from './components/HdModal.vue';
import HdSelect from './components/HdSelect.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdSwitch from './components/HdSwitch.vue';
import { api, url, money, number, date, relativeTime, notifyError, notifySuccess, promptAction, confirmAction, webOrderStatuses, webOrderSources } from './shared';

const workflow = [
    { value: 'pending', label: 'Reçue', icon: 'la-inbox', action: '' },
    { value: 'confirmed', label: 'Confirmée', icon: 'la-phone', action: 'Confirmer' },
    { value: 'processing', label: 'Préparation', icon: 'la-box', action: 'Passer en préparation' },
    { value: 'shipped', label: 'Expédiée', icon: 'la-shipping-fast', action: 'Marquer expédiée' },
    { value: 'delivered', label: 'Livrée', icon: 'la-check-circle', action: 'Marquer livrée' },
];

export default {
    name: 'hd-web-orders',
    components: { HdPageHeader, HdStatTile, HdDataList, HdBadge, HdDrawer, HdModal, HdSelect, HdSpinner, HdSwitch },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            source: '',
            counts: {} as Record<string, number>,
            shop: { enabled: false, configured: false, last_sync_at: null, last_error: null } as any,
            drawerOpen: false,
            order: null as any,
            saving: false,
            syncing: false,
            invoiceOpen: false,
            invoiceForm: { paid: false, payment_identifier: 'cash-payment' },
            workflow,
            refreshTimer: 0 as any,
        };
    },
    computed: {
        columns() {
            return [
                { key: 'number', label: 'Commande' },
                { key: 'source', label: 'Origine' },
                { key: 'customer_name', label: 'Client' },
                { key: 'wilaya', label: 'Wilaya' },
                { key: 'items_count', label: 'Articles', align: 'right' },
                { key: 'total', label: 'Total', align: 'right' },
                { key: 'status', label: 'Statut' },
                { key: 'open', label: '', width: '36px' },
            ];
        },
        tabs() {
            const count = ( key: string ) => this.counts[ key ] ?? 0;
            return [
                { value: '', label: 'Toutes' },
                { value: 'pending', label: 'À traiter', count: count( 'pending' ) },
                { value: 'confirmed', label: 'Confirmées' },
                { value: 'processing', label: 'En préparation' },
                { value: 'shipped', label: 'Expédiées' },
                { value: 'delivered', label: 'Livrées' },
                { value: 'cancelled', label: 'Annulées' },
            ];
        },
        sourceOptions() {
            return [ { value: '', label: 'Toutes origines' }, ...Object.entries( webOrderSources ).map( ( [ value, item ] ) => ({ value, label: item.label }) ) ];
        },
        paymentOptions() {
            return [
                { value: 'cash-payment', label: 'Espèces (paiement à la livraison)', icon: 'la-money-bill' },
                { value: 'bank-payment', label: 'Virement / CCP', icon: 'la-university' },
            ];
        },
        nextStep() {
            if ( ! this.order ) {
                return null;
            }
            const index = workflow.findIndex( step => step.value === this.order.status );
            return index >= 0 && index < workflow.length - 1 ? workflow[ index + 1 ] : null;
        },
        unlinkedCount() {
            return this.order ? this.order.items.filter( item => ! item.product_id ).length : 0;
        },
    },
    mounted() {
        if ( this.props.openId ) {
            this.openOrder( { id: this.props.openId } );
        }
        this.refreshTimer = setInterval( () => {
            if ( ! document.hidden && ! this.drawerOpen ) {
                ( this.$refs.list as any )?.load();
            }
        }, 60000 );
    },
    unmounted() {
        clearInterval( this.refreshTimer );
    },
    methods: {
        url, money, number, date, relativeTime,
        sourceOf( source: string ) {
            return webOrderSources[ source ] || { label: source, color: 'gray', icon: 'las la-question' };
        },
        statusLabel( value: string ) {
            return webOrderStatuses[ value ]?.label || value;
        },
        dotColor( value: string ) {
            return { pending: '#e0590a', confirmed: '#0f5ffd', processing: '#3b5bfd', shipped: '#0891b2', delivered: '#0e9f6e', cancelled: '#dc2626' }[ value ] || '#94a3b8';
        },
        paymentLabel( method: string | null ) {
            return { cod: 'À la livraison', cash_on_delivery: 'À la livraison', bank_transfer: 'Virement / CCP', ccp: 'CCP' }[ method || '' ] || method || 'À la livraison';
        },
        whatsAppLink( phone: string ) {
            let digits = String( phone ).replace( /\D/g, '' );
            if ( digits.startsWith( '0' ) ) {
                digits = '213' + digits.substring( 1 );
            }
            return `https://wa.me/${digits}`;
        },
        stepDone( value: string ) {
            const current = workflow.findIndex( step => step.value === this.order.status );
            const index = workflow.findIndex( step => step.value === value );
            return this.order.status !== 'cancelled' && index < current;
        },
        stepClass( value: string ) {
            if ( this.order.status === value ) {
                return 'bg-[#0f5ffd] text-white';
            }
            return this.stepDone( value ) ? 'bg-[#e7f8f0] text-[#0e9f6e]' : 'bg-[#eef2fb] text-[#94a3b8]';
        },
        onLoaded( response: any ) {
            this.counts = response.counts || {};
            this.shop = response.shop || this.shop;
        },
        async openOrder( row: any ) {
            this.drawerOpen = true;
            this.order = null;
            try {
                this.order = await api( 'get', url( `/api/hdental/web-orders/${row.id}` ) );
            } catch ( error ) {
                notifyError( error );
                this.drawerOpen = false;
            }
        },
        async refreshOrder() {
            if ( this.order ) {
                this.order = await api( 'get', url( `/api/hdental/web-orders/${this.order.id}` ) );
            }
            ( this.$refs.list as any )?.load();
        },
        async changeStatus( status: string, note: string | null = null ) {
            this.saving = true;
            try {
                const result = await api( 'post', url( `/api/hdental/web-orders/${this.order.id}/status` ), { status, note } );
                notifySuccess( result.message );
                await this.refreshOrder();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async cancelOrder() {
            const reason = await promptAction( `Annuler la commande ${this.order.number}`, 'Le client est prévenu par e-mail si la boutique l\'a configuré.', { label: 'Motif', placeholder: 'Ex. client injoignable, rupture…', required: true, requiredMessage: 'Indiquez le motif.' }, { confirmLabel: 'Annuler la commande', tone: 'danger' } );
            if ( reason !== null ) {
                await this.changeStatus( 'cancelled', reason );
            }
        },
        async deleteOrder() {
            if ( ! await confirmAction( `Supprimer la commande ${this.order.number}`, 'La commande est supprimée du POS et de la boutique en ligne ; son stock est remis en ligne. À réserver aux commandes de test ou aux doublons : une vraie commande se gère avec « Annuler ».', { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            this.saving = true;
            try {
                const result = await api( 'delete', url( `/api/hdental/web-orders/${this.order.id}` ) );
                notifySuccess( result.message );
                this.drawerOpen = false;
                this.order = null;
                ( this.$refs.list as any )?.reload();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        openInvoice() {
            this.invoiceForm = { paid: false, payment_identifier: this.order.payment_method === 'bank_transfer' ? 'bank-payment' : 'cash-payment' };
            this.invoiceOpen = true;
        },
        async createInvoice() {
            this.saving = true;
            try {
                const result = await api( 'post', url( `/api/hdental/web-orders/${this.order.id}/invoice` ), this.invoiceForm );
                notifySuccess( result.message );
                this.invoiceOpen = false;
                await this.refreshOrder();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async sync() {
            this.syncing = true;
            try {
                const result = await api( 'post', url( '/api/hdental/webshop/sync' ) );
                notifySuccess( result.message );
                ( this.$refs.list as any )?.load();
            } catch ( error ) {
                notifyError( error );
                ( this.$refs.list as any )?.load();
            } finally {
                this.syncing = false;
            }
        },
    },
};
</script>
