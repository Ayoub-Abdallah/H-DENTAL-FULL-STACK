<template>
    <div>
        <hd-page-header title="Stock" subtitle="État du stock, alertes de rupture, lots et dates de péremption.">
            <template #actions>
                <a :href="links.movements" class="hd-btn"><i class="las la-exchange-alt"></i> Mouvements</a>
                <a :href="links.adjust" class="hd-btn"><i class="las la-sliders-h"></i> Entrées / sorties</a>
                <a :href="links.purchase" class="hd-btn primary"><i class="las la-plus"></i> Commande fournisseur</a>
            </template>
        </hd-page-header>

        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Références suivies" :value="summary.references ?? '—'" icon="la-cubes" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Valeur du stock" :value="money( summary.value || 0 )" hint="au prix de revient" icon="la-coins" tone="indigo"></hd-stat-tile>
            <hd-stat-tile label="Stock faible" :value="summary.low ?? 0" icon="la-exclamation-triangle" tone="orange"></hd-stat-tile>
            <hd-stat-tile label="Critique / rupture" :value="( summary.critical || 0 ) + ( summary.out || 0 )" icon="la-times-circle" tone="red"></hd-stat-tile>
            <hd-stat-tile label="Lots à surveiller" :value="( summary.expiring_lots || 0 ) + ( summary.expired_lots || 0 )" :hint="( summary.expired_lots || 0 ) + ' périmé(s)'" icon="la-hourglass-half" tone="purple"></hd-stat-tile>
        </div>

        <div class="hd-tabs mb-5">
            <a :href="links.overview" :class="{ active: tab === 'overview' }">État du stock</a>
            <a :href="links.lots" :class="{ active: tab === 'lots' }">Lots & péremption</a>
            <a :href="links.alerts" :class="{ active: tab === 'alerts' }">Alertes <span v-if="summary.alerts" class="hd-badge red !py-0 !px-2 ml-1">{{ summary.alerts }}</span></a>
        </div>

        <hd-data-list v-if="tab === 'overview'" endpoint="/api/hdental/stock" :columns="stockColumns" :tabs="stockTabs" :per-page="20" :query="{ category_id: category, brand_id: brand }"
            search-placeholder="Produit, référence, code-barres…" empty-text="Aucun produit suivi en stock." empty-icon="la-box-open" @loaded="r => summary = r.summary || summary">
            <template #filters>
                <hd-select v-model="category" :options="[ { value: '', label: 'Toutes catégories' }, ...options.categories.map( c => ({ value: c.id, label: c.name }) ) ]" size="sm" :block="false" min-width="180px" icon="la-sitemap" aria-label="Catégorie"></hd-select>
                <hd-select v-model="brand" :options="[ { value: '', label: 'Toutes marques' }, ...options.brands.map( b => ({ value: b.id, label: b.name }) ) ]" size="sm" :block="false" min-width="160px" icon="la-tag" aria-label="Marque"></hd-select>
            </template>
            <template #cell-name="{ row }">
                <div class="flex items-center gap-3 min-w-[240px]">
                    <div class="hd-thumb"><img v-if="row.thumbnail" :src="row.thumbnail" alt="" /><i v-else class="las la-tooth"></i></div>
                    <div class="min-w-0"><a :href="links.product( row.product_id )" class="hd-cell-main hover:text-[#0f5ffd]">{{ row.name }}</a><div class="hd-cell-sub">Réf. {{ row.sku || '—' }}<template v-if="row.brand"> · {{ row.brand }}</template></div></div>
                </div>
            </template>
            <template #cell-quantity="{ row }"><span class="font-semibold">{{ number( row.quantity, 3 ) }}</span> <span class="hd-muted text-xs">{{ row.unit }}</span></template>
            <template #cell-threshold="{ row }">{{ number( row.threshold ) }}</template>
            <template #cell-level="{ row }"><div class="hd-progress w-32"><span :class="css( row.status )" :style="{ width: Math.max( 4, row.ratio * 100 ) + '%' }"></span></div></template>
            <template #cell-cost="{ row }">{{ money( row.cost ) }}</template>
            <template #cell-sale_price="{ row }">{{ money( row.sale_price ) }}</template>
            <template #cell-value="{ row }"><span class="font-semibold">{{ money( row.value ) }}</span></template>
            <template #cell-status="{ row }"><hd-badge type="stock" :value="row.status"></hd-badge></template>
        </hd-data-list>

        <hd-data-list v-if="tab === 'lots'" endpoint="/api/hdental/stock/lots" :columns="lotColumns" :tabs="lotTabs" tab-param="expiry" :per-page="20" :query="{ in_stock: inStockOnly ? 1 : '' }"
            search-placeholder="Produit, référence ou n° de lot…" empty-text="Aucun lot enregistré. Les lots sont créés lors des réceptions fournisseurs." empty-icon="la-layer-group">
            <template #filters>
                <label class="flex items-center gap-2 text-sm hd-navy"><input type="checkbox" class="w-4 h-4 accent-[#0f5ffd]" v-model="inStockOnly" /> En stock uniquement</label>
            </template>
            <template #cell-name="{ row }"><div class="font-semibold">{{ row.name }}</div><div class="text-xs hd-muted">Réf. {{ row.sku || '—' }}<template v-if="row.brand"> · {{ row.brand }}</template></div></template>
            <template #cell-lot_number="{ row }"><span class="font-mono text-[13px]">{{ row.lot_number || '—' }}</span></template>
            <template #cell-expiration_date="{ row }">
                <div>{{ date( row.expiration_date ) }}</div>
                <div v-if="row.days_left !== null" class="text-xs" :class="row.days_left < 0 ? 'text-[#dc2626]' : ( row.expiry_status === 'soon' ? 'text-[#f0600a]' : 'hd-muted' )">{{ row.days_left < 0 ? 'Périmé depuis ' + Math.abs( row.days_left ) + ' j' : 'dans ' + row.days_left + ' j' }}</div>
            </template>
            <template #cell-received="{ row }">{{ number( row.received ) }} <span class="text-xs hd-muted">{{ row.unit }}</span></template>
            <template #cell-remaining="{ row }"><span class="font-semibold">{{ number( row.remaining ) }}</span></template>
            <template #cell-unit_cost="{ row }">{{ money( row.unit_cost ) }}</template>
            <template #cell-expiry_status="{ row }"><span class="hd-badge" :class="expiry( row.expiry_status ).color">{{ expiry( row.expiry_status ).label }}</span></template>
            <template #cell-origin="{ row }"><div class="text-sm">{{ row.provider || '—' }}</div><div class="text-xs hd-muted">{{ row.reception_code || date( row.received_at ) }}</div></template>
        </hd-data-list>

        <template v-if="tab === 'alerts'">
            <div v-if="! alerts" class="py-16"><hd-spinner :size="30"></hd-spinner></div>
            <div v-else class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-3 flex items-center gap-2"><i class="las la-exclamation-triangle text-2xl text-[#f0600a]"></i> Produits à réapprovisionner</h2>
                    <div v-if="alerts.products.length === 0" class="hd-empty"><i class="las la-check-circle"></i>Aucun produit sous le seuil minimum.</div>
                    <div v-for="item of alerts.products" :key="item.unit_quantity_id" class="flex items-center gap-4 py-3 border-b border-[#eef2fb] last:border-0">
                        <div class="hd-thumb !w-11 !h-11 !rounded-xl !text-xl"><i class="las la-tooth"></i></div>
                        <div class="flex-auto min-w-0"><div class="font-semibold truncate">{{ item.name }}</div><div class="text-xs hd-muted">Stock {{ number( item.quantity ) }} {{ item.unit }} · seuil {{ number( item.threshold ) }}</div></div>
                        <hd-badge type="stock" :value="item.status"></hd-badge>
                    </div>
                    <a v-if="alerts.products.length" :href="links.purchase" class="hd-btn primary w-full mt-4"><i class="las la-shopping-cart"></i> Créer une commande fournisseur</a>
                </div>
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-3 flex items-center gap-2"><i class="las la-hourglass-half text-2xl text-[#6d4cff]"></i> Lots périmés ou proches de la péremption</h2>
                    <div v-if="alerts.lots.length === 0" class="hd-empty"><i class="las la-check-circle"></i>Aucun lot en stock proche de la péremption.</div>
                    <div v-for="lot of alerts.lots" :key="lot.id" class="flex items-center gap-4 py-3 border-b border-[#eef2fb] last:border-0">
                        <div class="flex-auto min-w-0"><div class="font-semibold truncate">{{ lot.name }}</div><div class="text-xs hd-muted">Lot {{ lot.lot_number || '—' }} · {{ number( lot.remaining ) }} {{ lot.unit }} restant(s)</div></div>
                        <div class="text-right"><div class="text-sm font-semibold">{{ date( lot.expiration_date ) }}</div><span class="hd-badge" :class="expiry( lot.expiry_status ).color">{{ expiry( lot.expiry_status ).label }}</span></div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdDataList from './components/HdDataList.vue';
import HdBadge from './components/HdBadge.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdSpinner from './components/HdSpinner.vue';
import { api, url, money, number, date, notifyError } from './shared';

export default {
    name: 'hd-stock-overview',
    components: { HdSelect, HdPageHeader, HdDataList, HdBadge, HdStatTile, HdSpinner },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            tab: this.props.tab || 'overview',
            summary: {} as any,
            alerts: null as any,
            options: { categories: [], brands: [] } as any,
            category: '',
            brand: '',
            inStockOnly: true,
            links: {
                overview: url( '/dashboard/stock' ),
                lots: url( '/dashboard/stock/lots' ),
                alerts: url( '/dashboard/stock/alertes' ),
                movements: url( '/dashboard/products/stock-flow-records' ),
                adjust: url( '/dashboard/products/stock-adjustment' ),
                purchase: url( '/dashboard/achats/nouvelle' ),
                product: ( id: number ) => url( `/dashboard/produits/${id}/modifier` ),
            },
            stockColumns: [
                { key: 'name', label: 'Produit' },
                { key: 'category', label: 'Catégorie' },
                { key: 'quantity', label: 'Stock', align: 'right' },
                { key: 'threshold', label: 'Seuil min.', align: 'right' },
                { key: 'level', label: 'Niveau' },
                { key: 'cost', label: 'Prix d\'achat', align: 'right' },
                { key: 'sale_price', label: 'Prix de vente', align: 'right' },
                { key: 'value', label: 'Valeur', align: 'right' },
                { key: 'status', label: 'État' },
            ],
            stockTabs: [
                { value: '', label: 'Tous' },
                { value: 'alert', label: 'À réapprovisionner' },
                { value: 'low', label: 'Faible' },
                { value: 'critical', label: 'Critique' },
                { value: 'out', label: 'Rupture' },
                { value: 'ok', label: 'OK' },
            ],
            lotColumns: [
                { key: 'name', label: 'Produit' },
                { key: 'lot_number', label: 'N° de lot' },
                { key: 'expiration_date', label: 'Péremption' },
                { key: 'received', label: 'Reçu', align: 'right' },
                { key: 'remaining', label: 'Restant (est.)', align: 'right' },
                { key: 'unit_cost', label: 'Coût u.', align: 'right' },
                { key: 'expiry_status', label: 'État' },
                { key: 'origin', label: 'Origine' },
            ],
            lotTabs: [
                { value: '', label: 'Tous' },
                { value: 'soon', label: 'Péremption proche' },
                { value: 'expired', label: 'Périmés' },
                { value: 'ok', label: 'Valides' },
            ],
        };
    },
    async mounted() {
        try {
            this.options = await api( 'get', url( '/api/hdental/catalog/options' ) );
            if ( this.tab !== 'overview' ) {
                const alerts = await api( 'get', url( '/api/hdental/stock/alerts' ) );
                this.summary = alerts.summary;
                this.alerts = alerts;
            }
        } catch ( error ) {
            notifyError( error );
        }
    },
    methods: {
        money, number, date,
        css( status: string ) {
            return { ok: 'ok', low: 'low', critical: 'critical', out: 'critical' }[ status ];
        },
        expiry( status: string ) {
            return { expired: { label: 'Périmé', color: 'red' }, soon: { label: 'Bientôt périmé', color: 'orange' }, ok: { label: 'Valide', color: 'green' }, none: { label: 'Sans date', color: 'gray' } }[ status ] || { label: status, color: 'gray' };
        },
    },
};
</script>
