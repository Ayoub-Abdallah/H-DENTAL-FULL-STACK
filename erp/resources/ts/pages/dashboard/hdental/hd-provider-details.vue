<template>
    <div>
        <hd-page-header :title="provider ? provider.name : 'Fournisseur'" subtitle="Historique des commandes et montants enregistrés." :breadcrumb="[ { label: 'Fournisseurs', url: url( '/dashboard/fournisseurs' ) }, { label: 'Fiche' } ]">
            <template #actions>
                <button type="button" class="hd-btn" @click="formOpen = true"><i class="las la-pen"></i> Modifier</button>
                <a :href="url( '/dashboard/achats/nouvelle?provider_id=' + props.id )" class="hd-btn primary"><i class="las la-cart-plus"></i> Nouvelle commande</a>
            </template>
        </hd-page-header>

        <div v-if="! provider" class="hd-card p-6"><div class="hd-skeleton h-6 w-1/3"></div><div class="hd-skeleton h-24 mt-4"></div></div>
        <template v-else>
            <div class="hd-stat-grid mb-5">
                <hd-stat-tile label="Commandes" :value="number( provider.stats.orders )" :hint="'Hors commandes annulées'" icon="la-file-alt" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="Montant des achats" :value="money( provider.stats.total )" hint="Commandes hors annulées (DA)" icon="la-coins" tone="indigo"></hd-stat-tile>
                <hd-stat-tile label="En cours" :value="number( provider.stats.pending )" hint="Commandées ou partiellement reçues" icon="la-shipping-fast" :tone="provider.stats.pending ? 'orange' : 'gray'"></hd-stat-tile>
                <hd-stat-tile label="Dernière commande" :value="provider.last_order ? date( provider.last_order ) : '—'" hint="Date de commande" icon="la-calendar" tone="sky"></hd-stat-tile>
            </div>
            <div class="grid grid-cols-1 xl:grid-cols-[320px_minmax(0,1fr)] gap-5 items-start">
                <div class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-address-card"></i> Coordonnées</h2></div>
                    <div class="hd-card-body !pt-0 flex flex-col gap-3 text-[13.5px]">
                        <div class="flex items-start gap-3"><i class="las la-phone text-[18px] text-[#0b6bff] mt-0.5"></i><span>{{ provider.phone || '—' }}</span></div>
                        <div class="flex items-start gap-3"><i class="las la-envelope text-[18px] text-[#0b6bff] mt-0.5"></i><span class="break-all">{{ provider.email || '—' }}</span></div>
                        <div class="flex items-start gap-3"><i class="las la-map-marker text-[18px] text-[#0b6bff] mt-0.5"></i><span>{{ [ provider.address_1, provider.address_2 ].filter( Boolean ).join( ', ' ) || '—' }}</span></div>
                        <div v-if="provider.description" class="hd-panel !py-3 text-[13px] hd-soft whitespace-pre-line">{{ provider.description }}</div>
                    </div>
                </div>
                <div class="hd-card overflow-hidden">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-history"></i> Historique des commandes</h2></div>
                    <div class="hd-table-wrap">
                        <table class="hd-table">
                            <thead><tr><th>Commande</th><th>Date</th><th>Origine</th><th>Statut</th><th class="num">Montant</th></tr></thead>
                            <tbody>
                                <tr v-for="order of provider.orders" :key="order.id" class="clickable" @click="go( order )">
                                    <td class="hd-cell-main">{{ order.code }}</td>
                                    <td>{{ date( order.order_date ) }}</td>
                                    <td><span class="hd-badge sm" :class="order.origin === 'import' ? 'purple' : 'sky'">{{ order.origin === 'import' ? 'Import' : 'Local' }}</span></td>
                                    <td><hd-badge type="purchase" :value="order.status"></hd-badge></td>
                                    <td class="num font-semibold">{{ money( order.total ) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="provider.orders.length === 0" class="hd-empty"><i class="las la-inbox"></i><span class="hd-empty-title">Aucune commande</span></div>
                </div>
            </div>
        </template>
        <hd-provider-form v-model="formOpen" :provider="{ id: props.id }" @saved="load"></hd-provider-form>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdBadge from './components/HdBadge.vue';
import HdProviderForm from './components/HdProviderForm.vue';
import { api, url, money, number, date, notifyError } from './shared';

export default {
    name: 'hd-provider-details',
    components: { HdPageHeader, HdStatTile, HdBadge, HdProviderForm },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return { provider: null as any, formOpen: false };
    },
    mounted() {
        this.load();
    },
    methods: {
        url, money, number, date,
        async load() {
            try {
                this.provider = await api( 'get', url( `/api/hdental/providers/${this.props.id}` ) );
            } catch ( error ) {
                notifyError( error );
            }
        },
        go( order ) {
            window.location.href = url( `/dashboard/achats/${order.id}` );
        },
    },
};
</script>
