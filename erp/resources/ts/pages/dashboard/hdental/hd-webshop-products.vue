<template>
    <div>
        <hd-page-header title="Produits en ligne" subtitle="Associez chaque produit de la boutique à son produit du POS : le stock et le prix du POS sont alors envoyés automatiquement au site." :breadcrumb="[ { label: 'Boutique en ligne', url: url( '/dashboard/boutique/commandes' ) }, { label: 'Produits en ligne' } ]">
            <template #actions>
                <button type="button" class="hd-btn" :disabled="loading" @click="load"><i class="las la-redo-alt" :class="{ 'animate-spin': loading }"></i> Actualiser</button>
                <button v-if="suggestionsCount" type="button" class="hd-btn" @click="acceptSuggestions"><i class="las la-magic"></i> Accepter {{ suggestionsCount }} suggestion(s)</button>
                <button type="button" class="hd-btn primary" :disabled="saving || ! dirtyCount" @click="save"><i class="las la-save"></i> Enregistrer<span v-if="dirtyCount"> ({{ dirtyCount }})</span></button>
            </template>
        </hd-page-header>

        <div v-if="error" class="hd-card p-8 text-center">
            <i class="las la-plug text-[42px] text-[#94a3b8]"></i>
            <p class="font-semibold hd-navy mt-2">Impossible de lire le catalogue de la boutique</p>
            <p class="text-[13.5px] hd-muted mt-1">{{ error }}</p>
            <a :href="url( '/dashboard/boutique/connexion' )" class="hd-btn primary mt-4 inline-flex"><i class="las la-plug"></i> Vérifier la connexion</a>
        </div>

        <template v-else>
            <div class="hd-stat-grid mb-5">
                <hd-stat-tile label="Produits sur la boutique" :value="String( rows.length )" hint="Catalogue en ligne" icon="la-globe" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="Associés au POS" :value="String( linkedCount )" hint="Stock et prix synchronisés" icon="la-link" tone="green"></hd-stat-tile>
                <hd-stat-tile label="À associer" :value="String( rows.length - linkedCount )" :hint="suggestionsCount ? suggestionsCount + ' suggestion(s) automatique(s)' : 'Aucune suggestion'" icon="la-unlink" :tone="rows.length - linkedCount ? 'orange' : 'gray'"></hd-stat-tile>
            </div>

            <div class="hd-card overflow-hidden">
                <div class="flex flex-wrap items-center gap-3 px-5 py-4">
                    <div class="hd-segment">
                        <button v-for="tab of tabs" :key="tab.value" type="button" :class="{ active: filter === tab.value }" @click="filter = tab.value">{{ tab.label }}<span class="hd-count">{{ tab.count }}</span></button>
                    </div>
                    <div class="hd-input-group ml-auto w-full sm:w-72">
                        <i class="las la-search"></i>
                        <input v-model="search" class="hd-input sm w-full" type="search" placeholder="Nom ou référence…" aria-label="Rechercher" />
                    </div>
                </div>
                <div class="hd-table-wrap relative min-h-[180px]">
                    <table class="hd-table">
                        <thead>
                            <tr><th>Produit de la boutique</th><th class="num">Prix site</th><th class="num">Stock site</th><th class="min-w-[320px]">Produit du POS</th><th class="num">Stock POS</th></tr>
                        </thead>
                        <tbody v-if="loading && ! rows.length">
                            <tr v-for="n in 6" :key="n"><td v-for="c in 5" :key="c"><div class="hd-skeleton h-4 w-3/4"></div></td></tr>
                        </tbody>
                        <tbody v-else>
                            <tr v-for="row of visible" :key="row.web_sku" :class="{ 'bg-[#fbfcff]': row.dirty }">
                                <td>
                                    <div class="hd-cell-main flex items-center gap-2">{{ row.web_name }}<span v-if="! row.web_active" class="hd-badge sm gray">Masqué</span></div>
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
                    <div v-if="! loading && visible.length === 0" class="hd-empty">
                        <i class="las la-box-open"></i>
                        <span class="hd-empty-title">{{ rows.length ? 'Aucun produit dans cette vue.' : 'Aucun produit sur la boutique.' }}</span>
                    </div>
                </div>
            </div>
            <p class="hd-help mt-3">Les écarts de stock (en orange) sont corrigés sur le site à la prochaine synchronisation, chaque minute.</p>
        </template>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdProductPicker from './components/HdProductPicker.vue';
import { api, url, money, number, notifyError, notifySuccess, errorMessage } from './shared';

export default {
    name: 'hd-webshop-products',
    components: { HdPageHeader, HdStatTile, HdProductPicker },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return { rows: [] as any[], loading: true, saving: false, error: '', filter: 'all', search: '' };
    },
    computed: {
        linkedCount() {
            return this.rows.filter( row => row.product_id ).length;
        },
        suggestionsCount() {
            return this.rows.filter( row => ! row.product_id && row.suggestion ).length;
        },
        dirtyCount() {
            return this.rows.filter( row => row.dirty ).length;
        },
        tabs() {
            return [
                { value: 'all', label: 'Tous', count: this.rows.length },
                { value: 'unlinked', label: 'À associer', count: this.rows.length - this.linkedCount },
                { value: 'linked', label: 'Associés', count: this.linkedCount },
            ];
        },
        visible() {
            const term = this.search.trim().toLowerCase();
            return this.rows.filter( row => {
                if ( this.filter === 'linked' && ! row.product_id ) {
                    return false;
                }
                if ( this.filter === 'unlinked' && row.product_id ) {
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
        url, money, number,
        async load() {
            this.loading = true;
            this.error = '';
            try {
                const response = await api( 'get', url( '/api/hdental/webshop/matches' ) );
                this.rows = response.data.map( row => ({ ...row, dirty: false }) );
            } catch ( error ) {
                this.error = errorMessage( error, 'La boutique ne répond pas.' );
            } finally {
                this.loading = false;
            }
        },
        link( row: any, product: any ) {
            this.rows.forEach( other => {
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
            this.rows.filter( row => ! row.product_id && row.suggestion ).forEach( row => this.link( row, row.suggestion ) );
        },
        async save() {
            this.saving = true;
            try {
                const links = this.rows.filter( row => row.dirty ).map( row => ({ web_sku: row.web_sku, product_id: row.product_id }) );
                const result = await api( 'post', url( '/api/hdental/webshop/links' ), { links } );
                notifySuccess( result.message );
                await this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
