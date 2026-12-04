<template>
    <div>
        <hd-page-header title="Étiquettes code-barres" subtitle="Choisissez les produits, le format d'étiquette, puis imprimez." :breadcrumb="[ { label: 'Produits', url: url( '/dashboard/produits' ) }, { label: 'Étiquettes' } ]">
            <template #actions>
                <span v-if="totalLabels" class="text-[13px] hd-muted">{{ totalLabels }} étiquette{{ totalLabels > 1 ? 's' : '' }}<template v-if="format.sheet"> · {{ pages }} page{{ pages > 1 ? 's' : '' }}</template></span>
                <button type="button" class="hd-btn primary" :disabled="totalLabels === 0" @click="print"><i class="las la-print"></i> Imprimer</button>
            </template>
        </hd-page-header>

        <div class="grid grid-cols-1 xl:grid-cols-[400px_minmax(0,1fr)] gap-5 items-start">
            <div class="flex flex-col gap-5 min-w-0">
                <section class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-box"></i> Produits</h2></div>
                    <div class="hd-card-body !pt-0 flex flex-col gap-3">
                        <div class="relative" ref="searchRoot">
                            <div class="hd-input-group">
                                <i class="las la-search"></i>
                                <input v-model="search" @input="debouncedSearch" @focus="searchOpen = results.length > 0" @keydown.enter.prevent="addFirst" @keydown.esc="searchOpen = false" class="hd-input" placeholder="Nom, référence ou code-barres…" aria-label="Rechercher un produit" autocomplete="off" />
                            </div>
                            <div v-if="searchOpen" class="hd-dropdown absolute left-0 right-0 top-full mt-2 z-40 max-h-72 overflow-y-auto hd-scroll">
                                <div v-if="searching" class="py-5 flex justify-center"><hd-spinner :size="22"></hd-spinner></div>
                                <template v-else>
                                    <div v-if="results.length === 0" class="px-4 py-4 text-[13px] hd-muted">Aucun produit trouvé.</div>
                                    <button v-for="product of results" :key="product.product_id" type="button" class="hd-dropdown-item w-full text-left" @click="addProduct( product )">
                                        <span class="hd-thumb sm"><img v-if="product.thumbnail" :src="product.thumbnail" alt="" /><i v-else class="las la-tooth"></i></span>
                                        <span class="flex-auto min-w-0">
                                            <span class="block text-[13.5px] font-semibold truncate">{{ product.name }}</span>
                                            <span class="block text-[12px] hd-muted truncate">{{ product.sku }} · {{ product.barcode || 'sans code-barres' }}</span>
                                        </span>
                                        <span class="text-[12.5px] font-semibold shrink-0">{{ money( product.sale_price ) }}</span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div v-if="items.length === 0" class="hd-empty !py-8"><i class="las la-barcode"></i><span class="hd-empty-title">Aucun produit</span><span>Recherchez un produit pour l'ajouter.</span></div>
                        <div v-else class="flex flex-col divide-y divide-[#eef2fb] -mx-1">
                            <div v-for="( item, index ) of items" :key="item.key" class="flex items-center gap-3 px-1 py-2.5">
                                <div class="min-w-0 flex-auto">
                                    <div class="text-[13.5px] font-semibold hd-navy truncate">{{ item.name }}</div>
                                    <div class="text-[12px] hd-muted truncate">
                                        <select v-if="item.units.length > 1" class="hd-pos-unit mr-1" :value="item.unit_quantity_id" @change="changeUnit( item, $event )" aria-label="Unité">
                                            <option v-for="unit of item.units" :key="unit.unit_quantity_id" :value="unit.unit_quantity_id">{{ unit.unit_name }}</option>
                                        </select>
                                        <span v-else>{{ item.unit_name }} · </span>{{ money( item.price ) }}
                                        <span v-if="! item.barcode" class="text-[#dc2626] font-semibold"> · sans code-barres</span>
                                    </div>
                                </div>
                                <div class="hd-stepper">
                                    <button type="button" @click="item.copies = Math.max( 1, item.copies - 1 )" aria-label="Moins"><i class="las la-minus"></i></button>
                                    <input type="number" min="1" max="500" v-model.number="item.copies" aria-label="Nombre d'étiquettes" @blur="item.copies = Math.min( 500, Math.max( 1, Number( item.copies ) || 1 ) )" />
                                    <button type="button" @click="item.copies = Math.min( 500, item.copies + 1 )" aria-label="Plus"><i class="las la-plus"></i></button>
                                </div>
                                <button type="button" class="hd-btn icon xs ghost danger" @click="items.splice( index, 1 )" aria-label="Retirer"><i class="las la-times"></i></button>
                            </div>
                        </div>
                        <div v-if="items.length" class="flex flex-wrap gap-2">
                            <button type="button" class="hd-btn xs soft" @click="setAll( 1 )">1 par produit</button>
                            <button type="button" class="hd-btn xs soft" @click="fillWithStock">Selon le stock</button>
                            <button type="button" class="hd-btn xs ghost danger ml-auto" @click="items = []">Tout retirer</button>
                        </div>
                    </div>
                </section>

                <section class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-ruler-combined"></i> Format & contenu</h2></div>
                    <div class="hd-card-body !pt-0 flex flex-col gap-4">
                        <div>
                            <label class="hd-label">Format d'étiquette</label>
                            <hd-select v-model="formatKey" :options="formatOptions"></hd-select>
                            <p class="hd-help">{{ format.sheet ? 'Planche A4 adhésive : ' + format.columns + ' × ' + format.rows + ' étiquettes par page.' : 'Rouleau pour imprimante thermique : une étiquette par page.' }}</p>
                        </div>
                        <div>
                            <label class="hd-label">Symbologie</label>
                            <hd-select v-model="symbology" :options="symbologyOptions"></hd-select>
                        </div>
                        <div class="grid grid-cols-1 gap-2.5">
                            <label v-for="option of contentOptions" :key="option.key" class="hd-check-row">
                                <input type="checkbox" class="hd-check" v-model="show[ option.key ]" /> {{ option.label }}
                            </label>
                        </div>
                    </div>
                </section>
            </div>

            <section class="hd-card min-w-0">
                <div class="hd-card-head">
                    <div>
                        <h2 class="hd-card-title"><i class="las la-eye"></i> Aperçu</h2>
                        <p class="hd-card-subtitle">Taille réelle · {{ format.label }}</p>
                    </div>
                    <div class="hd-segment">
                        <button type="button" :class="{ active: zoom === 1 }" @click="zoom = 1">100 %</button>
                        <button type="button" :class="{ active: zoom === 1.5 }" @click="zoom = 1.5">150 %</button>
                        <button type="button" :class="{ active: zoom === 2 }" @click="zoom = 2">200 %</button>
                    </div>
                </div>
                <div class="mx-5 mb-5 rounded-2xl bg-[#eef2fa] border border-[#e1e8f6] p-6 overflow-auto max-h-[calc(100vh-230px)] min-h-[320px] hd-scroll">
                    <div v-if="totalLabels === 0" class="h-[260px] flex flex-col items-center justify-center text-center hd-muted text-[13.5px] gap-2">
                        <i class="las la-tags text-[44px] text-[#bfd2fb]"></i>
                        Ajoutez des produits pour voir l'aperçu des étiquettes.
                    </div>
                    <div v-else :style="{ zoom: zoom }" class="hd-label-preview" v-html="previewHtml"></div>
                </div>
            </section>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdSpinner from './components/HdSpinner.vue';
