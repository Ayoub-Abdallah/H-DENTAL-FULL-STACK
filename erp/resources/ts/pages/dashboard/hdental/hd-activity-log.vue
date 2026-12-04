<template>
    <div>
        <hd-page-header title="Historique des opérations" subtitle="Toutes les actions enregistrées : ventes, documents, paiements, stock et connexions." :breadcrumb="[ { label: 'Paramètres', url: links.settings }, { label: 'Historique' } ]"></hd-page-header>
        <hd-data-list endpoint="/api/hdental/activity" :columns="columns" :tabs="modules" tab-param="module" :per-page="25" :query="{ user_id: user, from, to }"
            search-placeholder="Rechercher dans l'historique…" empty-text="Aucune opération enregistrée." empty-icon="la-history" @loaded="r => users = r.users || users">
            <template #filters>
                <hd-select v-model="user" :options="[ { value: '', label: 'Tous les utilisateurs' }, ...users.map( u => ({ value: u.id, label: u.username }) ) ]" size="sm" :block="false" min-width="170px" icon="la-user" aria-label="Utilisateur"></hd-select>
                <input type="date" v-model="from" class="hd-input sm !w-auto" aria-label="Du" />
                <input type="date" v-model="to" class="hd-input sm !w-auto" aria-label="Au" />
            </template>
            <template #cell-created_at="{ row }"><span class="whitespace-nowrap">{{ date( row.created_at, true ) }}</span></template>
            <template #cell-action="{ row }"><span class="hd-badge" :class="actionColor( row.action )"><i class="las" :class="actionIcon( row.action )"></i>{{ actionLabel( row.action ) }}</span></template>
            <template #cell-module="{ row }">{{ moduleLabel( row.module ) }}</template>
            <template #cell-description="{ row }"><span class="text-[13.5px]">{{ row.description }}</span></template>
            <template #cell-user="{ row }"><span class="font-medium">{{ row.user }}</span></template>
        </hd-data-list>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdDataList from './components/HdDataList.vue';
import { url, date } from './shared';

const moduleLabels: Record<string, string> = {
    quotes: 'Devis', 'delivery-notes': 'Bons de livraison', invoices: 'Factures', sales: 'Ventes', purchases: 'Achats',
    products: 'Produits', customers: 'Clients', stock: 'Stock', settings: 'Paramètres', security: 'Sécurité',
};

export default {
    name: 'hd-activity-log',
    components: { HdSelect, HdPageHeader, HdDataList },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            user: '',
            from: '',
            to: '',
            users: [] as any[],
            links: { settings: url( '/dashboard/parametres' ) },
            columns: [
                { key: 'created_at', label: 'Date' },
                { key: 'action', label: 'Action' },
                { key: 'module', label: 'Module' },
                { key: 'description', label: 'Description' },
                { key: 'user', label: 'Utilisateur' },
                { key: 'ip_address', label: 'Adresse IP' },
            ],
            modules: [ { value: '', label: 'Tout' }, ...Object.entries( moduleLabels ).map( ( [ value, label ] ) => ({ value, label }) ) ],
        };
    },
    methods: {
        date,
        moduleLabel( module: string ) {
            return moduleLabels[ module ] || module;
        },
        actionLabel( action: string ) {
            return { created: 'Création', updated: 'Modification', deleted: 'Suppression', status: 'Statut', validated: 'Validation', cancelled: 'Annulation', payment: 'Paiement', received: 'Réception', login: 'Connexion' }[ action ] || action;
        },
        actionColor( action: string ) {
            return { created: 'blue', updated: 'sky', deleted: 'red', status: 'purple', validated: 'green', cancelled: 'orange', payment: 'green', received: 'green', login: 'gray' }[ action ] || 'gray';
        },
        actionIcon( action: string ) {
            return { created: 'la-plus', updated: 'la-pen', deleted: 'la-trash', status: 'la-flag', validated: 'la-check', cancelled: 'la-ban', payment: 'la-money-bill', received: 'la-dolly', login: 'la-sign-in-alt' }[ action ] || 'la-dot-circle';
        },
    },
};
</script>
