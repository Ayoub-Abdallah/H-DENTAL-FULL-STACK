<template>
    <div>
        <hd-page-header title="Demandes clients" :subtitle="data ? 'Du ' + date( data.period.from ) + ' au ' + date( data.period.to ) + ' · site web, WhatsApp et commandes en ligne' : 'Ce que vos clients recherchent et demandent'">
            <template #actions>
                <div class="hd-segment">
                    <button v-for="option of periods" :key="option.value" type="button" :class="{ active: days === option.value }" @click="setDays( option.value )">{{ option.label }}</button>
                </div>
                <a :href="url( '/dashboard/assistant' )" class="hd-btn"><i class="las la-comments"></i> Conversations</a>
            </template>
        </hd-page-header>

        <div v-if="! data" class="py-24"><hd-spinner :size="34"></hd-spinner></div>
        <template v-else>
            <div class="hd-stat-grid mb-5">
                <hd-stat-tile label="Conversations" :value="number( data.kpis.conversations )" :hint="number( data.kpis.customer_messages ) + ' messages clients'" icon="la-comments" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="Résolues sans conseiller" :value="data.kpis.automation_rate === null ? '—' : number( data.kpis.automation_rate, 1 ) + ' %'" :hint="data.kpis.handoffs + ' transférée(s) à un conseiller'" icon="la-robot" :tone="data.kpis.automation_rate >= 70 ? 'green' : 'orange'"></hd-stat-tile>
                <hd-stat-tile label="Commandes par l'assistant" :value="String( data.kpis.order_requests )" :hint="money( data.kpis.order_requests_value ) + ' demandés'" icon="la-shopping-bag" tone="purple"></hd-stat-tile>
                <hd-stat-tile label="Commandes du site" :value="String( data.kpis.web_orders )" :hint="money( data.kpis.web_orders_value )" icon="la-globe" tone="indigo"></hd-stat-tile>
                <hd-stat-tile label="Recherches sans résultat" :value="String( data.kpis.missed_searches )" :hint="data.kpis.unanswered + ' question(s) sans réponse'" icon="la-search-minus" :tone="data.kpis.missed_searches ? 'red' : 'gray'"></hd-stat-tile>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5 mb-5">
                <div class="hd-card xl:col-span-2">
                    <div class="hd-card-head">
                        <h2 class="hd-card-title"><i class="las la-chart-area"></i> Activité</h2>
                        <div class="flex items-center gap-4 text-[12px] hd-muted">
                            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-[#0f5ffd]"></span>Conversations</span>
                            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-[#22c55e]"></span>Commandes</span>
                        </div>
                    </div>
                    <div class="hd-card-body !pt-0">
                        <div class="flex items-end gap-[3px] h-44">
                            <div v-for="day of data.daily" :key="day.date" class="flex-1 h-full flex flex-col justify-end items-stretch gap-[2px] group relative" :title="date( day.date ) + ' : ' + day.conversations + ' conversation(s), ' + day.orders + ' commande(s)'">
                                <div class="rounded-t-[3px] bg-[#22c55e]/80" :style="{ height: share( day.orders, maxDaily ) + '%' }"></div>
                                <div class="rounded-t-[3px] bg-[#0f5ffd] group-hover:bg-[#0b4fd6]" :style="{ height: Math.max( day.conversations ? 3 : 0, share( day.conversations, maxDaily ) ) + '%' }"></div>
                            </div>
                        </div>
                        <div class="flex justify-between text-[11px] hd-muted mt-2">
                            <span>{{ date( data.daily[ 0 ]?.date ) }}</span>
                            <span>{{ date( data.daily[ data.daily.length - 1 ]?.date ) }}</span>
                        </div>
                    </div>
                </div>
                <div class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-clock"></i> Heures d'affluence</h2></div>
                    <div class="hd-card-body !pt-0">
                        <div class="flex items-end gap-[3px] h-32">
                            <div v-for="( count, hour ) of data.hours" :key="hour" class="flex-1 h-full flex flex-col justify-end" :title="hour + 'h : ' + count + ' message(s)'">
                                <div class="rounded-t-[3px]" :class="count ? 'bg-gradient-to-t from-[#6d4cff] to-[#a48dff]' : 'bg-[#eef2fb]'" :style="{ height: Math.max( 4, share( count, maxHour ) ) + '%' }"></div>
                            </div>
                        </div>
                        <div class="flex justify-between text-[11px] hd-muted mt-1.5"><span>0h</span><span>6h</span><span>12h</span><span>18h</span><span>23h</span></div>
                        <div class="mt-4 flex flex-col gap-2">
                            <div v-for="( count, channel ) of data.channels" :key="channel" class="flex items-center justify-between text-[13px]">
                                <span class="flex items-center gap-2"><i :class="channel === 'whatsapp' ? 'lab la-whatsapp text-[#1faa59]' : 'las la-globe text-[#0b6bff]'"></i>{{ channel === 'whatsapp' ? 'WhatsApp' : 'Site web' }}</span>
                                <span class="font-semibold">{{ count }}</span>
                            </div>
                            <div v-if="! Object.keys( data.channels ).length" class="text-[13px] hd-muted">Aucune conversation sur la période.</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mb-5">
                <div class="hd-card">
                    <div class="hd-card-head">
                        <div>
                            <h2 class="hd-card-title"><i class="las la-search"></i> Produits les plus recherchés</h2>
                            <p class="hd-card-subtitle">Termes tapés ou demandés par les clients</p>
                        </div>
                    </div>
                    <div class="hd-card-body !pt-0">
                        <div v-if="! data.top_searches.length" class="text-[13px] hd-muted py-4">Pas encore de recherche.</div>
                        <div v-for="item of data.top_searches" :key="item.query" class="py-2">
                            <div class="flex items-center justify-between gap-3 text-[13.5px]">
                                <span class="truncate">{{ item.query }}</span>
                                <span class="flex items-center gap-2 shrink-0"><span v-if="item.results === 0" class="hd-badge sm red">0 résultat</span><b>{{ item.count }}</b></span>
                            </div>
                            <div class="hd-progress mt-1.5"><span class="ok" :style="{ width: share( item.count, data.top_searches[ 0 ].count ) + '%' }"></span></div>
                        </div>
                    </div>
                </div>
                <div class="hd-card">
                    <div class="hd-card-head">
                        <div>
                            <h2 class="hd-card-title"><i class="las la-search-minus text-[#dc2626]"></i> Demandés mais introuvables</h2>
                            <p class="hd-card-subtitle">Opportunités : produits à référencer ou synonymes à ajouter</p>
                        </div>
                    </div>
                    <div class="hd-card-body !pt-0">
                        <div v-if="! data.missed_searches.length" class="text-[13px] hd-muted py-4"><i class="las la-check-circle text-[#0e9f6e]"></i> Toutes les recherches ont trouvé un produit.</div>
                        <div v-for="item of data.missed_searches" :key="item.query" class="flex items-center gap-3 py-2 border-b border-[#f1f4fb] last:border-0">
                            <div class="min-w-0 flex-auto">
                                <div class="text-[13.5px] font-semibold truncate">{{ item.query }}</div>
                                <div class="text-[12px] hd-muted">{{ item.count }} demande(s) · dernière {{ relativeTime( item.last_at ) }}</div>
                            </div>
                            <a :href="url( '/dashboard/produits/nouveau?nom=' + encodeURIComponent( item.query ) )" class="hd-btn xs"><i class="las la-plus"></i> Produit</a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 mb-5">
                <div class="hd-card overflow-hidden">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-fire"></i> Produits les plus présentés</h2></div>
                    <div class="hd-table-wrap">
                        <table class="hd-table compact">
                            <thead><tr><th>Produit</th><th class="num">Demandes</th><th class="num">Stock</th></tr></thead>
                            <tbody>
                                <tr v-for="item of data.top_products" :key="item.id">
                                    <td><a :href="url( '/dashboard/produits/' + item.id + '/modifier' )" class="hd-cell-main hover:text-[#0f5ffd]">{{ item.name }}</a><div class="hd-cell-sub">Réf. {{ item.sku || '—' }}</div></td>
                                    <td class="num font-semibold">{{ item.count }}</td>
                                    <td class="num"><span :class="item.stock !== null && item.stock <= 0 ? 'text-[#dc2626] font-semibold' : ''">{{ item.stock === null ? '—' : number( item.stock ) }}</span></td>
                                </tr>
                                <tr v-if="! data.top_products.length"><td colspan="3" class="hd-muted text-center py-6">Aucune donnée sur la période.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="hd-card overflow-hidden">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-shopping-cart"></i> Produits commandés en ligne</h2></div>
                    <div class="hd-table-wrap">
                        <table class="hd-table compact">
                            <thead><tr><th>Produit</th><th class="num">Qté</th><th class="num">Commandes</th><th class="num">Montant</th></tr></thead>
                            <tbody>
                                <tr v-for="item of data.ordered_products" :key="item.sku + item.name">
                                    <td><div class="hd-cell-main">{{ item.name }}</div><div class="hd-cell-sub">Réf. {{ item.sku || '—' }}</div></td>
                                    <td class="num font-semibold">{{ number( item.quantity, 2 ) }}</td>
                                    <td class="num">{{ item.orders }}</td>
                                    <td class="num">{{ money( item.value ) }}</td>
                                </tr>
                                <tr v-if="! data.ordered_products.length"><td colspan="4" class="hd-muted text-center py-6">Aucune commande en ligne sur la période.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
                <div class="hd-card xl:col-span-2">
                    <div class="hd-card-head">
                        <div>
                            <h2 class="hd-card-title"><i class="las la-question-circle"></i> Questions sans réponse & transferts</h2>
                            <p class="hd-card-subtitle">Ajoutez la réponse à la base de connaissances pour que l'assistant sache répondre la prochaine fois.</p>
                        </div>
                    </div>
                    <div class="hd-card-body !pt-0">
                        <div v-if="! data.unanswered.length" class="text-[13px] hd-muted py-4"><i class="las la-check-circle text-[#0e9f6e]"></i> Aucune question laissée sans réponse.</div>
                        <div v-for="( item, index ) of data.unanswered" :key="index" class="flex items-center gap-3 py-2.5 border-b border-[#f1f4fb] last:border-0">
                            <span class="hd-stat-icon !w-8 !h-8 !text-[15px] shrink-0" :class="item.type === 'handoff' ? 'hd-tone-purple' : 'hd-tone-orange'"><i class="las" :class="item.type === 'handoff' ? 'la-hand-paper' : 'la-question'"></i></span>
                            <div class="min-w-0 flex-auto">
                                <div class="text-[13.5px] truncate">{{ item.query || '—' }}</div>
                                <div class="text-[12px] hd-muted">{{ item.type === 'handoff' ? 'Transfert à un conseiller' : 'Sans réponse' }} · {{ relativeTime( item.created_at ) }}</div>
                            </div>
                            <a :href="url( '/dashboard/assistant?conversation=' + item.conversation_id )" class="hd-btn xs ghost" title="Voir la conversation"><i class="las la-comment"></i></a>
                            <a v-if="item.type !== 'handoff'" :href="url( '/dashboard/assistant/connaissances?question=' + encodeURIComponent( item.query || '' ) )" class="hd-btn xs"><i class="las la-plus"></i> Réponse</a>
                        </div>
                    </div>
                </div>
                <div class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-book"></i> Articles les plus utilisés</h2></div>
                    <div class="hd-card-body !pt-0">
                        <div v-if="! data.knowledge.length" class="text-[13px] hd-muted py-4">Aucun article consulté par l'assistant.</div>
                        <div v-for="article of data.knowledge" :key="article.id" class="flex items-center justify-between gap-3 py-2 text-[13.5px]">
                            <span class="truncate">{{ article.title }}</span>
                            <span class="font-semibold shrink-0">{{ article.usage_count }}</span>
                        </div>
                        <div class="hd-divider mt-3 pt-3 text-[12.5px] hd-muted flex flex-col gap-1">
                            <span>Temps de réponse moyen : <b class="hd-navy">{{ data.kpis.avg_latency_ms ? ( data.kpis.avg_latency_ms / 1000 ).toFixed( 1 ) + ' s' : '—' }}</b></span>
                            <span>Jetons consommés : <b class="hd-navy">{{ number( data.kpis.tokens ) }}</b></span>
                            <span v-if="data.kpis.failures">Erreurs de l'IA : <b class="text-[#dc2626]">{{ data.kpis.failures }}</b></span>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdSpinner from './components/HdSpinner.vue';
import { api, url, money, number, date, relativeTime, addDaysIso, todayIso, notifyError } from './shared';

export default {
    name: 'hd-assistant-analytics',
    components: { HdPageHeader, HdStatTile, HdSpinner },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            days: 30,
            data: null as any,
            periods: [
                { value: 7, label: '7 jours' },
                { value: 30, label: '30 jours' },
                { value: 90, label: '90 jours' },
            ],
        };
    },
    computed: {
        maxDaily() {
            return Math.max( 1, ...this.data.daily.map( day => day.conversations + day.orders ) );
        },
        maxHour() {
            return Math.max( 1, ...this.data.hours );
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        url, money, number, date, relativeTime,
        share( value: number, max: number ) {
            return max > 0 ? Math.round( ( value / max ) * 100 ) : 0;
        },
        setDays( days: number ) {
            this.days = days;
            this.load();
        },
        async load() {
            try {
                const from = addDaysIso( -( this.days - 1 ) );
                this.data = await api( 'get', url( `/api/hdental/assistant/analytics?from=${from}&to=${todayIso()}` ) );
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