import { api, url, money, debounce, notifyError } from './shared';

interface LabelFormat {
    label: string;
    width: number;
    height: number;
    sheet: boolean;
    columns?: number;
    rows?: number;
    marginTop?: number;
    marginLeft?: number;
    gapX?: number;
    gapY?: number;
}

const FORMATS: Record<string, LabelFormat> = {
    roll50x30: { label: 'Rouleau 50 × 30 mm', width: 50, height: 30, sheet: false },
    roll40x25: { label: 'Rouleau 40 × 25 mm', width: 40, height: 25, sheet: false },
    roll58x40: { label: 'Rouleau 58 × 40 mm', width: 58, height: 40, sheet: false },
    a4_3x8: { label: 'Planche A4 · 3 × 8 (70 × 37 mm)', width: 70, height: 37, sheet: true, columns: 3, rows: 8, marginTop: 0.5, marginLeft: 0, gapX: 0, gapY: 0 },
    a4_4x10: { label: 'Planche A4 · 4 × 10 (52,5 × 29,7 mm)', width: 52.5, height: 29.7, sheet: true, columns: 4, rows: 10, marginTop: 0, marginLeft: 0, gapX: 0, gapY: 0 },
    a4_2x7: { label: 'Planche A4 · 2 × 7 (99,1 × 38,1 mm)', width: 99.1, height: 38.1, sheet: true, columns: 2, rows: 7, marginTop: 15.1, marginLeft: 4.7, gapX: 2.5, gapY: 0 },
};

