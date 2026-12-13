<template>
    <div>
        <hd-page-header title="Clients" subtitle="Dentistes, cabinets, cliniques et laboratoires : chiffre d'affaires et créances.">
            <template #actions>
                <a :href="url( '/dashboard/rapports/creances' )" class="hd-btn"><i class="las la-file-invoice-dollar"></i> Créances</a>
                <a :href="url( '/dashboard/parametres/import?type=customers' )" class="hd-btn"><i class="las la-file-excel"></i> Importer (Excel)</a>
                <button type="button" class="hd-btn primary" @click="edit( null )"><i class="las la-user-plus"></i> Nouveau client</button>
            </template>
        </hd-page-header>

        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Clients" :value="number( summary.count )" hint="Fiches enregistrées" icon="la-users" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Clients avec un solde dû" :value="number( summary.with_debt )" hint="Au moins une vente non soldée" icon="la-user-clock" tone="orange"></hd-stat-tile>
            <hd-stat-tile label="Total des créances" :value="money( summary.due )" hint="Montant restant à encaisser" icon="la-hand-holding-usd" tone="red" :href="url( '/dashboard/rapports/creances' )"></hd-stat-tile>
        </div>

        <hd-data-list
            ref="list"
            endpoint="/api/hdental/customers"
            :columns="columns"
            :tabs="tabs"
            tab-param="filter"
            :query="query"
            :row-url="row => url( '/dashboard/clients/' + row.id )"
            search-placeholder="Nom, téléphone, ville, raison sociale…"
            empty-text="Aucun client ne correspond."
            empty-icon="la-user-friends"
            @loaded="onLoaded">
            <template #filters>
                <hd-select v-model="group" :options="groupOptions" size="sm" placeholder="Tous les types" :block="false" min-width="170px" icon="la-user-tag"></hd-select>
                <hd-select v-model="sort" :options="sortOptions" size="sm" :block="false" min-width="170px" icon="la-sort-amount-down"></hd-select>
            </template>
            <template #cell-name="{ row }">
                <div class="flex items-center gap-3 min-w-[220px]">
                    <span class="h-10 w-10 rounded-full flex items-center justify-center text-[12px] font-bold shrink-0" :class="row.walk_in ? 'bg-[#eef1f8] text-[#56618a]' : 'bg-[#eaf2ff] text-[#0b6bff]'">{{ row.walk_in ? 'CC' : initials( row.name ) }}</span>
                    <div class="min-w-0">
                        <div class="hd-cell-main">{{ row.name }}</div>
                        <div class="hd-cell-sub">{{ row.company || row.group || ( row.walk_in ? 'Client comptoir par défaut' : 'Client' ) }}</div>
                    </div>
                </div>
            </template>
            <template #cell-contact="{ row }">
                <div class="text-[13.5px]">{{ row.phone || '—' }}</div>
                <div class="hd-cell-sub">{{ row.city || row.email || '' }}</div>
            </template>
            <template #cell-group="{ row }"><span v-if="row.group" class="hd-badge sky">{{ row.group }}</span><span v-else class="hd-muted">—</span></template>
            <template #cell-total="{ row }">
                <div class="font-semibold">{{ money( row.total ) }}</div>
                <div class="hd-cell-sub">{{ row.orders_count }} vente{{ row.orders_count > 1 ? 's' : '' }}<template v-if="row.last_purchase"> · {{ relativeTime( row.last_purchase ) }}</template></div>
            </template>
            <template #cell-due="{ row }"><span :class="row.due > 0 ? 'text-[#dc2626] font-semibold' : 'hd-muted'">{{ row.due > 0 ? money( row.due ) : '—' }}</span></template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <a :href="url( '/dashboard/clients/' + row.id )" class="hd-btn sm">Fiche</a>
                    <hd-action-menu :items="actionsFor( row )"></hd-action-menu>
                </div>
            </template>
        </hd-data-list>

        <hd-customer-form v-model="open" :customer-id="editingId" :groups="groups" @saved="( $refs.list as any )?.load()"></hd-customer-form>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdDataList from './components/HdDataList.vue';
import HdSelect from './components/HdSelect.vue';
import HdCustomerForm from './components/HdCustomerForm.vue';
import HdActionMenu from './components/HdActionMenu.vue';
import { api, url, money, number, initials, relativeTime, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-customers',
    components: { HdPageHeader, HdStatTile, HdDataList, HdSelect, HdCustomerForm, HdActionMenu },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            group: null as number | null,
            sort: 'name',
            groups: [] as any[],
            summary: { count: 0, with_debt: 0, due: 0 },
            open: false,
            editingId: null as number | null,
            columns: [
                { key: 'name', label: 'Client' },
                { key: 'contact', label: 'Contact' },
                { key: 'group', label: 'Type' },
                { key: 'total', label: "Chiffre d'affaires", align: 'right' },
                { key: 'due', label: 'Reste dû', align: 'right' },
                { key: 'actions', label: '', align: 'right' },
            ],
            sortOptions: [
                { value: 'name', label: 'Trier : nom' },
                { value: 'total', label: "Trier : chiffre d'affaires" },
                { value: 'due', label: 'Trier : reste dû' },
                { value: 'recent', label: 'Trier : dernier achat' },
            ],
        };
    },
    computed: {
        tabs() {
            return [ { value: '', label: 'Tous' }, { value: 'debt', label: 'Avec solde dû', count: this.summary.with_debt } ];
        },
        query() {
            return { group_id: this.group, sort: this.sort };
        },
        groupOptions() {
            return [ { value: null, label: 'Tous les types' }, ...this.groups.map( g => ({ value: g.id, label: g.name }) ) ];
        },
    },
    mounted() {
        if ( this.props.create ) {
            this.edit( null );
            window.history.replaceState( {}, '', url( '/dashboard/clients' ) );
        }
    },
    methods: {
        url, money, number, initials, relativeTime,
        onLoaded( response ) {
            if ( response.summary ) {
                this.summary = response.summary;
            }
            if ( response.groups ) {
                this.groups = response.groups;
            }
        },
        actionsFor( row ) {
            return [
                { label: 'Modifier la fiche', icon: 'la-pen', action: () => this.edit( row ) },
                { label: 'Nouveau devis', icon: 'la-file-alt', href: url( `/dashboard/devis/nouveau?customer_id=${row.id}` ) },
                { label: 'Nouvelle facture', icon: 'la-file-invoice', href: url( `/dashboard/factures/nouvelle?customer_id=${row.id}` ) },
                { divider: true, hidden: row.walk_in },
                { label: 'Supprimer', icon: 'la-trash-alt', tone: 'danger', hidden: row.walk_in, action: () => this.remove( row ) },
            ];
        },
        edit( row ) {
            this.editingId = row ? row.id : null;
            this.open = true;
        },
        async remove( row ) {
            if ( ! await confirmAction( 'Supprimer le client', `Supprimer « ${row.name} » ? Impossible si le client a déjà des ventes ou des devis.`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'delete', url( `/api/hdental/customers/${row.id}` ) );
                notifySuccess( result.message );
                ( this.$refs.list as any )?.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
