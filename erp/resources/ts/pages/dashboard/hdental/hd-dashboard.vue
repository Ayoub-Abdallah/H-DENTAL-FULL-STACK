<template>
    <div class="hd-dashboard pb-2">
        <!-- Greeting -->
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 mb-7">
            <div>
                <h1 class="text-[32px] leading-[1.15] font-bold hd-navy tracking-tight">Bonjour {{ firstName }},</h1>
                <p class="text-[17px] mt-2 text-[#5b6788]">Voici un aperçu de votre activité {{ periodLabel }}.</p>
            </div>
            <div class="relative" ref="periodRoot">
                <button type="button" class="hd-select-pill" @click="periodOpen = ! periodOpen" :aria-expanded="periodOpen" aria-haspopup="listbox">
                    <i class="las la-calendar text-xl"></i>
                    <span>{{ periodOptions.find( p => p.value === period ).label }}</span>
                    <i class="las la-angle-down text-sm ml-1"></i>
                </button>
                <div v-if="periodOpen" class="hd-dropdown absolute right-0 mt-2 w-52 z-40 py-1" role="listbox">
                    <button v-for="option of periodOptions" :key="option.value" type="button" role="option" :aria-selected="option.value === period"
                        class="hd-dropdown-item w-full text-left text-sm" :class="{ active: option.value === period }" @click="setPeriod( option.value )">
                        <i class="las" :class="option.value === period ? 'la-check text-[#0b6bff]' : 'la-calendar-day hd-muted'"></i>
                        {{ option.label }}
                    </button>
                </div>
            </div>
        </div>

        <div v-if="! data && loading" class="py-24"><hd-spinner :size="36" label="Chargement du tableau de bord…"></hd-spinner></div>

        <template v-if="data">
            <!-- KPI cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5 mb-6">
                <div v-for="card of kpiCards" :key="card.key" class="hd-card hd-kpi p-6">
                    <div class="flex items-start gap-4 relative z-10">
                        <div class="hd-kpi-icon" :class="card.tone"><i class="las" :class="card.icon"></i></div>
                        <div class="min-w-0 pt-1">
                            <div class="hd-kpi-label">{{ card.label }}</div>
                            <div class="hd-kpi-value mt-1.5">{{ card.value }}</div>
                            <div class="mt-2.5">
                                <span v-if="card.warning" class="hd-trend-warn inline-flex items-center gap-1"><i class="las la-exclamation-triangle"></i> {{ card.warning }}</span>
                                <span v-else-if="card.trend" :class="card.trend.direction === 'down' ? 'hd-trend-down' : 'hd-trend-up'" class="inline-flex items-center gap-1">
                                    <i class="las" :class="card.trend.direction === 'down' ? 'la-arrow-down' : 'la-arrow-up'"></i>
                                    {{ card.trend.direction === 'down' ? '-' : '+' }}{{ formatPercent( card.trend.value ) }}%
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="hd-kpi-spark"><hd-sparkline :values="card.spark" :color="card.color"></hd-sparkline></div>
                </div>
            </div>

            <!-- Chart + actions -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 mb-6">
                <div class="hd-card xl:col-span-7 p-6 flex flex-col min-h-[300px]">
                    <div class="flex items-center justify-between gap-3 flex-wrap mb-3">
                        <h2 class="hd-card-title flex items-center gap-3"><i class="las la-chart-bar text-[26px] text-[#0b6bff]"></i> Évolution des Ventes</h2>
                        <div class="hd-segment" role="tablist">
                            <button v-for="option of rangeOptions" :key="option.value" type="button" role="tab" :aria-selected="range === option.value"
                                :class="{ active: range === option.value }" @click="setRange( option.value )">{{ option.label }}</button>
                        </div>
                    </div>
                    <div class="relative flex-auto min-h-[230px]">
                        <canvas ref="chart" aria-label="Évolution des ventes" role="img"></canvas>
                        <div v-if="chartLoading" class="absolute inset-0 flex items-center justify-center bg-white/60 rounded-xl"><hd-spinner :size="26"></hd-spinner></div>
                    </div>
                </div>

                <div class="xl:col-span-5 flex flex-col gap-5">
                    <a :href="links.pos" class="hd-hero flex items-center flex-auto">
                        <img src="/images/hdental/pos-terminal.png" alt="" class="hd-hero-art" />
                        <div class="relative z-10 flex items-center gap-6 px-7 py-8">
                            <div class="hd-hero-icon"><i class="las la-calculator"></i></div>
                            <div>
                                <div class="text-[24px] font-bold leading-tight whitespace-nowrap">Nouvelle Vente</div>
                                <div class="text-[15px] text-white/90 mt-1.5 whitespace-nowrap">Commencer une transaction</div>
                            </div>
                        </div>
                    </a>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <a :href="links.newQuote" class="hd-card hd-action-card">
                            <div class="hd-action-icon"><i class="las la-file-alt"></i></div>
                            <div class="flex-auto min-w-0">
                                <div class="font-bold hd-navy text-[16px] whitespace-nowrap">Nouveau Devis</div>
                                <div class="text-[13.5px] text-[#5b6788] mt-0.5">Créer une proposition</div>
                            </div>
                            <div class="hd-action-chevron"><i class="las la-angle-right"></i></div>
                        </a>
                        <a :href="links.newInvoice" class="hd-card hd-action-card">
                            <div class="hd-action-icon"><i class="las la-file-invoice"></i></div>
                            <div class="flex-auto min-w-0">
                                <div class="font-bold hd-navy text-[16px] whitespace-nowrap">Nouvelle Facture</div>
                                <div class="text-[13.5px] text-[#5b6788] mt-0.5">Facturer un client</div>
                            </div>
                            <div class="hd-action-chevron"><i class="las la-angle-right"></i></div>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Transactions + stock -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="hd-card xl:col-span-7 p-6">
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="hd-card-title flex items-center gap-3"><i class="las la-clock text-[26px] text-[#0b6bff]"></i> Dernières Transactions</h2>
                        <a :href="links.invoices" class="hd-link">Voir tout <i class="las la-arrow-right"></i></a>
                    </div>
                    <div v-if="data.transactions.length === 0" class="hd-empty"><i class="las la-receipt"></i>Aucune transaction pour le moment.</div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-[14px]">
                            <tbody>
                                <tr v-for="( tx, index ) of data.transactions" :key="index" class="cursor-pointer hover:bg-[#f7f9ff]" :class="index < data.transactions.length - 1 ? 'border-b border-[#eef2fb]' : ''" @click="go( tx.url )">
                                    <td class="py-3 pl-1 pr-3 w-10"><i class="las text-[22px] text-[#0b6bff]" :class="typeIcon( tx.type )"></i></td>
                                    <td class="py-3 pr-4 w-[110px]"><span class="hd-type-badge">{{ typeLabel( tx.type ) }}</span></td>
                                    <td class="py-3 pr-4 hd-navy font-medium whitespace-nowrap">{{ tx.customer }}</td>
                                    <td class="py-3 pr-4 hd-navy font-semibold text-right whitespace-nowrap">{{ money( tx.amount ) }}</td>
                                    <td class="py-3 pr-4 text-[#7a86a8] whitespace-nowrap">{{ relativeTime( tx.date ) }}</td>
                                    <td class="py-3 pr-1 text-right"><span class="hd-badge" :class="txStatus( tx ).color">{{ txStatus( tx ).label }}</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="hd-card xl:col-span-5 p-6">
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="hd-card-title flex items-center gap-3"><i class="las la-cube text-[26px] text-[#0b6bff]"></i> Stock en Aperçu</h2>
                        <a :href="links.stock" class="hd-link">Voir le stock <i class="las la-arrow-right"></i></a>
                    </div>
                    <div v-if="data.stock.length === 0" class="hd-empty"><i class="las la-box-open"></i>Aucun produit suivi en stock.</div>
                    <div v-for="( item, index ) of data.stock" :key="item.unit_quantity_id" class="flex items-center gap-4 py-3" :class="index < data.stock.length - 1 ? 'border-b border-[#eef2fb]' : ''">
                        <div class="hd-thumb">
                            <img v-if="item.thumbnail" :src="item.thumbnail" alt="" />
                            <i v-else class="las la-tooth"></i>
                        </div>
                        <div class="min-w-0 flex-auto">
                            <div class="font-semibold hd-navy text-[14px] truncate">{{ item.name }}</div>
                            <div class="text-[12.5px] text-[#5b6788] mt-0.5">Stock : {{ number( item.quantity ) }} {{ pluralUnit( item.unit, item.quantity ) }}</div>
                        </div>
                        <div class="w-[34%] max-w-[160px] hidden sm:block">
                            <div class="hd-progress"><span :class="stockCss( item.status )" :style="{ width: Math.max( 4, item.ratio * 100 ) + '%' }"></span></div>
                        </div>
                        <div class="w-[78px] text-right">
                            <span v-if="item.status === 'ok'" class="hd-status-text ok">OK</span>
                            <span v-else-if="item.status === 'low'" class="hd-status-text low inline-flex items-center gap-1"><i class="las la-exclamation-triangle"></i>Faible</span>
                            <span v-else class="hd-status-text critical inline-flex items-center gap-1"><i class="las la-exclamation-triangle"></i>{{ item.status === 'out' ? 'Rupture' : 'Critique' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
<script lang="ts">
import {
    Chart,
    LineController,
    LineElement,
    PointElement,
    LinearScale,
    CategoryScale,
    Filler,
    Tooltip,
} from 'chart.js';
import HdSparkline from './components/HdSparkline.vue';
import HdSpinner from './components/HdSpinner.vue';
import { api, url, money, number, relativeTime, notifyError, compactMoney } from './shared';

Chart.register( LineController, LineElement, PointElement, LinearScale, CategoryScale, Filler, Tooltip );

declare const ns;

/**
 * Draws the navy value bubble above the highest point (as in the mockup).
 */
const peakLabelPlugin = {
    id: 'hdPeakLabel',
    afterDatasetsDraw( chart: any ) {
        const dataset = chart.data.datasets[ 0 ];
        if ( ! dataset || ! dataset.data.length ) {
            return;
        }
        const values = dataset.data.map( Number );
        const max = Math.max( ...values );
        if ( max <= 0 ) {
            return;
        }
        const index = chart.$hdActiveIndex ?? values.lastIndexOf( max );
        const point = chart.getDatasetMeta( 0 ).data[ index ];
        if ( ! point ) {
            return;
        }
        const { ctx } = chart;
        const text = money( values[ index ] );
        ctx.save();
        ctx.font = '600 12.5px Inter, sans-serif';
        const width = ctx.measureText( text ).width + 22;
        const height = 28;
        const x = Math.min( Math.max( point.x - width / 2, chart.chartArea.left ), chart.chartArea.right - width );
        const y = point.y - height - 12;
        ctx.fillStyle = '#0a1a4f';
        ctx.beginPath();
        ( ctx as any ).roundRect( x, y, width, height, 9 );
        ctx.fill();
        ctx.beginPath();
        ctx.moveTo( point.x - 6, y + height );
        ctx.lineTo( point.x + 6, y + height );
        ctx.lineTo( point.x, y + height + 6 );
        ctx.fill();
        ctx.fillStyle = '#fff';
        ctx.textBaseline = 'middle';
        ctx.fillText( text, x + 11, y + height / 2 + 0.5 );
        ctx.beginPath();
        ctx.arc( point.x, point.y, 7, 0, Math.PI * 2 );
        ctx.fillStyle = '#fff';
        ctx.fill();
        ctx.lineWidth = 3;
        ctx.strokeStyle = '#0b6bff';
        ctx.stroke();
        ctx.restore();
    },
};

export default {
    name: 'hd-dashboard',
    components: { HdSparkline, HdSpinner },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            data: null as any,
            loading: false,
            chartLoading: false,
            period: 'today',
            range: '7d',
            periodOpen: false,
            chart: null as any,
            timer: null as any,
            periodOptions: [
                { value: 'today', label: 'Aujourd\'hui' },
                { value: 'week', label: 'Cette semaine' },
                { value: 'month', label: 'Ce mois' },
                { value: 'year', label: 'Cette année' },
            ],
            rangeOptions: [
                { value: '7d', label: '7J' },
                { value: '30d', label: '30J' },
                { value: '90d', label: '90J' },
                { value: '1y', label: '1A' },
            ],
            links: {
                pos: url( '/dashboard/point-de-vente' ),
                newQuote: url( '/dashboard/devis/nouveau' ),
                newInvoice: url( '/dashboard/factures/nouvelle' ),
                invoices: url( '/dashboard/factures' ),
                stock: url( '/dashboard/stock' ),
            },
        };
    },
    computed: {
        firstName() {
            const user = ns?.user || {};
            const name = ( user.first_name || user.username || '' ).trim();
            return name ? name.charAt( 0 ).toUpperCase() + name.slice( 1 ) : '';
        },
        periodLabel() {
            return { today: 'aujourd\'hui', week: 'cette semaine', month: 'ce mois-ci', year: 'cette année' }[ this.period ];
        },
        salesLabel() {
            return { today: 'Ventes Aujourd\'hui', week: 'Ventes de la Semaine', month: 'Ventes du Mois', year: 'Ventes de l\'Année' }[ this.period ];
        },
        kpiCards() {
            const k = this.data.kpis;
            return [
                { key: 'sales', label: this.salesLabel, value: money( k.sales.value ), trend: k.sales.trend, spark: k.sales.spark, icon: 'la-shopping-cart', tone: 'blue', color: '#0b6bff' },
                { key: 'sold', label: 'Produits Vendus', value: number( k.products_sold.value ), trend: k.products_sold.trend, spark: k.products_sold.spark, icon: 'la-box', tone: 'orange', color: '#fb7a1f' },
                { key: 'customers', label: 'Clients Actifs', value: number( k.active_customers.value ), trend: k.active_customers.trend, spark: k.active_customers.spark, icon: 'la-user-friends', tone: 'indigo', color: '#2f6bff' },
                { key: 'stock', label: 'Stock Faible', value: number( k.low_stock.value ), warning: k.low_stock.value > 0 ? 'À réapprovisionner' : null, trend: k.low_stock.value > 0 ? null : { direction: 'flat', value: 0 }, spark: k.low_stock.spark, icon: 'la-cube', tone: 'purple', color: '#8b6cff' },
            ];
        },
    },
    mounted() {
        this.load();
        this.timer = setInterval( () => this.load( true ), 60000 );
        document.addEventListener( 'click', this.closePeriod );
    },
    unmounted() {
        clearInterval( this.timer );
        document.removeEventListener( 'click', this.closePeriod );
        this.chart?.destroy();
    },
    methods: {
        money,
        number,
        relativeTime,
        formatPercent( value: number ) {
            return Number( value ).toLocaleString( 'fr-FR', { maximumFractionDigits: 1 }).replace( ',', '.' );
        },
        closePeriod( event: MouseEvent ) {
            const root = this.$refs.periodRoot as HTMLElement;
            if ( root && ! root.contains( event.target as Node ) ) {
                this.periodOpen = false;
            }
        },
        go( target: string ) {
            if ( target ) {
                window.location.href = target;
            }
        },
        setPeriod( value: string ) {
            this.period = value;
            this.periodOpen = false;
            this.load();
        },
        async setRange( value: string ) {
            this.range = value;
            this.chartLoading = true;
            try {
                const chart = await api( 'get', url( `/api/hdental/dashboard/chart?range=${value}` ) );
                this.data.chart = chart;
                this.renderChart();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.chartLoading = false;
            }
        },
        async load( silent = false ) {
            if ( ! silent ) {
                this.loading = true;
            }
            try {
                this.data = await api( 'get', url( `/api/hdental/dashboard?period=${this.period}&range=${this.range}` ) );
                this.$nextTick( () => this.renderChart() );
            } catch ( error ) {
                if ( ! silent ) {
                    notifyError( error, 'Impossible de charger le tableau de bord.' );
                }
            } finally {
                this.loading = false;
            }
        },
        renderChart() {
            const canvas = this.$refs.chart as HTMLCanvasElement;
            if ( ! canvas || ! this.data ) {
                return;
            }
            const chartData = this.data.chart;
            const ctx = canvas.getContext( '2d' ) as CanvasRenderingContext2D;
            const gradient = ctx.createLinearGradient( 0, 0, 0, canvas.clientHeight || 260 );
            gradient.addColorStop( 0, 'rgba(11, 107, 255, 0.22)' );
            gradient.addColorStop( 1, 'rgba(11, 107, 255, 0.0)' );

            const dense = chartData.values.length > 31;

            const config: any = {
                type: 'line',
                data: {
                    labels: chartData.labels,
                    datasets: [{
                        data: chartData.values,
                        borderColor: '#0b6bff',
                        borderWidth: 3,
                        backgroundColor: gradient,
                        fill: true,
                        tension: 0.42,
                        pointRadius: dense ? 0 : 4.5,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#0b6bff',
                        pointBorderColor: '#0b6bff',
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: 500 },
                    layout: { padding: { top: 44, right: 8 } },
                    interaction: { mode: 'index', intersect: false },
                    onHover: ( event: any, elements: any[], chart: any ) => {
                        const next = elements.length ? elements[ 0 ].index : null;
                        if ( chart.$hdActiveIndex !== next ) {
                            chart.$hdActiveIndex = next;
                            chart.draw();
                        }
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: { enabled: false },
                    },
                    scales: {
                        x: {
                            grid: { color: '#eef2fb', drawTicks: false },
                            border: { display: false },
                            ticks: { color: '#5b6788', font: { size: 12.5, family: 'Inter' }, padding: 10, maxRotation: 0, autoSkip: true, maxTicksLimit: dense ? 12 : 31 },
                        },
                        y: {
                            beginAtZero: true,
                            suggestedMax: Math.max( ...chartData.values.map( Number ) ) > 0 ? undefined : 200000,
                            grid: { color: '#eef2fb', drawTicks: false },
                            border: { display: false },
                            ticks: { color: '#5b6788', font: { size: 12.5, family: 'Inter' }, padding: 12, maxTicksLimit: 5, callback: ( value: number ) => compactMoney( value ) },
                        },
                    },
                },
                plugins: [ peakLabelPlugin ],
            };

            if ( this.chart ) {
                this.chart.destroy();
            }
            this.chart = new Chart( canvas, config );
        },
        typeLabel( type: string ) {
            return { sale: 'Vente', invoice: 'Facture', delivery: 'BL', quote: 'Devis' }[ type ] || type;
        },
        typeIcon( type: string ) {
            return { sale: 'la-shopping-cart', invoice: 'la-file-alt', delivery: 'la-truck', quote: 'la-file-alt' }[ type ] || 'la-file';
        },
        txStatus( tx ) {
            const map: Record<string, { label: string, color: string }> = {
                paid: { label: 'Payée', color: 'green' },
                partially_paid: { label: 'Partielle', color: 'orange' },
                issued: { label: 'Émise', color: 'blue' },
                overdue: { label: 'En retard', color: 'red' },
                void: { label: 'Annulée', color: 'gray' },
                refunded: { label: 'Remboursée', color: 'purple' },
                'delivery:draft': { label: 'Brouillon', color: 'gray' },
                'delivery:partial': { label: 'Partielle', color: 'orange' },
                'delivery:delivered': { label: 'Livrée', color: 'sky' },
                'delivery:invoiced': { label: 'Facturée', color: 'green' },
                'delivery:cancelled': { label: 'Annulée', color: 'red' },
                'quote:draft': { label: 'Brouillon', color: 'gray' },
                'quote:sent': { label: 'En attente', color: 'orange' },
                'quote:accepted': { label: 'Accepté', color: 'green' },
                'quote:refused': { label: 'Refusé', color: 'red' },
                'quote:expired': { label: 'Expiré', color: 'gray' },
                'quote:converted': { label: 'Facturé', color: 'green' },
            };
            return map[ tx.status ] || { label: tx.status, color: 'gray' };
        },
        stockCss( status: string ) {
            return { ok: 'ok', low: 'low', critical: 'critical', out: 'critical' }[ status ];
        },
        pluralUnit( unit: string, quantity: number ) {
            const name = ( unit || '' ).toLowerCase();
            if ( ! name || quantity <= 1 || /[sx]$/.test( name ) ) {
                return name;
            }
            return name.split( ' ' ).map( ( word, i ) => i === 0 ? word + 's' : word ).join( ' ' );
        },
    },
};
</script>