function escapeHtml( value: any ): string {
    return String( value ?? '' ).replace( /[&<>"']/g, char => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' } as any )[ char ] );
}

export default {
    name: 'hd-labels',
    components: { HdPageHeader, HdSelect, HdSpinner },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        let saved: any = {};
        try {
            saved = JSON.parse( window.localStorage.getItem( 'hd.labels.settings' ) || '{}' );
        } catch ( e ) {}
        return {
            search: '',
            results: [] as any[],
            searching: false,
            searchOpen: false,
            items: [] as any[],
            formatKey: saved.formatKey && FORMATS[ saved.formatKey ] ? saved.formatKey : 'roll50x30',
            symbology: saved.symbology || 'auto',
            show: { store: true, name: true, price: true, sku: true, code: true, ...( saved.show || {} ) },
            zoom: 1.5,
            symbologyOptions: [
                { value: 'auto', label: 'Automatique (format du produit)' },
                { value: 'code128', label: 'Code 128' },
                { value: 'ean13', label: 'EAN-13' },
            ],
            contentOptions: [
                { key: 'store', label: 'Nom de la boutique' },
                { key: 'name', label: 'Nom du produit' },
                { key: 'price', label: 'Prix de vente' },
                { key: 'sku', label: 'Référence' },
                { key: 'code', label: 'Numéro sous le code-barres' },
            ],
        };
    },
    computed: {
        format(): LabelFormat {
            return FORMATS[ this.formatKey ];
        },
        formatOptions() {
            return Object.entries( FORMATS ).map( ( [ value, format ] ) => ({ value, label: format.label, hint: format.sheet ? 'Imprimante laser / jet d\'encre' : 'Imprimante thermique' }) );
        },
        labels() {
            return this.items.filter( item => item.barcode ).flatMap( item => Array.from( { length: Math.max( 0, Number( item.copies ) || 0 ) }, () => item ) );
        },
        totalLabels() {
            return this.labels.length;
        },
        pages() {
            if ( ! this.format.sheet ) {
                return this.totalLabels;
            }
            return Math.max( 1, Math.ceil( this.totalLabels / ( this.format.columns * this.format.rows ) ) );
        },
        previewHtml() {
            return this.sheetHtml( true );
        },
    },
    watch: {
        formatKey() { this.persist(); },
        symbology() { this.persist(); },
        show: { deep: true, handler() { this.persist(); } },
    },
    created() {
        this.debouncedSearch = debounce( () => this.runSearch(), 220 );
    },
    async mounted() {
        document.addEventListener( 'mousedown', this.outside );
        const ids = this.props.product_ids || [];
        for ( const id of ids ) {
            try {
                const product = await api( 'get', url( `/api/hdental/products/${id}` ) );
                const matches = await api( 'get', url( `/api/hdental/pos/products?search=${encodeURIComponent( product.sku || product.name )}&limit=10` ) );
                const entry = matches.find( m => m.product_id === product.id );
                if ( entry ) {
                    this.addProduct( entry );
                }
            } catch ( e ) {}
        }
    },
    unmounted() {
        document.removeEventListener( 'mousedown', this.outside );
    },
    methods: {
        url, money,
        debouncedSearch() {},
        persist() {
            try {
                window.localStorage.setItem( 'hd.labels.settings', JSON.stringify( { formatKey: this.formatKey, symbology: this.symbology, show: this.show } ) );
            } catch ( e ) {}
        },
        outside( event: MouseEvent ) {
            const root = this.$refs.searchRoot as HTMLElement;
            if ( root && ! root.contains( event.target as Node ) ) {
                this.searchOpen = false;
            }
        },
        async runSearch() {
            const term = this.search.trim();
            if ( term.length < 1 ) {
                this.results = [];
                this.searchOpen = false;
                return;
            }
            this.searching = true;
            this.searchOpen = true;
            try {
                this.results = await api( 'get', url( `/api/hdental/pos/products?search=${encodeURIComponent( term )}&limit=12` ) );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.searching = false;
            }
        },
        addFirst() {
            if ( this.results.length ) {
                this.addProduct( this.results[ 0 ] );
            }
        },
        addProduct( product ) {
            const unit = product.units?.[ 0 ] || product;
            const existing = this.items.find( item => item.product_id === product.product_id && item.unit_quantity_id === unit.unit_quantity_id );
            if ( existing ) {
                existing.copies += 1;
            } else {
                this.items.push( {
                    key: `${product.product_id}-${unit.unit_quantity_id}`,
                    product_id: product.product_id,
                    unit_quantity_id: unit.unit_quantity_id,
                    unit_name: unit.unit_name,
                    units: product.units || [],
                    name: product.name,
                    sku: product.sku,
                    barcode: product.barcode,
                    price: unit.sale_price,
                    stock: unit.stock,
                    copies: 1,
                } );
            }
            this.search = '';
            this.results = [];
            this.searchOpen = false;
        },
        changeUnit( item, event: Event ) {
            const unit = item.units.find( u => u.unit_quantity_id === Number( ( event.target as HTMLSelectElement ).value ) );
            if ( unit ) {
                Object.assign( item, { unit_quantity_id: unit.unit_quantity_id, unit_name: unit.unit_name, price: unit.sale_price, stock: unit.stock, key: `${item.product_id}-${unit.unit_quantity_id}` } );
            }
        },
        setAll( copies: number ) {
            this.items.forEach( item => item.copies = copies );
        },
        fillWithStock() {
            this.items.forEach( item => item.copies = Math.min( 500, Math.max( 1, Math.round( Number( item.stock ) || 1 ) ) ) );
        },
        barcodeType( code: string ) {
            if ( this.symbology !== 'auto' ) {
                return this.symbology;
            }
            return /^\d{13}$/.test( code ) ? 'ean13' : 'code128';
        },
        labelHtml( item ) {
            const f = this.format;
            const small = f.height < 28;
            const store = this.props.store_name || 'H Dental Products';
            const barcodeSrc = url( `/api/hdental/barcode/${encodeURIComponent( item.barcode )}?type=${this.barcodeType( item.barcode )}` );
            return `
                <div class="hdl-label" style="width:${f.width}mm;height:${f.height}mm">
                    ${this.show.store ? `<div class="hdl-store">${escapeHtml( store )}</div>` : ''}
                    ${this.show.name ? `<div class="hdl-name${small ? ' is-small' : ''}">${escapeHtml( item.name )}</div>` : ''}
                    <div class="hdl-code"><img src="${barcodeSrc}" alt="${escapeHtml( item.barcode )}" /></div>
                    ${this.show.code ? `<div class="hdl-digits">${escapeHtml( item.barcode )}</div>` : ''}
                    ${( this.show.sku || this.show.price ) ? `<div class="hdl-foot"><span>${this.show.sku ? escapeHtml( item.sku || '' ) : ''}</span><b>${this.show.price ? escapeHtml( money( item.price ) ) : ''}</b></div>` : ''}
                </div>`;
        },
        sheetHtml( preview: boolean ) {
            const f = this.format;
            const labels = this.labels.map( item => this.labelHtml( item ) );
            if ( ! f.sheet ) {
                return `<div class="hdl-roll${preview ? ' is-preview' : ''}">${labels.join( '' )}</div>`;
            }
            const perPage = f.columns * f.rows;
            const pages: string[] = [];
            for ( let i = 0; i < labels.length; i += perPage ) {
                pages.push( `<div class="hdl-page${preview ? ' is-preview' : ''}" style="padding:${f.marginTop}mm 0 0 ${f.marginLeft}mm;grid-template-columns:repeat(${f.columns}, ${f.width}mm);grid-auto-rows:${f.height}mm;column-gap:${f.gapX}mm;row-gap:${f.gapY}mm">${labels.slice( i, i + perPage ).join( '' )}</div>` );
            }
            return pages.join( '' );
        },
        print() {
            if ( this.totalLabels === 0 ) {
                return;
            }
            const f = this.format;
            const css = `
                @page { size: ${f.sheet ? 'A4' : `${f.width}mm ${f.height}mm`}; margin: 0; }
                * { box-sizing: border-box; margin: 0; padding: 0; }
                body { font-family: Arial, Helvetica, sans-serif; color: #000; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                ${this.labelCss()}
                .hdl-roll .hdl-label { page-break-after: always; break-after: page; }
                .hdl-page { width: 210mm; height: 297mm; display: grid; page-break-after: always; break-after: page; }
            `;
            const win = window.open( '', '_blank' );
            if ( ! win ) {
                notifyError( { message: 'Autorisez l\'ouverture de fenêtres pour imprimer les étiquettes.' } );
                return;
            }
            win.document.open();
            win.document.write( `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Étiquettes</title><style>${css}</style></head><body>${this.sheetHtml( false )}</body></html>` );
            win.document.close();
            const images = Array.from( win.document.images );
            Promise.all( images.map( img => img.complete ? Promise.resolve() : new Promise( resolve => { img.onload = resolve; img.onerror = resolve; } ) ) )
                .then( () => setTimeout( () => { win.focus(); win.print(); }, 150 ) );
        },
        labelCss() {
            return `
                .hdl-label { overflow: hidden; display: flex; flex-direction: column; align-items: stretch; justify-content: space-between; padding: 1.6mm 2mm; background: #fff; text-align: center; }
                .hdl-store { font-size: 5.5pt; letter-spacing: .06em; text-transform: uppercase; color: #333; line-height: 1.1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
                .hdl-name { font-size: 7.5pt; font-weight: bold; line-height: 1.15; max-height: 2.3em; overflow: hidden; }
                .hdl-name.is-small { font-size: 6.5pt; max-height: 1.2em; white-space: nowrap; text-overflow: ellipsis; }
                .hdl-code { flex: 1 1 auto; min-height: 0; display: flex; align-items: center; justify-content: center; padding: .4mm 0; }
                .hdl-code img { max-width: 100%; height: 100%; max-height: 14mm; object-fit: contain; image-rendering: pixelated; }
                .hdl-digits { font-size: 6pt; letter-spacing: .08em; line-height: 1.1; }
                .hdl-foot { display: flex; justify-content: space-between; align-items: baseline; gap: 2mm; font-size: 6pt; line-height: 1.2; }
                .hdl-foot b { font-size: 8.5pt; }
            `;
        },
    },
};
</script>
<style>
.hd-label-preview .hdl-label { overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; padding: 1.6mm 2mm; background: #fff; text-align: center; color: #000; font-family: Arial, Helvetica, sans-serif; }
.hd-label-preview .hdl-store { font-size: 5.5pt; letter-spacing: .06em; text-transform: uppercase; color: #333; line-height: 1.1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.hd-label-preview .hdl-name { font-size: 7.5pt; font-weight: bold; line-height: 1.15; max-height: 2.3em; overflow: hidden; }
.hd-label-preview .hdl-name.is-small { font-size: 6.5pt; max-height: 1.2em; white-space: nowrap; text-overflow: ellipsis; }
.hd-label-preview .hdl-code { flex: 1 1 auto; min-height: 0; display: flex; align-items: center; justify-content: center; padding: .4mm 0; }
.hd-label-preview .hdl-code img { max-width: 100%; height: 100%; max-height: 14mm; object-fit: contain; }
.hd-label-preview .hdl-digits { font-size: 6pt; letter-spacing: .08em; line-height: 1.1; }
.hd-label-preview .hdl-foot { display: flex; justify-content: space-between; align-items: baseline; gap: 2mm; font-size: 6pt; line-height: 1.2; }
.hd-label-preview .hdl-foot b { font-size: 8.5pt; }
.hd-label-preview .hdl-roll { display: flex; flex-wrap: wrap; gap: 4mm; }
.hd-label-preview .hdl-roll .hdl-label { box-shadow: 0 1px 2px rgba( 16, 40, 120, .12 ), 0 0 0 1px rgba( 16, 40, 120, .08 ); border-radius: 1.5mm; }
.hd-label-preview .hdl-page { width: 210mm; height: 297mm; display: grid; align-content: start; background: #fff; box-shadow: 0 10px 30px -14px rgba( 16, 40, 120, .35 ); margin: 0 auto 8mm; }
.hd-label-preview .hdl-page .hdl-label { outline: 1px dashed #d5def0; outline-offset: -1px; }
</style>
