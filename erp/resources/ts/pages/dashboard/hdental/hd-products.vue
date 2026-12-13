<template>
    <div>
        <hd-page-header title="Produits" subtitle="Catalogue dentaire : références, prix de vente, stock et photos.">
            <template #actions>
                <a :href="url( '/dashboard/produits/etiquettes' )" class="hd-btn"><i class="las la-barcode"></i> Étiquettes</a>
                <a :href="url( '/dashboard/produits/categories' )" class="hd-btn"><i class="las la-sitemap"></i> Catégories</a>
                <a :href="url( '/dashboard/parametres/import?type=products' )" class="hd-btn"><i class="las la-file-excel"></i> Importer (Excel)</a>
                <a :href="url( '/dashboard/produits/nouveau' )" class="hd-btn primary"><i class="las la-plus"></i> Nouveau produit</a>
            </template>
        </hd-page-header>

        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Références en vente" :value="number( counts.available )" :hint="counts.unavailable ? counts.unavailable + ' retirée(s) de la vente' : 'Toutes disponibles'" icon="la-box" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Stock faible" :value="number( stockCounts.low )" hint="Sous le seuil minimum" icon="la-exclamation-triangle" tone="orange" :href="url( '/dashboard/stock/alertes' )"></hd-stat-tile>
            <hd-stat-tile label="En rupture" :value="number( stockCounts.out )" hint="À réapprovisionner" icon="la-times-circle" tone="red" :href="url( '/dashboard/stock/alertes' )"></hd-stat-tile>
            <hd-stat-tile label="Catégories" :value="number( categories.length )" hint="Familles de produits" icon="la-sitemap" tone="indigo" :href="url( '/dashboard/produits/categories' )"></hd-stat-tile>
        </div>

        <hd-data-list
            ref="list"
            endpoint="/api/hdental/products"
            :columns="columns"
            :tabs="tabs"
            tab-param="status"
            :query="query"
            :row-url="row => url( '/dashboard/produits/' + row.id + '/modifier' )"
            search-placeholder="Nom, référence, code-barres…"
            empty-text="Aucun produit ne correspond."
            empty-icon="la-box-open"
            selectable
            v-model:selected="selected"
            @loaded="onLoaded">
            <template #bulk>
                <button type="button" class="hd-btn sm" :disabled="bulkBusy" @click="bulk( 'activate' )"><i class="las la-eye"></i> Mettre en vente</button>
                <button type="button" class="hd-btn sm" :disabled="bulkBusy" @click="bulk( 'deactivate' )"><i class="las la-eye-slash"></i> Retirer de la vente</button>
                <hd-select v-model="bulkCategory" :options="categoryOptions.filter( option => option.value )" size="sm" placeholder="Changer de catégorie…" :block="false" min-width="190px" icon="la-sitemap" @update:model-value="value => value && bulk( 'category' )"></hd-select>
                <a :href="labelsUrl" class="hd-btn sm"><i class="las la-barcode"></i> Étiquettes</a>
                <button type="button" class="hd-btn sm danger" :disabled="bulkBusy" @click="bulk( 'delete' )"><i class="las la-trash-alt"></i> Supprimer</button>
            </template>
            <template #filters>
                <hd-select v-model="category" :options="categoryOptions" size="sm" placeholder="Toutes catégories" :block="false" min-width="180px" icon="la-sitemap"></hd-select>
                <hd-select v-model="brand" :options="brandOptions" size="sm" placeholder="Toutes marques" :block="false" min-width="160px" icon="la-tag"></hd-select>
                <hd-select v-model="stock" :options="stockOptions" size="sm" placeholder="Tout le stock" :block="false" min-width="150px" icon="la-boxes"></hd-select>
            </template>
            <template #cell-name="{ row }">
                <div class="flex items-center gap-3 min-w-[240px]">
                    <span class="hd-thumb"><img v-if="row.thumbnail" :src="row.thumbnail" alt="" loading="lazy" /><i v-else class="las la-tooth"></i></span>
                    <div class="min-w-0">
                        <div class="hd-cell-main">{{ row.name }}</div>
                        <div class="hd-cell-sub">Réf. {{ row.sku || '—' }}<template v-if="row.barcode"> · {{ row.barcode }}</template></div>
                    </div>
                </div>
            </template>
            <template #cell-category="{ row }">
                <div class="text-[13.5px]">{{ row.category || '—' }}</div>
                <div class="hd-cell-sub">{{ row.brand || 'Sans marque' }}</div>
            </template>
            <template #cell-sale_price="{ row }">
                <div class="font-semibold">{{ money( row.sale_price ) }}</div>
                <div v-if="row.retail_price && Math.abs( row.retail_price - row.sale_price ) > 0.005" class="text-xs hd-muted" title="Prix de détail (boutique en ligne)">Détail {{ money( row.retail_price ) }}</div>
                <div class="hd-cell-sub">Achat {{ money( row.cost ) }}</div>
            </template>
            <template #cell-stock="{ row }">
                <template v-if="row.stock_management">
                    <div class="font-semibold hd-num">{{ number( row.stock, 2 ) }} <span class="hd-muted font-normal text-[12px]">{{ row.unit }}</span></div>
                    <div class="text-[12px] mt-0.5"><hd-badge type="stock" :value="row.stock_status" dot></hd-badge></div>
                </template>
                <span v-else class="hd-badge gray">Sans suivi</span>
            </template>
            <template #cell-status="{ row }">
                <span class="hd-badge" :class="row.status === 'available' ? 'green' : 'gray'">{{ row.status === 'available' ? 'En vente' : 'Retiré' }}</span>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <a :href="url( '/dashboard/produits/' + row.id + '/modifier' )" class="hd-btn sm"><i class="las la-pen"></i> Modifier</a>
                    <hd-action-menu :items="actionsFor( row )"></hd-action-menu>
                </div>
            </template>
        </hd-data-list>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdDataList from './components/HdDataList.vue';
