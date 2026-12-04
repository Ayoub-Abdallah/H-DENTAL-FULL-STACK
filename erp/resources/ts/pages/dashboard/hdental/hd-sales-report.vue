<template>
    <div>
        <hd-page-header title="Ventes & marges" :subtitle="'Du ' + date( range.from ) + ' au ' + date( range.to )" :breadcrumb="[ { label: 'Rapports', url: url( '/dashboard/rapports' ) }, { label: 'Ventes & marges' } ]">
            <template #actions>
                <div class="hd-segment">
                    <button v-for="option of periods" :key="option.value" type="button" :class="{ active: period === option.value }" @click="setPeriod( option.value )">{{ option.label }}</button>
                </div>
                <div v-if="period === 'custom'" class="flex items-center gap-2">
                    <input type="date" class="hd-input sm !w-[150px]" v-model="range.from" :max="range.to" aria-label="Du" @change="load" />
                    <span class="hd-muted text-sm">au</span>
                    <input type="date" class="hd-input sm !w-[150px]" v-model="range.to" :min="range.from" aria-label="Au" @change="load" />
                </div>
                <button type="button" class="hd-btn" @click="exportCsv" :disabled="! report"><i class="las la-file-csv"></i> Exporter</button>
            </template>
        </hd-page-header>

        <div v-if="! report" class="hd-stat-grid mb-5"><div v-for="n in 5" :key="n" class="hd-card p-5"><div class="hd-skeleton h-4 w-1/2"></div><div class="hd-skeleton h-7 w-2/3 mt-3"></div></div></div>
        <template v-else>
            <div class="hd-stat-grid mb-5" :class="{ 'opacity-60': loading }">
                <hd-stat-tile label="Chiffre d'affaires" :value="money( report.summary.revenue )" :hint="report.summary.orders + ' vente(s) · ' + report.summary.customers + ' client(s)'" icon="la-chart-line" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="Marge brute" :value="money( report.summary.margin )" :hint="'Taux de marge ' + number( report.summary.margin_rate, 1 ) + ' %'" icon="la-coins" tone="green"></hd-stat-tile>
                <hd-stat-tile label="Encaissé" :value="money( report.summary.collected )" hint="Paiements reçus sur la période" icon="la-wallet" tone="indigo"></hd-stat-tile>
                <hd-stat-tile label="Panier moyen" :value="money( report.summary.average )" :hint="number( report.summary.items, 2 ) + ' articles vendus'" icon="la-shopping-basket" tone="sky"></hd-stat-tile>
                <hd-stat-tile label="Remises & retours" :value="money( report.summary.discounts + report.summary.returns )" :hint="money( report.summary.discounts ) + ' remises · ' + report.summary.returns_count + ' retour(s)'" icon="la-percent" tone="orange"></hd-stat-tile>
            </div>

            <section class="hd-card mb-5">
                <div class="hd-card-head">
                    <h2 class="hd-card-title"><i class="las la-chart-area"></i> Évolution</h2>
                    <div class="flex items-center gap-4 text-[12.5px]">
                        <span class="flex items-center gap-1.5"><span class="hd-dot bg-[#0f5ffd]"></span> Chiffre d'affaires</span>
                        <span class="flex items-center gap-1.5"><span class="hd-dot bg-[#12a150]"></span> Marge</span>
                    </div>
                </div>
                <div class="px-5 pb-5"><div class="relative h-[280px]"><canvas ref="chart" aria-label="Évolution du chiffre d'affaires et de la marge"></canvas></div></div>
            </section>

            <div class="grid grid-cols-1 2xl:grid-cols-[minmax(0,1fr)_380px] gap-5 items-start">
                <section class="hd-card overflow-hidden min-w-0">
                    <div class="hd-card-head">
                        <div class="hd-tabs !border-0 -mb-2">
                            <button v-for="tab of tabs" :key="tab.value" type="button" :class="{ active: activeTab === tab.value }" @click="activeTab = tab.value">{{ tab.label }}</button>
                        </div>
                    </div>
                    <div class="hd-table-wrap">
                        <table v-if="activeTab === 'products'" class="hd-table">
                            <thead><tr><th>#</th><th>Produit</th><th class="num">Qté</th><th class="num">Ventes</th><th class="num">Coût</th><th class="num">Marge</th><th class="num">Taux</th></tr></thead>
                            <tbody>
                                <tr v-for="( row, index ) of report.products" :key="row.name">
                                    <td class="hd-muted">{{ index + 1 }}</td>
                                    <td><div class="hd-cell-main">{{ row.name }}</div><div class="hd-cell-sub">{{ row.orders }} vente(s)</div></td>
                                    <td class="num">{{ number( row.quantity, 2 ) }}</td>
                                    <td class="num font-semibold">{{ money( row.revenue ) }}</td>
                                    <td class="num hd-muted">{{ money( row.cost ) }}</td>
                                    <td class="num" :class="row.margin < 0 ? 'text-[#dc2626]' : 'text-[#0e9f6e]'">{{ money( row.margin ) }}</td>
                                    <td class="num"><span class="hd-badge sm" :class="row.margin_rate >= 30 ? 'green' : ( row.margin_rate >= 15 ? 'orange' : 'red' )">{{ number( row.margin_rate, 1 ) }} %</span></td>
                                </tr>
                            </tbody>
                        </table>
                        <table v-if="activeTab === 'categories'" class="hd-table">
                            <thead><tr><th>Catégorie</th><th class="num">Qté</th><th class="num">Ventes</th><th class="num">Marge</th><th style="width: 30%">Part</th></tr></thead>
                            <tbody>
                                <tr v-for="row of report.categories" :key="row.id">
                                    <td class="hd-cell-main">{{ row.name }}</td>
                                    <td class="num">{{ number( row.quantity, 2 ) }}</td>
                                    <td class="num font-semibold">{{ money( row.revenue ) }}</td>
                                    <td class="num text-[#0e9f6e]">{{ money( row.margin ) }}</td>
                                    <td><div class="flex items-center gap-2"><div class="hd-progress flex-auto"><span class="ok" :style="{ width: share( row.revenue ) + '%' }"></span></div><span class="text-[12px] hd-muted w-10 text-right">{{ share( row.revenue ) }} %</span></div></td>
                                </tr>
                            </tbody>
                        </table>
                        <table v-if="activeTab === 'customers'" class="hd-table">
                            <thead><tr><th>#</th><th>Client</th><th class="num">Ventes</th><th class="num">Chiffre d'affaires</th></tr></thead>
                            <tbody>
                                <tr v-for="( row, index ) of report.customers" :key="row.id" :class="{ clickable: ! row.walk_in }" @click="! row.walk_in && go( '/dashboard/clients/' + row.id )">
                                    <td class="hd-muted">{{ index + 1 }}</td>
                                    <td class="hd-cell-main">{{ row.name }}</td>
                                    <td class="num">{{ row.count }}</td>
                                    <td class="num font-semibold">{{ money( row.revenue ) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="currentRows.length === 0" class="hd-empty"><i class="las la-chart-bar"></i><span class="hd-empty-title">Aucune vente sur la période</span></div>
                </section>

                <div class="flex flex-col gap-5">
                    <section class="hd-card">
                        <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-wallet"></i> Encaissements par mode</h2></div>
                        <div class="hd-card-body !pt-0">
                            <div v-if="report.payments.length === 0" class="text-[13px] hd-muted py-2">Aucun paiement.</div>
                            <div v-for="item of report.payments" :key="item.identifier" class="py-2.5">
                                <div class="flex items-center justify-between gap-3 text-[13.5px]">
                                    <span class="flex items-center gap-2 min-w-0"><i class="las text-[18px] text-[#0b6bff]" :class="paymentIcon( item.identifier )"></i><span class="truncate">{{ item.label }}</span><span class="hd-muted text-[12px]">· {{ item.count }}</span></span>
                                    <span class="font-semibold hd-num">{{ money( item.amount ) }}</span>
                                </div>
                                <div class="hd-progress mt-2"><span class="ok" :style="{ width: paymentShare( item.amount ) + '%' }"></span></div>
                            </div>
                        </div>
                    </section>
                    <section class="hd-card">
                        <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-user-tie"></i> Par vendeur</h2></div>
                        <div class="hd-card-body !pt-0 flex flex-col gap-1">
                            <div v-for="seller of report.sellers" :key="seller.id" class="flex items-center gap-3 py-2">
                                <span class="h-8 w-8 rounded-full bg-[#eaf2ff] text-[#0b6bff] flex items-center justify-center text-[11px] font-bold shrink-0">{{ initials( seller.name ) }}</span>
                                <div class="min-w-0 flex-auto"><div class="text-[13.5px] font-semibold truncate">{{ seller.name }}</div><div class="text-[12px] hd-muted">{{ seller.count }} vente(s)</div></div>
                                <span class="text-[13.5px] font-semibold hd-num">{{ money( seller.revenue ) }}</span>
                            </div>
                            <div v-if="report.sellers.length === 0" class="text-[13px] hd-muted py-2">Aucune vente.</div>
                        </div>
                    </section>
                </div>
            </div>
        </template>
    </div>
</template>
<script lang="ts">
import { Chart, BarController, BarElement, LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip, Filler } from 'chart.js';
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import { api, url, money, number, date, initials, paymentIcon, periodRange, compactMoney, notifyError } from './shared';

Chart.register( BarController, BarElement, LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip, Filler );

export default {
    name: 'hd-sales-report',
    components: { HdPageHeader, HdStatTile },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            period: this.props.from ? 'custom' : 'month',
            range: this.props.from ? { from: this.props.from, to: this.props.to || this.props.from } : periodRange( 'month' ),
            report: null as any,
            loading: false,
            chart: null as any,
            activeTab: 'products',
            periods: [
                { value: 'week', label: '7 jours' },
                { value: 'month', label: 'Ce mois' },
                { value: 'quarter', label: '90 jours' },
                { value: 'year', label: 'Cette année' },
                { value: 'custom', label: 'Période' },
            ],
            tabs: [
                { value: 'products', label: 'Meilleurs produits' },
                { value: 'categories', label: 'Catégories' },
                { value: 'customers', label: 'Meilleurs clients' },
            ],
        };
    },
    computed: {
        currentRows() {
            return this.report ? ( this.report[ this.activeTab ] || [] ) : [];
        },
    },
    mounted() {
        this.load();
    },
    unmounted() {
        this.chart?.destroy();
    },
    methods: {
        url, money, number, date, initials, paymentIcon,
        go( path: string ) {
            window.location.href = url( path );
        },
        setPeriod( value: string ) {
            this.period = value;
            const today = periodRange( 'today' ).to;
            if ( value === 'quarter' ) {
                const d = new Date();
                d.setDate( d.getDate() - 89 );
                this.range = { from: d.toISOString().slice( 0, 10 ), to: today };
            } else if ( value === 'year' ) {
                this.range = { from: `${new Date().getFullYear()}-01-01`, to: today };
            } else if ( value !== 'custom' ) {
                this.range = periodRange( value );
            }
            if ( value !== 'custom' ) {
                this.load();
            }
        },
        share( value: number ) {
            const total = this.report.categories.reduce( ( sum, row ) => sum + row.revenue, 0 );
            return total > 0 ? Math.round( value / total * 100 ) : 0;
        },
        paymentShare( value: number ) {
            const max = Math.max( ...this.report.payments.map( item => item.amount ), 1 );
            return Math.round( value / max * 100 );
        },
        async load() {
            this.loading = true;
            try {
                this.report = await api( 'get', url( `/api/hdental/reports/sales?from=${this.range.from}&to=${this.range.to}` ) );
                this.$nextTick( () => this.renderChart() );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        renderChart() {
            const canvas = this.$refs.chart as HTMLCanvasElement | undefined;
            if ( ! canvas || ! this.report ) {
                return;
            }
            this.chart?.destroy();
            const days = this.report.daily;
            const long = days.length > 45;
            const labels = days.map( day => new Date( day.date ).toLocaleDateString( 'fr-FR', long ? { month: 'short', day: '2-digit' } : { weekday: 'short', day: '2-digit' } ) );
            this.chart = new Chart( canvas, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [
                        { type: 'bar', label: "Chiffre d'affaires", data: days.map( day => day.revenue ), backgroundColor: 'rgba(15, 95, 253, .85)', borderRadius: 6, maxBarThickness: 26, order: 2 },
                        { type: 'line', label: 'Marge', data: days.map( day => day.margin ), borderColor: '#12a150', backgroundColor: 'rgba(18, 161, 80, .08)', borderWidth: 2.5, pointRadius: long ? 0 : 3, pointBackgroundColor: '#12a150', tension: .35, fill: true, order: 1 },
                    ] as any,
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: ( context: any ) => `${context.dataset.label} : ${money( context.parsed.y )}` } },
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: '#8a95b5', font: { size: 11 }, maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
                        y: { beginAtZero: true, grid: { color: '#eef2fb' }, border: { display: false }, ticks: { color: '#8a95b5', font: { size: 11 }, callback: ( value: any ) => compactMoney( Number( value ) ) } },
                    },
                },
            } );
        },
        exportCsv() {
            const rows = [ [ 'Produit', 'Quantité', 'Ventes (DA)', 'Coût (DA)', 'Marge (DA)', 'Taux de marge (%)' ] ];
            this.report.products.forEach( row => rows.push( [ row.name, row.quantity, row.revenue, row.cost, row.margin, row.margin_rate ] ) );
            const csv = rows.map( row => row.map( cell => `"${String( cell ).replace( /"/g, '""' )}"` ).join( ';' ) ).join( '\n' );
            const blob = new Blob( [ '﻿' + csv ], { type: 'text/csv;charset=utf-8' } );
            const link = document.createElement( 'a' );
            link.href = URL.createObjectURL( blob );
            link.download = `ventes-${this.range.from}-${this.range.to}.csv`;
            link.click();
            setTimeout( () => URL.revokeObjectURL( link.href ), 1000 );
        },
    },
};
</script>
