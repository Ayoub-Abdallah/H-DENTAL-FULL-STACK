<template>
    <div>
        <hd-page-header title="Catalogue en ligne" subtitle="Choisissez les produits affichés sur la boutique : nom, prix, stock, catégorie et photos viennent du POS et sont mis à jour automatiquement." :breadcrumb="[ { label: 'Boutique en ligne', url: url( '/dashboard/boutique/commandes' ) }, { label: 'Catalogue en ligne' } ]">
            <template #actions>
                <button type="button" class="hd-btn" :disabled="loading" @click="reload"><i class="las la-redo-alt" :class="{ 'animate-spin': loading }"></i> Actualiser</button>
                <template v-if="tab === 'catalog'">
                    <a v-if="shopUrl" :href="shopUrl" target="_blank" rel="noopener" class="hd-btn"><i class="las la-external-link-alt"></i> Voir la boutique</a>
                    <button type="button" class="hd-btn primary" :disabled="pushing || ! connected" @click="push"><hd-spinner v-if="pushing" :size="16"></hd-spinner><i v-else class="las la-cloud-upload-alt"></i> Envoyer maintenant</button>
                </template>
                <template v-else-if="tab === 'matches'">
                    <button v-if="suggestionsCount" type="button" class="hd-btn" @click="acceptSuggestions"><i class="las la-magic"></i> Accepter {{ suggestionsCount }} suggestion(s)</button>
                    <button type="button" class="hd-btn primary" :disabled="saving || ! dirtyCount" @click="saveLinks"><i class="las la-save"></i> Enregistrer<span v-if="dirtyCount"> ({{ dirtyCount }})</span></button>
                </template>
                <template v-else>
                    <button type="button" class="hd-btn" :disabled="translatingCategories" @click="translateCategories"><hd-spinner v-if="translatingCategories" :size="16"></hd-spinner><i v-else class="las la-magic"></i> Traduire avec l'IA</button>
                    <button type="button" class="hd-btn primary" :disabled="savingCategories" @click="saveCategories"><i class="las la-save"></i> Enregistrer</button>
                </template>
            </template>
        </hd-page-header>

        <div class="hd-segment mb-5">
            <button type="button" :class="{ active: tab === 'catalog' }" @click="tab = 'catalog'"><i class="las la-store"></i> Produits</button>
            <button type="button" :class="{ active: tab === 'categories' }" @click="tab = 'categories'"><i class="las la-sitemap"></i> Catégories</button>
            <button type="button" :class="{ active: tab === 'matches' }" @click="openMatches"><i class="las la-link"></i> Correspondances</button>
        </div>

        <div v-if="! loading && ! connected" class="hd-card p-5 mb-5 flex flex-wrap items-center gap-4 border-l-4 !border-l-[#f59e0b]">
            <span class="hd-stat-icon hd-tone-orange shrink-0"><i class="las la-plug"></i></span>
            <div class="min-w-0 flex-auto">
                <p class="font-semibold hd-navy">La boutique n'est pas connectée</p>
                <p class="text-[13px] hd-muted">Vous pouvez déjà choisir les produits : ils seront envoyés dès que la connexion sera configurée.</p>
            </div>
            <a :href="url( '/dashboard/boutique/connexion' )" class="hd-btn primary"><i class="las la-plug"></i> Connecter la boutique</a>
        </div>

        <!-- Catalogue -->
        <template v-if="tab === 'catalog'">
            <div class="hd-stat-grid mb-5">
                <hd-stat-tile label="Publiés sur la boutique" :value="String( publishedCount )" :hint="rows.length + ' produits au POS'" icon="la-globe" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="À jour en ligne" :value="String( counts.online )" :hint="lastPushAt ? 'Dernier envoi ' + relativeTime( lastPushAt ) : 'Aucun envoi pour l\'instant'" icon="la-check-circle" tone="green"></hd-stat-tile>
                <hd-stat-tile label="En attente d'envoi" :value="String( counts.pending )" hint="Envoyés à la prochaine synchronisation (chaque minute)" icon="la-clock" :tone="counts.pending ? 'orange' : 'gray'"></hd-stat-tile>
                <hd-stat-tile label="Erreurs" :value="String( counts.error )" :hint="counts.error ? 'Voir le détail sur la ligne' : 'Aucune erreur'" icon="la-exclamation-triangle" :tone="counts.error ? 'red' : 'gray'"></hd-stat-tile>
            </div>

            <div v-if="lastError" class="hd-card p-4 mb-5 flex items-start gap-3 border-l-4 !border-l-[#ef4444]">
                <i class="las la-exclamation-triangle text-[22px] text-[#ef4444] shrink-0"></i>
                <div class="text-[13.5px]"><span class="font-semibold hd-navy">Dernier envoi refusé :</span> {{ lastError }}</div>
            </div>

            <div class="hd-card overflow-hidden">
                <div class="flex flex-wrap items-center gap-3 px-5 py-4">
                    <div class="hd-segment">
                        <button v-for="item of filters" :key="item.value" type="button" :class="{ active: filter === item.value }" @click="filter = item.value">{{ item.label }}<span class="hd-count">{{ item.count }}</span></button>
                    </div>
                    <div class="flex items-center gap-2 ml-auto w-full sm:w-auto">
                        <div class="hd-input-group w-full sm:w-72">
                            <i class="las la-search"></i>
                            <input v-model="search" class="hd-input sm w-full" type="search" placeholder="Nom, référence ou catégorie…" aria-label="Rechercher" />
                        </div>
                        <hd-action-menu :items="menuItems" label="Plus d'actions sur le catalogue"></hd-action-menu>
                    </div>
                </div>

                <div v-if="selected.length" class="flex flex-wrap items-center gap-3 px-5 py-3 bg-[#f5f8ff] border-y border-[#e6ecfa]">
                    <span class="text-[13.5px] font-semibold hd-navy">{{ selected.length }} produit(s) sélectionné(s)</span>
                    <button type="button" class="hd-btn sm primary" :disabled="publishing" @click="publish( selected, true )"><i class="las la-globe"></i> Publier</button>
                    <button type="button" class="hd-btn sm" :disabled="publishing" @click="publish( selected, false )"><i class="las la-eye-slash"></i> Retirer de la boutique</button>
                    <button type="button" class="hd-btn sm ghost ml-auto" @click="selected = []">Annuler la sélection</button>
                </div>

                <div class="hd-table-wrap relative min-h-[180px]">
                    <table class="hd-table">
                        <thead>
                            <tr>
                                <th class="w-10"><input type="checkbox" class="w-4 h-4 accent-[#0f5ffd]" :checked="allVisibleSelected" :indeterminate.prop="selected.length > 0 && ! allVisibleSelected" aria-label="Tout sélectionner" @change="toggleAll"></th>
                                <th>Produit</th>
                                <th class="num">Prix en ligne</th>
                                <th class="num">Stock</th>
                                <th>État en ligne</th>
                                <th class="text-center">Sur la boutique</th>
                                <th class="w-12"></th>
                            </tr>
                        </thead>
                        <tbody v-if="loading && ! rows.length">
                            <tr v-for="n in 6" :key="n"><td v-for="c in 7" :key="c"><div class="hd-skeleton h-4 w-3/4"></div></td></tr>
                        </tbody>
                        <tbody v-else>
                            <tr v-for="row of visible" :key="row.id" :class="{ 'bg-[#fbfcff]': selected.includes( row.id ) }">
                                <td><input type="checkbox" class="w-4 h-4 accent-[#0f5ffd]" :value="row.id" v-model="selected" :aria-label="'Sélectionner ' + row.name"></td>
                                <td>
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="w-11 h-11 shrink-0 rounded-xl border border-[#e6ecfa] bg-[#f6f8fd] overflow-hidden grid place-items-center">
                                            <img v-if="row.image" :src="row.image" alt="" class="w-full h-full object-cover" loading="lazy" />
                                            <i v-else class="las la-image text-[20px] text-[#b6c2dc]"></i>
                                        </span>
                                        <div class="min-w-0">
                                            <div class="hd-cell-main flex items-center gap-2 flex-wrap">
                                                <span class="truncate max-w-[320px]">{{ row.name }}</span>
                                                <span v-if="row.featured" class="hd-badge sm blue"><i class="las la-star"></i> Vedette</span>
                                                <span v-if="row.badge" class="hd-badge sm purple">{{ badgeLabel( row.badge ) }}</span>
                                                <span v-if="! row.available" class="hd-badge sm gray">Retiré de la vente</span>
                                            </div>
                                            <div class="hd-cell-sub">Réf. {{ row.web_sku }}<span v-if="row.category"> · {{ row.category }}</span><span v-if="row.published && ! row.translated" class="text-[#e0590a]"> · Sans traduction</span></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="num">
                                    <div v-if="row.needs_retail" class="text-[#e0590a] font-semibold text-[13px]" title="Le prix de détail sera demandé à la publication">À définir</div>
                                    <div v-else class="font-semibold">{{ money( row.price ) }}</div>
                                    <div class="hd-cell-sub">Gros {{ money( row.wholesale_price ) }}</div>
                                </td>
                                <td class="num"><span :class="{ 'text-[#e0590a] font-semibold': row.stock <= 0 }">{{ number( row.stock ) }}</span></td>
                                <td>
                                    <span class="hd-badge sm" :class="stateOf( row ).color" :title="row.push_error || ''"><i :class="stateOf( row ).icon"></i> {{ stateOf( row ).label }}</span>
                                    <div v-if="row.push_error" class="text-[11.5px] text-[#dc2626] mt-1 max-w-[260px] truncate" :title="row.push_error">{{ row.push_error }}</div>
                                    <div v-else-if="row.pushed_at && row.state === 'online'" class="text-[11.5px] hd-muted mt-1">{{ relativeTime( row.pushed_at ) }}</div>
                                </td>
                                <td>
                                    <div class="flex justify-center"><span class="hd-switch" :class="{ on: row.published, 'opacity-50 pointer-events-none': row.busy }" role="switch" :aria-checked="row.published" :aria-label="'Publier ' + row.name" tabindex="0" @click.prevent="toggle( row )" @keydown.space.prevent="toggle( row )"></span></div>
                                </td>
                                <td><a :href="url( `/dashboard/produits/${row.id}/modifier` )" class="hd-btn xs ghost" title="Modifier la fiche (textes en ligne, photos…)"><i class="las la-pen"></i></a></td>
                            </tr>
                        </tbody>
                    </table>
                    <div v-if="! loading && visible.length === 0" class="hd-empty">
                        <i class="las la-box-open"></i>
                        <span class="hd-empty-title">{{ rows.length ? 'Aucun produit dans cette vue.' : 'Aucun produit au POS.' }}</span>
                    </div>
                </div>
            </div>
            <p class="hd-help mt-3">Les changements de prix, de nom, de catégorie ou de photos partent à la prochaine synchronisation (chaque minute) ; le stock suit en continu. Les traductions arabe / anglais se règlent dans la fiche produit.</p>
        </template>

        <!-- Categories -->
        <template v-else-if="tab === 'categories'">
            <div class="hd-card overflow-hidden">
                <div class="px-5 py-4">
                    <p class="font-semibold hd-navy">Noms des catégories sur la boutique</p>
                    <p class="text-[13px] hd-muted">Les catégories du POS sont créées automatiquement en ligne. Ajoutez leur nom en arabe et en anglais (sinon le français est affiché).</p>
                </div>
                <div class="hd-table-wrap">
                    <table class="hd-table">
                        <thead><tr><th>Catégorie (français)</th><th>Arabe</th><th>Anglais</th><th class="num">Produits publiés</th></tr></thead>
                        <tbody>
                            <tr v-for="category of categories" :key="category.id">
                                <td class="font-semibold hd-navy">{{ category.name }}</td>
                                <td><input v-model="category.ar" dir="rtl" class="hd-input sm w-full" :aria-label="'Nom arabe de ' + category.name" /></td>
                                <td><input v-model="category.en" class="hd-input sm w-full" :aria-label="'Nom anglais de ' + category.name" /></td>
                                <td class="num">{{ publishedIn( category.name ) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div v-if="! loading && ! categories.length" class="hd-empty"><i class="las la-sitemap"></i><span class="hd-empty-title">Aucune catégorie.</span></div>
                </div>
            </div>
        </template>

        <!-- Matches with existing shop products -->
        <template v-else>
            <div v-if="matchError" class="hd-card p-8 text-center">
                <i class="las la-plug text-[42px] text-[#94a3b8]"></i>
                <p class="font-semibold hd-navy mt-2">Impossible de lire le catalogue de la boutique</p>
                <p class="text-[13.5px] hd-muted mt-1">{{ matchError }}</p>
                <a :href="url( '/dashboard/boutique/connexion' )" class="hd-btn primary mt-4 inline-flex"><i class="las la-plug"></i> Vérifier la connexion</a>
            </div>
            <template v-else>
                <p class="hd-help mb-4">Pour les produits déjà présents sur la boutique avant le POS : associez-les au produit du POS correspondant. Leur stock et leur prix suivent alors le POS, et vous pouvez ensuite les publier depuis l'onglet « Produits ».</p>
                <div class="hd-card overflow-hidden">
                    <div class="flex flex-wrap items-center gap-3 px-5 py-4">
                        <div class="hd-segment">
                            <button v-for="item of matchTabs" :key="item.value" type="button" :class="{ active: matchFilter === item.value }" @click="matchFilter = item.value">{{ item.label }}<span class="hd-count">{{ item.count }}</span></button>
                        </div>
                        <div class="hd-input-group ml-auto w-full sm:w-72">
                            <i class="las la-search"></i>
                            <input v-model="matchSearch" class="hd-input sm w-full" type="search" placeholder="Nom ou référence…" aria-label="Rechercher" />
                        </div>
                    </div>
                    <div class="hd-table-wrap relative min-h-[180px]">
                        <table class="hd-table">
                            <thead>
                                <tr><th>Produit de la boutique</th><th class="num">Prix site</th><th class="num">Stock site</th><th class="min-w-[320px]">Produit du POS</th><th class="num">Stock POS</th></tr>
                            </thead>
                            <tbody v-if="matchLoading && ! matchRows.length">
                                <tr v-for="n in 6" :key="n"><td v-for="c in 5" :key="c"><div class="hd-skeleton h-4 w-3/4"></div></td></tr>
                            </tbody>
                            <tbody v-else>
                                <tr v-for="row of visibleMatches" :key="row.web_sku" :class="{ 'bg-[#fbfcff]': row.dirty }">
                                    <td>
                                        <div class="hd-cell-main flex items-center gap-2">{{ row.web_name }}<span v-if="! row.web_active" class="hd-badge sm gray">Masqué</span><span v-if="row.web_pos_managed" class="hd-badge sm blue">Publié par le POS</span></div>
                                        <div class="hd-cell-sub">Réf. site {{ row.web_sku }}</div>
                                    </td>
                                    <td class="num">{{ money( row.web_price ) }}</td>
                                    <td class="num">{{ number( row.web_stock ) }}</td>
                                    <td>
                                        <div v-if="row.product_id" class="flex items-center gap-2 min-w-0">
                                            <span class="hd-stat-icon hd-tone-green !w-8 !h-8 !text-[15px] shrink-0"><i class="las la-link"></i></span>
                                            <div class="min-w-0 flex-auto">
                                                <div class="text-[13.5px] font-semibold truncate">{{ row.product_name }}</div>
                                                <div class="text-[12px] hd-muted">Réf. {{ row.product_sku || '—' }}</div>
                                            </div>
                                            <button type="button" class="hd-btn xs ghost" title="Dissocier" @click="unlink( row )"><i class="las la-times"></i></button>
                                        </div>
                                        <div v-else class="flex flex-col gap-2">
                                            <button v-if="row.suggestion" type="button" class="flex items-center gap-2 text-left rounded-lg border border-dashed border-[#bcd0ff] bg-[#f5f8ff] px-3 py-2 hover:bg-[#eaf1ff]" @click="link( row, row.suggestion )">
                                                <i class="las la-magic text-[#0f5ffd]"></i>
                                                <span class="min-w-0 flex-auto"><span class="block text-[13px] font-semibold truncate">{{ row.suggestion.name }}</span><span class="block text-[11.5px] hd-muted">Suggestion · Réf. {{ row.suggestion.sku || '—' }}</span></span>
                                                <span class="text-[12px] font-semibold text-[#0f5ffd] shrink-0">Associer</span>
                                            </button>
                                            <hd-product-picker placeholder="Chercher le produit du POS…" @selected="product => link( row, { id: product.product_id, name: product.name, sku: product.sku, stock: product.stock } )"></hd-product-picker>
                                        </div>
                                    </td>
                                    <td class="num">
                                        <template v-if="row.product_id">
                                            <span :class="row.product_stock !== null && row.product_stock !== row.web_stock ? 'text-[#e0590a] font-semibold' : ''">{{ row.product_stock === null ? '—' : number( row.product_stock ) }}</span>
                                        </template>
                                        <span v-else class="hd-muted">—</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                        <div v-if="! matchLoading && visibleMatches.length === 0" class="hd-empty">
                            <i class="las la-box-open"></i>
                            <span class="hd-empty-title">{{ matchRows.length ? 'Aucun produit dans cette vue.' : 'Aucun produit sur la boutique.' }}</span>
                        </div>
                    </div>
                </div>
            </template>
        </template>

        <hd-modal v-model="priceDialog.open" title="Prix de détail pour la boutique" subtitle="Le comptoir vend au prix de gros ; la boutique en ligne affiche le prix de détail." icon="la-tags" tone="blue" size="md">
            <p class="text-[14px] mb-3">Indiquez le prix affiché en ligne pour {{ priceDialog.rows.length > 1 ? 'ces produits' : 'ce produit' }}. Il est enregistré sur la fiche produit et servira aux prochaines publications.</p>
            <table class="hd-table">
                <thead><tr><th>Produit</th><th class="num">Prix de gros</th><th class="num w-[150px]">Prix de détail *</th></tr></thead>
                <tbody>
                    <tr v-for="row of priceDialog.rows" :key="row.id">
                        <td><div class="font-semibold">{{ row.name }}</div><div class="hd-cell-sub">Réf. {{ row.web_sku }}</div></td>
                        <td class="num">{{ money( row.wholesale_price ) }}</td>
                        <td class="num"><div class="hd-input-group"><input type="number" min="0" step="any" class="hd-input sm text-right" v-model.number="priceDialog.prices[ row.id ]" :aria-label="'Prix de détail de ' + row.name" /><span class="hd-input-suffix">DA</span></div></td>
                    </tr>
                </tbody>
            </table>
            <p class="hd-help mt-3">Pour vendre en ligne au même prix qu'au comptoir, saisissez le prix de gros.</p>
            <template #footer>
                <button type="button" class="hd-btn" @click="priceDialog.open = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="publishing || priceDialog.rows.some( row => ! ( Number( priceDialog.prices[ row.id ] ) > 0 ) )" @click="confirmPrices"><i class="las la-globe"></i> Enregistrer et publier</button>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdProductPicker from './components/HdProductPicker.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdActionMenu from './components/HdActionMenu.vue';
import HdModal from './components/HdModal.vue';
import { api, url, money, number, relativeTime, notifyError, notifySuccess, errorMessage, confirmAction, status, webListingStates, webBadges } from './shared';

export default {
    name: 'hd-webshop-products',
    components: { HdPageHeader, HdStatTile, HdProductPicker, HdSpinner, HdActionMenu, HdModal },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            tab: 'catalog',
            loading: true,
            rows: [] as any[],
            categories: [] as any[],
            connected: true,
            shopUrl: '',
            lastPushAt: null as string | null,
            lastError: '',
            filter: 'all',
            search: '',
            selected: [] as number[],
            pushing: false,
            publishing: false,
            priceDialog: { open: false, ids: [] as number[], rows: [] as any[], prices: {} as Record<number, number | null> },
            savingCategories: false,
            translatingCategories: false,
            matchRows: [] as any[],
            matchLoaded: false,
            matchLoading: false,
            matchError: '',
            matchFilter: 'all',
            matchSearch: '',
            saving: false,
        };
    },
    computed: {
        publishedCount() {
            return this.rows.filter( row => row.published ).length;
        },
        counts() {
            const counts = { online: 0, pending: 0, error: 0, off: 0 };
            this.rows.forEach( row => counts[ row.state ] = ( counts[ row.state ] || 0 ) + 1 );
            return counts;
        },
        filters() {
            return [
                { value: 'all', label: 'Tous', count: this.rows.length },
                { value: 'published', label: 'Publiés', count: this.publishedCount },
                { value: 'off', label: 'Hors ligne', count: this.rows.length - this.publishedCount },
                { value: 'attention', label: 'À vérifier', count: this.counts.pending + this.counts.error },
            ];
        },
        visible() {
            const term = this.search.trim().toLowerCase();
            return this.rows.filter( row => {
                if ( this.filter === 'published' && ! row.published ) {
                    return false;
                }
                if ( this.filter === 'off' && row.published ) {
                    return false;
                }
                if ( this.filter === 'attention' && ! [ 'pending', 'error' ].includes( row.state ) ) {
                    return false;
                }
                return ! term || [ row.name, row.sku, row.web_sku, row.category, row.brand ].some( value => String( value || '' ).toLowerCase().includes( term ) );
            });
        },
        allVisibleSelected() {
            return this.visible.length > 0 && this.visible.every( row => this.selected.includes( row.id ) );
        },
        menuItems() {
            return [
                { label: 'Publier tous les produits en vente', icon: 'la-globe', action: () => this.onMenu( 'publish-all' ) },
                { label: 'Masquer en ligne ce qui ne vient pas du POS', icon: 'la-eye-slash', action: () => this.onMenu( 'hide-others' ) },
                { label: 'Supprimer définitivement ce qui ne vient pas du POS', icon: 'la-trash', tone: 'danger', action: () => this.onMenu( 'purge-others' ) },
            ];
        },
        linkedCount() {
            return this.matchRows.filter( row => row.product_id ).length;
        },
        suggestionsCount() {
            return this.matchRows.filter( row => ! row.product_id && row.suggestion ).length;
        },
        dirtyCount() {
            return this.matchRows.filter( row => row.dirty ).length;
        },
        matchTabs() {
            return [
                { value: 'all', label: 'Tous', count: this.matchRows.length },
                { value: 'unlinked', label: 'À associer', count: this.matchRows.length - this.linkedCount },
                { value: 'linked', label: 'Associés', count: this.linkedCount },
            ];
        },
        visibleMatches() {
            const term = this.matchSearch.trim().toLowerCase();
            return this.matchRows.filter( row => {
                if ( this.matchFilter === 'linked' && ! row.product_id ) {
                    return false;
                }
                if ( this.matchFilter === 'unlinked' && row.product_id ) {
                    return false;
                }
                return ! term || [ row.web_name, row.web_sku, row.product_name, row.product_sku ].some( value => String( value || '' ).toLowerCase().includes( term ) );
            });
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        url, money, number, relativeTime,
        stateOf( row: any ) {
            return status( webListingStates, row.state );
        },
        badgeLabel( value: string ) {
            return webBadges.find( badge => badge.value === value )?.label || value;
        },
        publishedIn( categoryName: string ) {
            return this.rows.filter( row => row.published && row.category === categoryName ).length;
        },
        async load() {
            this.loading = true;
            try {
                const data = await api( 'get', url( '/api/hdental/webshop/catalog' ) );
                this.rows = data.rows.map( row => ({ ...row, busy: false }) );
                this.categories = data.categories;
                this.connected = data.connected;
                this.shopUrl = data.shop_url;
                this.lastPushAt = data.last_push_at;
                this.lastError = data.last_error || '';
                this.selected = this.selected.filter( id => this.rows.some( row => row.id === id ) );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        reload() {
            this.load();
            if ( this.tab === 'matches' ) {
                this.loadMatches();
            }
        },
        toggleAll() {
            if ( this.allVisibleSelected ) {
                const visibleIds = this.visible.map( row => row.id );
                this.selected = this.selected.filter( id => ! visibleIds.includes( id ) );
            } else {
                this.selected = [ ...new Set( [ ...this.selected, ...this.visible.map( row => row.id ) ] ) ];
            }
        },
        async toggle( row: any ) {
            row.busy = true;
            await this.publish( [ row.id ], ! row.published );
            row.busy = false;
        },
        async publish( ids: number[], published: boolean, prices: Record<number, number> | null = null ) {
            /**
             * Products without an online price: ask for it before publishing.
             */
            const missing = published && ! prices ? this.rows.filter( row => ids.includes( row.id ) && row.needs_retail ) : [];
            if ( missing.length ) {
                this.priceDialog = { open: true, ids, rows: missing, prices: Object.fromEntries( missing.map( row => [ row.id, null ] ) ) };
                return;
            }
            this.publishing = true;
            try {
                const result = await api( 'post', url( '/api/hdental/webshop/catalog/publish' ), { ids, published, prices: prices || undefined } );
                result.data?.sync?.error ? notifyError( { message: result.message } ) : notifySuccess( result.message );
                this.selected = [];
                await this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.publishing = false;
            }
        },
        async confirmPrices() {
            const prices = Object.fromEntries( Object.entries( this.priceDialog.prices ).map( ( [ id, price ] ) => [ id, Number( price ) ] ) );
            this.priceDialog.open = false;
            await this.publish( this.priceDialog.ids, true, prices );
        },
        async push() {
            this.pushing = true;
            try {
                const result = await api( 'post', url( '/api/hdental/webshop/catalog/push' ) );
                notifySuccess( result.message );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.pushing = false;
                this.load();
            }
        },
        async onMenu( value: string ) {
            if ( value === 'publish-all' ) {
                const ids = this.rows.filter( row => row.available && ! row.published ).map( row => row.id );
                if ( ! ids.length ) {
                    notifySuccess( 'Tous les produits en vente sont déjà publiés.' );
                    return;
                }
                if ( await confirmAction( 'Publier le catalogue', `Publier ${ids.length} produit(s) en vente sur la boutique ?`, { confirmLabel: 'Publier' } ) ) {
                    await this.publish( ids, true );
                }
            }
            if ( value === 'hide-others' ) {
                if ( ! await confirmAction( 'Masquer le reste du catalogue', 'Les produits de la boutique qui ne sont pas publiés depuis le POS (catalogue de démonstration, anciens articles) seront masqués, ainsi que les catégories et marques restées vides. Ils ne sont pas supprimés : vous pourrez les réafficher depuis l\'administration du site.', { confirmLabel: 'Masquer', tone: 'danger' } ) ) {
                    return;
                }
                try {
                    const result = await api( 'post', url( '/api/hdental/webshop/catalog/hide-others' ) );
                    notifySuccess( result.message );
                    this.load();
                } catch ( error ) {
                    notifyError( error );
                }
            }
            if ( value === 'purge-others' ) {
                if ( ! await confirmAction( 'Supprimer le catalogue de démonstration', 'Tous les produits de la boutique qui ne sont pas envoyés par le POS (catalogue de démonstration, anciens articles) seront supprimés définitivement, avec leurs photos, avis et favoris, ainsi que les catégories et marques restées vides. Les produits du POS et l\'historique des commandes sont conservés. Cette action est irréversible.', { confirmLabel: 'Supprimer définitivement', tone: 'danger' } ) ) {
                    return;
                }
                try {
                    const result = await api( 'post', url( '/api/hdental/webshop/catalog/purge-others' ) );
                    notifySuccess( result.message );
                    this.load();
                } catch ( error ) {
                    notifyError( error );
                }
            }
        },
        async saveCategories() {
            this.savingCategories = true;
            try {
                const result = await api( 'post', url( '/api/hdental/webshop/catalog/categories' ), { categories: this.categories.map( c => ({ id: c.id, ar: c.ar, en: c.en }) ) } );
                this.categories = result.data.categories;
                result.data?.sync?.error ? notifyError( { message: result.message } ) : notifySuccess( result.message );
                this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.savingCategories = false;
            }
        },
        async translateCategories() {
            this.translatingCategories = true;
            try {
                const result = await api( 'post', url( '/api/hdental/webshop/catalog/categories/translate' ) );
                this.categories = result.data.categories;
                notifySuccess( result.message );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.translatingCategories = false;
            }
        },
        openMatches() {
            this.tab = 'matches';
            if ( ! this.matchLoaded ) {
                this.loadMatches();
            }
        },
        async loadMatches() {
            this.matchLoading = true;
            this.matchError = '';
            try {
                const response = await api( 'get', url( '/api/hdental/webshop/matches' ) );
                this.matchRows = response.data.map( row => ({ ...row, dirty: false }) );
                this.matchLoaded = true;
            } catch ( error ) {
                this.matchError = errorMessage( error, 'La boutique ne répond pas.' );
            } finally {
                this.matchLoading = false;
            }
        },
        link( row: any, product: any ) {
            this.matchRows.forEach( other => {
                if ( other !== row && other.product_id === product.id ) {
                    other.product_id = null;
                    other.product_name = null;
                    other.product_sku = null;
                    other.dirty = true;
                }
            });
            row.product_id = product.id;
            row.product_name = product.name;
            row.product_sku = product.sku;
            row.product_stock = product.stock ?? row.product_stock;
            row.dirty = true;
        },
        unlink( row: any ) {
            row.product_id = null;
            row.product_name = null;
            row.product_sku = null;
            row.product_stock = null;
            row.dirty = true;
        },
        acceptSuggestions() {
            this.matchRows.filter( row => ! row.product_id && row.suggestion ).forEach( row => this.link( row, row.suggestion ) );
        },
        async saveLinks() {
            this.saving = true;
            try {
                const links = this.matchRows.filter( row => row.dirty ).map( row => ({ web_sku: row.web_sku, product_id: row.product_id }) );
                const result = await api( 'post', url( '/api/hdental/webshop/links' ), { links } );
                notifySuccess( result.message );
                await Promise.all( [ this.loadMatches(), this.load() ] );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
