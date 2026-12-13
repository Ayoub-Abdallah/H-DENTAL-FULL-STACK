<template>
    <div>
        <hd-page-header title="Fournisseurs" subtitle="Fiches fournisseurs, historique des achats et montants enregistrés.">
            <template #actions>
                <a :href="url( '/dashboard/achats' )" class="hd-btn"><i class="las la-shopping-cart"></i> Commandes</a>
                <a :href="url( '/dashboard/parametres/import?type=providers' )" class="hd-btn"><i class="las la-file-excel"></i> Importer (Excel)</a>
                <button type="button" class="hd-btn primary" @click="edit( null )"><i class="las la-plus"></i> Nouveau fournisseur</button>
            </template>
        </hd-page-header>

        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Fournisseurs" :value="number( summary.count )" hint="Fiches enregistrées" icon="la-truck" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Achats enregistrés" :value="money( summary.total )" hint="Commandes hors annulées" icon="la-file-invoice-dollar" tone="indigo"></hd-stat-tile>
            <hd-stat-tile label="Commandes en cours" :value="number( summary.pending )" hint="Commandées ou partiellement reçues" icon="la-shipping-fast" :tone="summary.pending > 0 ? 'orange' : 'gray'" :href="url( '/dashboard/achats' )"></hd-stat-tile>
        </div>

        <hd-data-list
            ref="list"
            endpoint="/api/hdental/providers"
            :columns="columns"
            :row-url="row => url( '/dashboard/fournisseurs/' + row.id )"
            search-placeholder="Nom, téléphone, e-mail…"
            empty-text="Aucun fournisseur."
            empty-icon="la-truck"
            @loaded="onLoaded">
            <template #cell-name="{ row }">
                <div class="flex items-center gap-3 min-w-[200px]">
                    <span class="hd-stat-icon hd-tone-indigo !w-10 !h-10 !text-[13px] font-bold">{{ initials( row.name ) }}</span>
                    <div class="min-w-0">
                        <div class="hd-cell-main">{{ row.name }}</div>
                        <div class="hd-cell-sub truncate max-w-[260px]">{{ row.address || '—' }}</div>
                    </div>
                </div>
            </template>
            <template #cell-contact="{ row }">
                <div class="text-[13.5px]">{{ row.phone || '—' }}</div>
                <div class="hd-cell-sub">{{ row.email || '' }}</div>
            </template>
            <template #cell-orders_count="{ row }"><span class="hd-badge gray">{{ row.orders_count }}</span></template>
            <template #cell-total="{ row }">
                <div class="font-semibold">{{ money( row.total ) }}</div>
                <div class="hd-cell-sub">{{ row.last_order ? 'Dernière : ' + date( row.last_order ) : 'Aucune commande' }}</div>
            </template>
            <template #cell-pending="{ row }"><span v-if="row.pending" class="hd-badge orange">{{ row.pending }} en cours</span><span v-else class="hd-muted">—</span></template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <a :href="url( '/dashboard/fournisseurs/' + row.id )" class="hd-btn sm">Fiche</a>
                    <hd-action-menu :items="[
                        { label: 'Modifier', icon: 'la-pen', action: () => edit( row ) },
                        { label: 'Nouvelle commande', icon: 'la-cart-plus', href: url( '/dashboard/achats/nouvelle?provider_id=' + row.id ) },
                        { divider: true },
                        { label: 'Supprimer', icon: 'la-trash-alt', tone: 'danger', action: () => remove( row ) },
                    ]"></hd-action-menu>
                </div>
            </template>
        </hd-data-list>

        <hd-provider-form v-model="open" :provider="current" @saved="( $refs.list as any )?.load()"></hd-provider-form>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdDataList from './components/HdDataList.vue';
import HdActionMenu from './components/HdActionMenu.vue';
import HdProviderForm from './components/HdProviderForm.vue';
import { api, url, money, number, date, initials, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-providers',
    components: { HdPageHeader, HdStatTile, HdDataList, HdActionMenu, HdProviderForm },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            summary: { count: 0, total: 0, pending: 0 },
            open: false,
            current: null as any,
            columns: [
                { key: 'name', label: 'Fournisseur' },
                { key: 'contact', label: 'Contact' },
                { key: 'orders_count', label: 'Commandes', align: 'center' },
                { key: 'total', label: 'Montant des achats', align: 'right' },
                { key: 'pending', label: 'En cours' },
                { key: 'actions', label: '', align: 'right' },
            ],
        };
    },
    mounted() {
        if ( this.props.create ) {
            this.edit( null );
            window.history.replaceState( {}, '', url( '/dashboard/fournisseurs' ) );
        }
    },
    methods: {
        url, money, number, date, initials,
        onLoaded( response ) {
            if ( response.summary ) {
                this.summary = response.summary;
            }
        },
        edit( row ) {
            this.current = row ? { id: row.id } : null;
            this.open = true;
        },
        async remove( row ) {
            if ( ! await confirmAction( 'Supprimer le fournisseur', `Supprimer « ${row.name} » ? Impossible s'il a déjà un historique d'achats.`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'delete', url( `/api/hdental/providers/${row.id}` ) );
                notifySuccess( result.message );
                ( this.$refs.list as any )?.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
