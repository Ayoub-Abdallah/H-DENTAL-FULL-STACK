<template>
    <div>
        <hd-page-header :title="isEdit ? ( form.name || 'Modifier le produit' ) : 'Nouveau produit'" :subtitle="isEdit ? 'Modifiez la fiche, les prix, les unités ou les photos.' : 'Créez une fiche produit complète en une seule page.'"
            :breadcrumb="[ { label: 'Produits', url: url( '/dashboard/produits' ) }, { label: isEdit ? 'Modifier' : 'Nouveau' } ]">
            <template #badge>
                <span v-if="isEdit" class="hd-badge" :class="form.status === 'available' ? 'green' : 'gray'">{{ form.status === 'available' ? 'En vente' : 'Retiré de la vente' }}</span>
            </template>
            <template #actions>
                <a :href="url( '/dashboard/produits' )" class="hd-btn">Annuler</a>
                <button v-if="! isEdit" type="button" class="hd-btn" :disabled="saving" @click="save( true )"><i class="las la-plus"></i> Enregistrer et nouveau</button>
                <button type="button" class="hd-btn primary" :disabled="saving" @click="save( false )"><hd-spinner v-if="saving" :size="16"></hd-spinner><i v-else class="las la-check"></i> Enregistrer</button>
            </template>
        </hd-page-header>

        <div v-if="loading" class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_380px] gap-5">
            <div class="hd-card p-6 flex flex-col gap-4"><div class="hd-skeleton h-10"></div><div class="hd-skeleton h-10"></div><div class="hd-skeleton h-32"></div></div>
            <div class="hd-card p-6"><div class="hd-skeleton h-40"></div></div>
        </div>

        <div v-else class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_380px] gap-5 items-start">
            <div class="flex flex-col gap-5 min-w-0">
                <!-- General -->
                <section class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-id-card"></i> Informations générales</h2></div>
                    <div class="hd-card-body !pt-0 flex flex-col gap-4">
                        <div>
                            <label class="hd-label" for="p_name">Nom du produit <span class="hd-required">*</span></label>
                            <input id="p_name" ref="name" class="hd-input lg" :class="{ invalid: errors.name }" v-model="form.name" placeholder="Ex. Composite universel A2 — seringue 4 g" />
                            <p v-if="errors.name" class="hd-error">{{ errors.name }}</p>
                        </div>
                        <div class="hd-form-grid cols-2">
                            <div>
                                <label class="hd-label" for="p_sku">Référence (SKU)</label>
                                <div class="flex gap-2">
                                    <input id="p_sku" class="hd-input" :class="{ invalid: errors.sku }" v-model="form.sku" placeholder="Ex. HD-0131" />
                                    <button type="button" class="hd-btn icon shrink-0" title="Générer une référence" @click="generateSku"><i class="las la-magic"></i></button>
                                </div>
                                <p v-if="errors.sku" class="hd-error">{{ errors.sku }}</p>
                                <p v-else class="hd-help">Laissez vide pour une référence automatique.</p>
                            </div>
                            <div>
                                <label class="hd-label" for="p_barcode">Code-barres</label>
                                <div class="flex gap-2">
                                    <input id="p_barcode" class="hd-input" :class="{ invalid: errors.barcode }" v-model="form.barcode" placeholder="Scannez ou saisissez" />
                                    <button type="button" class="hd-btn icon shrink-0" title="Générer un code EAN-13" @click="generateBarcode"><i class="las la-barcode"></i></button>
                                </div>
                                <p v-if="errors.barcode" class="hd-error">{{ errors.barcode }}</p>
                                <p v-else class="hd-help">Placez le curseur ici et scannez l'emballage.</p>
                            </div>
                        </div>
                        <div v-if="form.barcode" class="flex items-center gap-4 rounded-2xl border border-[#e6ecfa] bg-white px-4 py-3">
                            <img :src="barcodeUrl" alt="Aperçu du code-barres" class="h-12 max-w-[240px] object-contain" @error="barcodeError = true" @load="barcodeError = false" />
                            <div class="min-w-0">
                                <div class="font-semibold hd-num">{{ form.barcode }}</div>
                                <div class="text-[12px] hd-muted">{{ barcodeError ? 'Code non valide pour ce format' : 'Aperçu de l\'étiquette' }}</div>
                            </div>
                            <div class="ml-auto w-40"><hd-select v-model="form.barcode_type" :options="barcodeTypes" size="sm" aria-label="Format du code-barres"></hd-select></div>
                        </div>
                        <div>
                            <label class="hd-label" for="p_desc">Description</label>
                            <textarea id="p_desc" class="hd-textarea" v-model="form.description" rows="3" placeholder="Composition, conditionnement, indications…"></textarea>
                        </div>
                    </div>
                </section>

                <!-- Units & prices -->
                <section class="hd-card">
                    <div class="hd-card-head">
                        <div>
                            <h2 class="hd-card-title"><i class="las la-tags"></i> Prix & unités de vente</h2>
                            <p class="hd-card-subtitle">Prix TTC. Le prix de gros est utilisé au comptoir (caisse, devis, BL, factures), le prix de détail sur la boutique en ligne.</p>
                        </div>
                        <div class="w-56"><hd-select v-model="form.unit_group_id" :options="groupOptions" size="sm" icon="la-layer-group" aria-label="Groupe d'unités" @change="onGroupChange"></hd-select></div>
                    </div>
                    <div class="hd-table-wrap">
                        <table class="hd-table">
                            <thead>
                                <tr>
                                    <th style="min-width: 150px">Unité</th>
                                    <th class="num" style="min-width: 128px" title="Prix utilisé à la caisse, sur les devis, BL et factures">Prix de gros *</th>
                                    <th class="num" style="min-width: 128px" title="Prix affiché sur la boutique en ligne">Prix de détail</th>
                                    <th class="num" style="min-width: 128px">Prix d'achat</th>
                                    <th class="num">Marge</th>
                                    <th class="num" style="min-width: 96px">Seuil</th>
                                    <th v-if="isEdit" class="num">Stock</th>
                                    <th class="shrink"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="( unit, index ) of form.units" :key="index">
                                    <td><hd-select v-model="unit.unit_id" :options="unitOptions( unit )" size="sm" placeholder="Choisir" :invalid="!! errors[ 'units.' + index ]"></hd-select></td>
                                    <td><div class="hd-input-group"><input type="number" min="0" step="any" class="hd-input sm text-right font-semibold" v-model.number="unit.wholesale_price" aria-label="Prix de gros (comptoir)" /><span class="hd-input-suffix">DA</span></div></td>
                                    <td><div class="hd-input-group"><input type="number" min="0" step="any" class="hd-input sm text-right" :class="{ 'hd-input-warning': index === 0 && form.web.published && ! ( unit.retail_price > 0 ) }" v-model.number="unit.retail_price" :placeholder="unit.wholesale_price ? String( unit.wholesale_price ) : ''" aria-label="Prix de détail (boutique en ligne)" /><span class="hd-input-suffix">DA</span></div></td>
                                    <td><div class="hd-input-group"><input type="number" min="0" step="any" class="hd-input sm text-right" v-model.number="unit.cost" aria-label="Prix d'achat" /><span class="hd-input-suffix">DA</span></div></td>
                                    <td class="num"><span :class="margin( unit ) < 0 ? 'text-[#dc2626]' : 'text-[#0e9f6e]'" class="font-semibold">{{ unit.wholesale_price > 0 ? number( margin( unit ), 1 ) + ' %' : '—' }}</span></td>
                                    <td><input type="number" min="0" step="any" class="hd-input sm text-right" v-model.number="unit.low_quantity" aria-label="Seuil d'alerte" /></td>
                                    <td v-if="isEdit" class="num"><span class="hd-num">{{ number( unit.stock || 0, 2 ) }}</span></td>
                                    <td class="shrink"><button type="button" class="hd-btn icon sm ghost danger" :disabled="form.units.length === 1 || ( unit.stock > 0 )" :title="unit.stock > 0 ? 'Unité avec du stock' : 'Retirer'" @click="form.units.splice( index, 1 )"><i class="las la-times"></i></button></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-5 py-3 border-t border-[#eef2fb] flex flex-wrap items-center justify-between gap-2">
                        <button type="button" class="hd-btn sm soft" :disabled="form.units.length >= groupUnits.length" @click="addUnit"><i class="las la-plus"></i> Ajouter une unité</button>
                        <p v-if="errors.units" class="hd-error !mt-0">{{ errors.units }}</p>
                    </div>
                </section>
            </div>

            <div class="flex flex-col gap-5 min-w-0">
                <!-- Photos -->
                <section class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-image"></i> Photos</h2></div>
                    <div class="hd-card-body !pt-0">
                        <hd-image-uploader v-model="form.images"></hd-image-uploader>
                    </div>
                </section>

                <!-- Online shop -->
                <section class="hd-card">
                    <div class="hd-card-head">
                        <div class="flex items-center justify-between gap-3 w-full">
                            <h2 class="hd-card-title"><i class="las la-globe"></i> Boutique en ligne</h2>
                            <span class="hd-badge sm" :class="onlineState.color"><i :class="onlineState.icon"></i> {{ onlineState.label }}</span>
                        </div>
                    </div>
                    <div class="hd-card-body !pt-0 flex flex-col gap-4">
                        <label class="flex items-center justify-between gap-4 cursor-pointer select-none">
                            <span>
                                <span class="block text-[13.5px] font-semibold hd-navy">Afficher sur la boutique</span>
                                <span class="block text-[12px] hd-muted">Nom, prix, stock, catégorie et photos sont envoyés au site.</span>
                            </span>
                            <span class="hd-switch" :class="{ on: form.web.published }" role="switch" :aria-checked="form.web.published" tabindex="0" @click.prevent="form.web.published = ! form.web.published" @keydown.space.prevent="form.web.published = ! form.web.published"></span>
                        </label>
                        <template v-if="form.web.published">
                            <label class="flex items-center justify-between gap-4 cursor-pointer select-none">
                                <span>
                                    <span class="block text-[13.5px] font-semibold hd-navy">Mettre en avant</span>
                                    <span class="block text-[12px] hd-muted">Affiché dans « Produits vedettes » sur l'accueil.</span>
                                </span>
                                <span class="hd-switch" :class="{ on: form.web.featured }" role="switch" :aria-checked="form.web.featured" tabindex="0" @click.prevent="form.web.featured = ! form.web.featured" @keydown.space.prevent="form.web.featured = ! form.web.featured"></span>
                            </label>
                            <div class="hd-form-grid cols-2">
                                <div>
                                    <label class="hd-label">Badge</label>
                                    <hd-select v-model="form.web.badge" :options="webBadges" placeholder="Aucun badge" clearable clear-label="Aucun badge"></hd-select>
                                </div>
                                <div>
                                    <label class="hd-label" for="p_compare">Prix barré <span class="hd-muted font-normal">(DA)</span></label>
                                    <input id="p_compare" type="number" min="0" step="any" class="hd-input" v-model.number="form.web.compare_at_price" placeholder="Ancien prix" />
                                </div>
                            </div>
                            <div>
                                <label class="hd-label" for="p_short">Résumé en ligne</label>
                                <textarea id="p_short" class="hd-textarea" rows="2" maxlength="400" v-model="form.web.short_fr" placeholder="Une phrase affichée sous le nom du produit"></textarea>
                            </div>
                            <details class="rounded-2xl border border-[#e6ecfa] bg-[#fbfcff] px-4 py-3" :open="translationsOpen">
                                <summary class="cursor-pointer select-none text-[13.5px] font-semibold hd-navy flex items-center gap-2">
                                    <i class="las la-language text-[18px] text-[#0f5ffd]"></i> Arabe et anglais
                                    <span class="hd-badge sm ml-auto" :class="form.web.name_ar && form.web.name_en ? 'green' : 'gray'">{{ form.web.name_ar && form.web.name_en ? 'Traduit' : 'Français par défaut' }}</span>
                                </summary>
                                <div class="flex flex-col gap-3 pt-3">
                                    <button type="button" class="hd-btn sm self-start" :disabled="translating || ! form.name.trim()" @click="translate">
                                        <hd-spinner v-if="translating" :size="14"></hd-spinner><i v-else class="las la-magic"></i> Traduire avec l'IA
                                    </button>
                                    <div>
                                        <label class="hd-label" for="p_name_ar">Nom en arabe</label>
                                        <input id="p_name_ar" dir="rtl" class="hd-input" v-model="form.web.name_ar" />
                                    </div>
                                    <div>
                                        <label class="hd-label" for="p_name_en">Nom en anglais</label>
                                        <input id="p_name_en" class="hd-input" v-model="form.web.name_en" />
                                    </div>
                                    <div>
                                        <label class="hd-label" for="p_short_ar">Résumé en arabe</label>
                                        <textarea id="p_short_ar" dir="rtl" class="hd-textarea" rows="2" maxlength="400" v-model="form.web.short_ar"></textarea>
                                    </div>
                                    <div>
                                        <label class="hd-label" for="p_short_en">Résumé en anglais</label>
                                        <textarea id="p_short_en" class="hd-textarea" rows="2" maxlength="400" v-model="form.web.short_en"></textarea>
                                    </div>
                                    <div>
                                        <label class="hd-label" for="p_desc_ar">Description en arabe</label>
                                        <textarea id="p_desc_ar" dir="rtl" class="hd-textarea" rows="3" v-model="form.web.description_ar"></textarea>
                                    </div>
                                    <div>
                                        <label class="hd-label" for="p_desc_en">Description en anglais</label>
                                        <textarea id="p_desc_en" class="hd-textarea" rows="3" v-model="form.web.description_en"></textarea>
                                    </div>
                                    <p class="hd-help">Laissés vides, le nom et la description en français sont affichés.</p>
                                </div>
                            </details>
                        </template>
                        <p v-if="form.web.push_error" class="hd-error"><i class="las la-exclamation-triangle"></i> {{ form.web.push_error }}</p>
                        <a v-if="form.web.url && form.web.state === 'online'" :href="form.web.url" target="_blank" rel="noopener" class="hd-link"><i class="las la-external-link-alt"></i> Voir sur la boutique</a>
                        <p v-if="! form.web.shop_connected" class="hd-help">La boutique n'est pas encore connectée : la fiche sera envoyée dès la connexion (<a :href="url( '/dashboard/boutique/connexion' )" class="hd-link">Boutique en ligne › Connexion</a>).</p>
                    </div>
                </section>

                <!-- Organisation -->
                <section class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-sitemap"></i> Classement</h2></div>
                    <div class="hd-card-body !pt-0 flex flex-col gap-4">
                        <div>
                            <label class="hd-label">Catégorie <span class="hd-required">*</span></label>
                            <hd-select v-model="form.category_id" :options="categoryOptions" placeholder="Choisir une catégorie" :invalid="!! errors.category_id"></hd-select>
                            <p v-if="errors.category_id" class="hd-error">{{ errors.category_id }}</p>
                        </div>
                        <div>
                            <label class="hd-label">Marque</label>
                            <hd-select v-model="form.brand_id" :options="brandOptions" placeholder="Sans marque" clearable clear-label="Sans marque"></hd-select>
                        </div>
                        <label class="flex items-center justify-between gap-4 cursor-pointer select-none">
                            <span>
                                <span class="block text-[13.5px] font-semibold hd-navy">Disponible à la vente</span>
                                <span class="block text-[12px] hd-muted">Visible au point de vente et dans les devis.</span>
                            </span>
                            <span class="hd-switch" :class="{ on: form.status === 'available' }" role="switch" :aria-checked="form.status === 'available'" tabindex="0" @click.prevent="form.status = form.status === 'available' ? 'unavailable' : 'available'" @keydown.space.prevent="form.status = form.status === 'available' ? 'unavailable' : 'available'"></span>
                        </label>
                    </div>
                </section>

                <!-- Stock -->
                <section class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-boxes"></i> Stock & péremption</h2></div>
                    <div class="hd-card-body !pt-0 flex flex-col gap-4">
                        <label class="flex items-center justify-between gap-4 cursor-pointer select-none">
                            <span>
                                <span class="block text-[13.5px] font-semibold hd-navy">Suivre le stock</span>
                                <span class="block text-[12px] hd-muted">Désactivez pour un service ou un article non stocké.</span>
                            </span>
                            <span class="hd-switch" :class="{ on: form.stock_management }" role="switch" :aria-checked="form.stock_management" tabindex="0" @click.prevent="form.stock_management = ! form.stock_management" @keydown.space.prevent="form.stock_management = ! form.stock_management"></span>
                        </label>
                        <label class="flex items-center justify-between gap-4 cursor-pointer select-none">
                            <span>
                                <span class="block text-[13.5px] font-semibold hd-navy">Produit périssable</span>
                                <span class="block text-[12px] hd-muted">Lots et dates de péremption saisis à la réception.</span>
                            </span>
                            <span class="hd-switch" :class="{ on: form.expires }" role="switch" :aria-checked="form.expires" tabindex="0" @click.prevent="form.expires = ! form.expires" @keydown.space.prevent="form.expires = ! form.expires"></span>
                        </label>
                        <div v-if="form.expires">
                            <label class="hd-label">À la date de péremption</label>
                            <hd-select v-model="form.on_expiration" :options="expirationOptions"></hd-select>
                        </div>
                        <div v-if="! isEdit && form.stock_management">
                            <label class="hd-label" for="p_opening">Stock initial <span class="hd-muted font-normal">(en {{ mainUnitName }}, facultatif)</span></label>
                            <input id="p_opening" type="number" min="0" step="any" class="hd-input" v-model.number="form.opening_stock" placeholder="0" />
                            <p class="hd-help">Pour un stock existant. Les achats suivants passent par « Achats » → réception.</p>
                        </div>
                        <div v-if="isEdit" class="hd-panel flex items-center justify-between gap-3">
                            <span class="text-[13px] hd-muted">Stock actuel</span>
                            <span class="font-semibold hd-num">{{ number( totalStock, 2 ) }} {{ mainUnitName }}</span>
                        </div>
                        <a v-if="isEdit" :href="url( '/dashboard/stock/mouvements/' + props.id )" class="hd-link"><i class="las la-history"></i> Historique des mouvements</a>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdImageUploader from './components/HdImageUploader.vue';
import { api, url, number, notifyError, notifySuccess, errorMessage, webListingStates, webBadges, status } from './shared';

const blankWeb = () => ({
    published: false,
    featured: false,
    badge: null as string | null,
    compare_at_price: null as number | null,
    name_ar: '',
    name_en: '',
    short_fr: '',
    short_ar: '',
    short_en: '',
    description_ar: '',
    description_en: '',
    state: 'off',
    push_error: null as string | null,
    url: null as string | null,
    shop_connected: true,
});

const blankForm = () => ({
    name: '',
    sku: '',
    barcode: '',
    barcode_type: 'code128',
    category_id: null as number | null,
    brand_id: null as number | null,
    description: '',
    status: 'available',
    stock_management: true,
    expires: false,
    on_expiration: 'prevent_sales',
    unit_group_id: null as number | null,
    units: [] as any[],
    images: [] as any[],
    opening_stock: null as number | null,
    web: blankWeb(),
});

export default {
    name: 'hd-product-editor',
    components: { HdPageHeader, HdSelect, HdSpinner, HdImageUploader },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            loading: true,
            saving: false,
            translating: false,
            translationsOpen: false,
            webBadges,
            options: { categories: [], brands: [], unit_groups: [], default_unit_group: null } as any,
            form: blankForm(),
            errors: {} as Record<string, string>,
            barcodeError: false,
            barcodeTypes: [
                { value: 'code128', label: 'Code 128' },
                { value: 'ean13', label: 'EAN-13' },
                { value: 'ean8', label: 'EAN-8' },
                { value: 'code39', label: 'Code 39' },
                { value: 'upca', label: 'UPC-A' },
            ],
            expirationOptions: [
                { value: 'prevent_sales', label: 'Bloquer la vente' },
                { value: 'allow_sales', label: 'Autoriser la vente' },
            ],
        };
    },
    computed: {
        isEdit() {
            return !! this.props.id;
        },
        onlineState() {
            const key = ! this.form.web.published && this.form.web.state !== 'pending' ? 'off' : this.form.web.state;
            return status( webListingStates, key );
        },
        categoryOptions() {
            return this.options.categories.map( c => ({ value: c.id, label: c.name }) );
        },
        brandOptions() {
            return this.options.brands.map( b => ({ value: b.id, label: b.name }) );
        },
        groupOptions() {
            return this.options.unit_groups.map( g => ({ value: g.id, label: g.name, hint: g.units.length + ' unités' }) );
        },
        groupUnits() {
            return this.options.unit_groups.find( g => g.id === this.form.unit_group_id )?.units || [];
        },
        mainUnitName() {
            const first = this.form.units[ 0 ];
            return this.groupUnits.find( u => u.id === first?.unit_id )?.name || 'unités';
        },
        totalStock() {
            return this.form.units.reduce( ( sum, unit ) => sum + Number( unit.stock || 0 ), 0 );
        },
        barcodeUrl() {
            return url( `/api/hdental/barcode/${encodeURIComponent( this.form.barcode )}?type=${this.form.barcode_type}` );
        },
    },
    async mounted() {
        document.addEventListener( 'keydown', this.onKeydown );
        try {
            this.options = await api( 'get', url( '/api/hdental/products/options' ) );
            if ( this.isEdit ) {
                const product = await api( 'get', url( `/api/hdental/products/${this.props.id}` ) );
                this.form = { ...blankForm(), ...product, description: product.description || '', images: product.images || [], web: { ...blankWeb(), ...( product.web || {} ) } };
            } else {
                this.form.unit_group_id = this.options.default_unit_group;
                this.form.name = this.props.prefillName || '';
                this.addUnit();
            }
        } catch ( error ) {
            notifyError( error );
        } finally {
            this.loading = false;
            this.$nextTick( () => ( this.$refs.name as HTMLInputElement )?.focus() );
        }
    },
    unmounted() {
        document.removeEventListener( 'keydown', this.onKeydown );
    },
    methods: {
        url, number,
        onKeydown( event: KeyboardEvent ) {
            if ( ( event.ctrlKey || event.metaKey ) && event.key.toLowerCase() === 's' ) {
                event.preventDefault();
                this.save( false );
            }
        },
        unitOptions( current ) {
            const used = this.form.units.filter( unit => unit !== current ).map( unit => unit.unit_id );
            return this.groupUnits.map( unit => ({ value: unit.id, label: unit.name, disabled: used.includes( unit.id ) }) );
        },
        addUnit() {
            const used = this.form.units.map( unit => unit.unit_id );
            const next = this.groupUnits.find( unit => ! used.includes( unit.id ) );
            this.form.units.push( { unit_id: next?.id ?? null, wholesale_price: null, retail_price: null, cost: null, low_quantity: 10, stock: 0 } );
        },
        onGroupChange() {
            const ids = this.groupUnits.map( unit => unit.id );
            this.form.units = this.form.units.filter( unit => ids.includes( unit.unit_id ) );
            if ( this.form.units.length === 0 ) {
                this.addUnit();
            }
        },
        margin( unit ) {
            const sale = Number( unit.wholesale_price || 0 );
            return sale > 0 ? ( ( sale - Number( unit.cost || 0 ) ) / sale ) * 100 : 0;
        },
        async translate() {
            this.translating = true;
            try {
                const body = { name: this.form.name, short_fr: this.form.web.short_fr, description: this.form.description };
                const result = await api( 'post', url( this.isEdit ? `/api/hdental/webshop/catalog/${this.props.id}/translate` : '/api/hdental/webshop/catalog/translate' ), body );
                Object.entries( result.data.texts || {} ).forEach( ( [ key, value ]: any ) => {
                    if ( value ) {
                        this.form.web[ key ] = value;
                    }
                });
                this.translationsOpen = true;
                notifySuccess( result.message );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.translating = false;
            }
        },
        generateSku() {
            this.form.sku = 'HD-' + String( Date.now() ).slice( -6 );
        },
        generateBarcode() {
            const digits = '613' + String( Math.floor( Math.random() * 1e9 ) ).padStart( 9, '0' );
            const sum = digits.split( '' ).reduce( ( total, digit, index ) => total + Number( digit ) * ( index % 2 === 0 ? 1 : 3 ), 0 );
            this.form.barcode = digits + ( ( 10 - ( sum % 10 ) ) % 10 );
            this.form.barcode_type = 'ean13';
        },
        validate() {
            const errors: Record<string, string> = {};
            if ( ! this.form.name.trim() ) {
                errors.name = 'Le nom du produit est obligatoire.';
            }
            if ( ! this.form.category_id ) {
                errors.category_id = 'Choisissez une catégorie.';
            }
            if ( this.form.units.length === 0 || this.form.units.some( unit => ! unit.unit_id || unit.wholesale_price === null || unit.wholesale_price === '' ) ) {
                errors.units = 'Chaque unité doit avoir une unité et un prix de gros.';
                this.form.units.forEach( ( unit, index ) => {
                    if ( ! unit.unit_id ) {
                        errors[ 'units.' + index ] = 'Unité manquante';
                    }
                });
            }
            if ( this.form.web.published && this.form.units.length && ! ( Number( this.form.units[ 0 ].retail_price ) > 0 ) ) {
                errors.units = 'Indiquez le prix de détail : il est affiché sur la boutique en ligne.';
            }
            this.errors = errors;
            return Object.keys( errors ).length === 0;
        },
        async save( another: boolean ) {
            if ( this.saving ) {
                return;
            }
            if ( ! this.validate() ) {
                notifyError( { message: Object.values( this.errors )[ 0 ] } );
                return;
            }
            this.saving = true;
            const payload = {
                ...this.form,
                units: this.form.units.map( unit => ({ unit_id: unit.unit_id, wholesale_price: Number( unit.wholesale_price || 0 ), retail_price: Number( unit.retail_price || 0 ) || null, cost: Number( unit.cost || 0 ), low_quantity: Number( unit.low_quantity || 0 ) }) ),
                images: this.form.images.map( image => ({ url: image.url, featured: !! image.featured }) ),
                web: {
                    published: this.form.web.published,
                    featured: this.form.web.featured,
                    badge: this.form.web.badge,
                    compare_at_price: this.form.web.compare_at_price || null,
                    name_ar: this.form.web.name_ar,
                    name_en: this.form.web.name_en,
                    short_fr: this.form.web.short_fr,
                    short_ar: this.form.web.short_ar,
                    short_en: this.form.web.short_en,
                    description_ar: this.form.web.description_ar,
                    description_en: this.form.web.description_en,
                },
            };
            try {
                const result = this.isEdit
                    ? await api( 'put', url( `/api/hdental/products/${this.props.id}` ), payload )
                    : await api( 'post', url( '/api/hdental/products' ), payload );
                notifySuccess( result.message );
                if ( another ) {
                    const keep = { unit_group_id: this.form.unit_group_id, category_id: this.form.category_id, brand_id: this.form.brand_id, web: { ...blankWeb(), published: this.form.web.published, shop_connected: this.form.web.shop_connected } };
                    this.form = { ...blankForm(), ...keep };
                    this.addUnit();
                    this.$nextTick( () => ( this.$refs.name as HTMLInputElement )?.focus() );
                } else {
                    window.location.href = url( '/dashboard/produits' );
                }
            } catch ( error: any ) {
                const fieldErrors = error?.errors || error?.data?.errors;
                if ( fieldErrors ) {
                    this.errors = Object.fromEntries( Object.entries( fieldErrors ).map( ( [ key, value ]: any ) => [ key, Array.isArray( value ) ? value[ 0 ] : value ] ) );
                }
                notifyError( { message: errorMessage( error ) } );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