import HdSelect from './components/HdSelect.vue';
import HdBadge from './components/HdBadge.vue';
import HdActionMenu from './components/HdActionMenu.vue';
import { api, url, money, number, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-products',
    components: { HdPageHeader, HdStatTile, HdDataList, HdSelect, HdBadge, HdActionMenu },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            category: null as number | null,
            brand: null as number | null,
            stock: null as string | null,
            categories: [] as any[],
            brands: [] as any[],
            selected: [] as number[],
            bulkCategory: null as number | null,
            bulkBusy: false,
            counts: { all: 0, available: 0, unavailable: 0 },
            stockCounts: { low: 0, out: 0 },
            columns: [
                { key: 'name', label: 'Produit' },
                { key: 'category', label: 'Catégorie · marque' },
                { key: 'sale_price', label: 'Prix de gros', align: 'right' },
                { key: 'stock', label: 'Stock', align: 'right' },
                { key: 'status', label: 'Statut' },
                { key: 'actions', label: '', align: 'right' },
            ],
            stockOptions: [
                { value: null, label: 'Tout le stock' },
                { value: 'ok', label: 'Stock OK' },
                { value: 'low', label: 'Stock faible' },
                { value: 'out', label: 'En rupture' },
            ],
        };
    },
    computed: {
        tabs() {
            return [
                { value: '', label: 'Tous', count: this.counts.all },
                { value: 'available', label: 'En vente', count: this.counts.available },
                { value: 'unavailable', label: 'Retirés', count: this.counts.unavailable },
            ];
        },
        query() {
            return { category_id: this.category, brand_id: this.brand, stock: this.stock };
        },
        categoryOptions() {
            return [ { value: null, label: 'Toutes catégories' }, ...this.categories.map( c => ({ value: c.id, label: c.name }) ) ];
        },
        labelsUrl(): string {
            return url( `/dashboard/produits/etiquettes?produits=${this.selected.join( ',' )}` );
        },
        brandOptions() {
            return [ { value: null, label: 'Toutes marques' }, ...this.brands.map( b => ({ value: b.id, label: b.name }) ) ];
        },
    },
    async mounted() {
        try {
            const [ options, stock ] = await Promise.all( [
                api( 'get', url( '/api/hdental/products/options' ) ),
                api( 'get', url( '/api/hdental/stock?per_page=1' ) ).catch( () => null ),
            ] );
            this.categories = options.categories;
            this.brands = options.brands;
            if ( stock?.summary ) {
                this.stockCounts = { low: ( stock.summary.low || 0 ) + ( stock.summary.critical || 0 ), out: stock.summary.out || 0 };
            }
        } catch ( error ) {
            notifyError( error );
        }
    },
    methods: {
        url, money, number,
        onLoaded( response ) {
            if ( response.counts ) {
                this.counts = response.counts;
            }
        },
        reload() {
            ( this.$refs.list as any )?.load();
        },
        /**
         * Same action on every selected product.
         */
        async bulk( action: string ) {
            const count = this.selected.length;
            if ( ! count ) {
                return;
            }
            const category = this.categories.find( c => c.id === this.bulkCategory );
            const questions = {
                activate: [ 'Mettre en vente', `Mettre en vente ${count} produit(s) ?`, 'Mettre en vente', undefined ],
                deactivate: [ 'Retirer de la vente', `Retirer ${count} produit(s) de la vente ?`, 'Retirer', undefined ],
                category: [ 'Changer de catégorie', `Déplacer ${count} produit(s) dans « ${category?.name || ''} » ?`, 'Déplacer', undefined ],
                delete: [ 'Supprimer les produits', `Supprimer ${count} produit(s) ? Ceux qui ont déjà été vendus ou achetés sont seulement retirés de la vente pour garder l'historique.`, 'Supprimer', 'danger' ],
            }[ action ];
            if ( ! await confirmAction( questions[ 0 ], questions[ 1 ], { confirmLabel: questions[ 2 ], tone: questions[ 3 ] } ) ) {
                this.bulkCategory = null;
                return;
            }
            this.bulkBusy = true;
            try {
                const result = await api( 'post', url( '/api/hdental/products/bulk' ), { ids: this.selected, action, category_id: this.bulkCategory } );
                notifySuccess( result.message );
                this.selected = [];
                this.reload();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.bulkBusy = false;
                this.bulkCategory = null;
            }
        },
        actionsFor( row ) {
            return [
                { label: 'Imprimer les étiquettes', icon: 'la-barcode', href: url( `/dashboard/produits/etiquettes?produits=${row.id}` ) },
                { label: 'Historique du stock', icon: 'la-history', href: url( `/dashboard/stock/mouvements/${row.id}` ) },
                { label: row.status === 'available' ? 'Retirer de la vente' : 'Remettre en vente', icon: row.status === 'available' ? 'la-eye-slash' : 'la-eye', action: () => this.toggle( row ) },
                { divider: true },
                { label: 'Supprimer', icon: 'la-trash-alt', tone: 'danger', action: () => this.remove( row ) },
            ];
        },
        async toggle( row ) {
            try {
                const result = await api( 'post', url( `/api/hdental/products/${row.id}/status` ) );
                notifySuccess( result.message );
                this.reload();
            } catch ( error ) {
                notifyError( error );
            }
        },
        async remove( row ) {
            if ( ! await confirmAction( 'Supprimer le produit', `Supprimer « ${row.name} » ? S'il a déjà été vendu ou acheté, il sera seulement retiré de la vente pour garder l'historique.`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'delete', url( `/api/hdental/products/${row.id}` ) );
                notifySuccess( result.message );
                this.reload();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
