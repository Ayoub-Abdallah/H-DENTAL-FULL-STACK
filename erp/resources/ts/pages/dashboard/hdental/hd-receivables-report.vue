<template>
    <div>
        <hd-page-header title="Créances clients" subtitle="Montants restant dus par client, avec l'ancienneté des retards." :breadcrumb="[ { label: 'Rapports', url: links.reports }, { label: 'Créances clients' } ]">
            <template #actions>
                <div class="relative"><i class="las la-search absolute left-3.5 top-1/2 -translate-y-1/2 text-lg hd-muted"></i><input v-model="search" @input="debounced" class="hd-input sm !pl-10 !py-2.5 w-64" placeholder="Client ou facture…" aria-label="Rechercher" /></div>
                <button type="button" class="hd-btn" @click="print"><i class="las la-print"></i> Imprimer</button>
            </template>
        </hd-page-header>
        <div v-if="! data" class="py-24"><hd-spinner :size="34"></hd-spinner></div>
        <template v-else>
            <div class="hd-stat-grid mb-5">
                <hd-stat-tile label="Total des créances" :value="money( data.summary.total_due )" :hint="data.summary.documents + ' document(s)'" icon="la-hand-holding-usd" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="Dont en retard" :value="money( data.summary.overdue )" icon="la-exclamation-triangle" tone="red"></hd-stat-tile>
                <hd-stat-tile label="Clients débiteurs" :value="data.summary.customers" icon="la-user-friends" tone="indigo"></hd-stat-tile>
                <hd-stat-tile label="Retard > 90 jours" :value="money( data.summary.buckets.d90plus )" icon="la-hourglass-end" tone="orange"></hd-stat-tile>
            </div>
            <div class="hd-card p-6 mb-5">
                <h2 class="hd-card-title mb-4">Ancienneté des créances</h2>
                <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
                    <div v-for="bucket of buckets" :key="bucket.key" class="rounded-2xl border border-[#e6ecfa] p-4">
                        <div class="text-xs hd-muted font-semibold uppercase tracking-wide">{{ bucket.label }}</div>
                        <div class="text-lg font-bold mt-1" :class="bucket.css">{{ money( data.summary.buckets[ bucket.key ] ) }}</div>
                        <div class="hd-progress mt-2"><span :class="bucket.bar" :style="{ width: share( bucket.key ) + '%' }"></span></div>
                    </div>
                </div>
            </div>
            <div class="hd-card overflow-hidden">
                <table class="hd-table">
                    <thead><tr><th>Client</th><th class="num">Documents</th><th class="num">Facturé</th><th class="num">Réglé</th><th class="num">Reste dû</th><th class="num">En retard</th><th>Plus ancienne échéance</th></tr></thead>
                    <tbody>
                        <tr v-for="row of data.customers" :key="row.customer_id" class="clickable" @click="go( '/dashboard/clients/' + row.customer_id )">
                            <td><div class="font-semibold">{{ row.customer }}</div><div class="text-xs hd-muted">{{ row.phone || '' }}</div></td>
                            <td class="num">{{ row.documents }}</td>
                            <td class="num">{{ money( row.total ) }}</td>
                            <td class="num">{{ money( row.paid ) }}</td>
                            <td class="num font-bold">{{ money( row.due ) }}</td>
                            <td class="num" :class="row.overdue > 0 ? 'text-[#dc2626] font-semibold' : 'hd-muted'">{{ money( row.overdue ) }}</td>
                            <td><span>{{ date( row.oldest_due_date ) }}</span> <span v-if="row.max_late_days > 0" class="hd-badge red ml-1">{{ row.max_late_days }} j de retard</span></td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="data.customers.length === 0" class="hd-empty"><i class="las la-smile"></i>Aucune créance en cours.</div>
            </div>
        </template>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdStatTile from './components/HdStatTile.vue';
import { api, url, money, date, debounce, notifyError } from './shared';

export default {
    name: 'hd-receivables-report',
    components: { HdPageHeader, HdSpinner, HdStatTile },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            data: null as any,
            search: '',
            links: { reports: url( '/dashboard/rapports' ) },
            buckets: [
                { key: 'current', label: 'Non échu', css: 'text-[#0e9f6e]', bar: 'ok' },
                { key: 'd30', label: '1 – 30 jours', css: 'hd-navy', bar: 'ok' },
                { key: 'd60', label: '31 – 60 jours', css: 'text-[#f0600a]', bar: 'low' },
                { key: 'd90', label: '61 – 90 jours', css: 'text-[#f0600a]', bar: 'low' },
                { key: 'd90plus', label: '+ 90 jours', css: 'text-[#dc2626]', bar: 'critical' },
            ],
        };
    },
    created() {
        this.debounced = debounce( () => this.load(), 300 );
    },
    mounted() {
        this.load();
    },
    methods: {
        money, date,
        debounced() {},
        go( path: string ) {
            window.location.href = url( path );
        },
        print() {
            window.print();
        },
        share( key: string ) {
            const total = this.data.summary.total_due || 0;
            return total > 0 ? Math.max( 2, Math.round( this.data.summary.buckets[ key ] / total * 100 ) ) : 0;
        },
        async load() {
            try {
                this.data = await api( 'get', url( `/api/hdental/reports/receivables?search=${encodeURIComponent( this.search )}` ) );
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
