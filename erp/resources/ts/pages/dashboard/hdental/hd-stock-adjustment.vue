<template>
    <div>
        <hd-page-header title="Entrées / sorties de stock" subtitle="Ajoutez, retirez ou corrigez le stock hors achats et ventes. Chaque mouvement est tracé." :breadcrumb="[ { label: 'Stock', url: url( '/dashboard/stock' ) }, { label: 'Entrées / sorties' } ]">
            <template #actions>
                <a :href="url( '/dashboard/stock/mouvements' )" class="hd-btn"><i class="las la-history"></i> Journal des mouvements</a>
            </template>
        </hd-page-header>

        <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
            <section class="hd-card min-w-0">
                <div class="hd-card-head">
                    <h2 class="hd-card-title"><i class="las la-list"></i> Produits</h2>
                    <span class="text-[13px] hd-muted">{{ lines.length }} ligne{{ lines.length > 1 ? 's' : '' }}</span>
                </div>
                <div class="px-5 pb-4"><hd-product-picker price-field="cost" @selected="addProduct" placeholder="Ajouter un produit : nom, référence ou code-barres (Entrée)…"></hd-product-picker></div>
                <div class="hd-table-wrap">
                    <table class="hd-table">
                        <thead>
                            <tr>
                                <th>Produit</th>
                                <th class="num">Stock actuel</th>
                                <th class="num" style="min-width: 150px">{{ type === 'set' ? 'Stock compté' : 'Quantité' }}</th>
                                <th class="num">Stock après</th>
                                <th class="num" style="min-width: 130px">Coût unitaire</th>
                                <th class="shrink"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="( line, index ) of lines" :key="line.key">
                                <td><div class="hd-cell-main">{{ line.name }}</div><div class="hd-cell-sub">{{ line.sku || '—' }} · {{ line.unit_name }}</div></td>
                                <td class="num hd-num">{{ number( line.stock, 2 ) }}</td>
                                <td>
                                    <input type="number" min="0" step="any" v-model.number="line.quantity" class="hd-input sm text-right font-semibold" :class="{ invalid: isShort( line ) }" aria-label="Quantité" />
                                </td>
                                <td class="num font-semibold hd-num" :class="after( line ) < 0 ? 'text-[#dc2626]' : ''">{{ number( after( line ), 2 ) }}</td>
                                <td><div class="hd-input-group"><input type="number" min="0" step="any" v-model.number="line.unit_price" class="hd-input sm text-right" aria-label="Coût unitaire" /><span class="hd-input-suffix">DA</span></div></td>
                                <td class="shrink"><button type="button" class="hd-btn icon sm ghost danger" @click="lines.splice( index, 1 )" aria-label="Retirer"><i class="las la-times"></i></button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="lines.length === 0" class="hd-empty"><i class="las la-boxes"></i><span class="hd-empty-title">Aucun produit</span><span>Recherchez ou scannez un produit pour commencer.</span></div>
            </section>

            <section class="hd-card xl:sticky xl:top-4">
                <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-exchange-alt"></i> Type de mouvement</h2></div>
                <div class="hd-card-body !pt-0 flex flex-col gap-4">
                    <div class="grid grid-cols-2 gap-2">
                        <button v-for="option of types" :key="option.value" type="button" @click="type = option.value"
                            class="rounded-xl border px-3 py-3 text-left transition"
                            :class="type === option.value ? 'border-[#0f5ffd] bg-[#eef4ff] ring-2 ring-[#0f5ffd]/15' : 'border-[#dfe7fa] bg-white hover:bg-[#f7f9ff]'">
                            <i class="las text-[20px]" :class="[ option.icon, type === option.value ? 'text-[#0b56f0]' : 'text-[#5a6690]' ]"></i>
                            <div class="text-[13px] font-semibold hd-navy mt-1 leading-tight">{{ option.label }}</div>
                        </button>
                    </div>
                    <p class="hd-help !mt-0">{{ currentType.help }}</p>
                    <div>
                        <label class="hd-label" for="adj_reason">Motif</label>
                        <input id="adj_reason" class="hd-input" v-model="reason" :placeholder="currentType.placeholder" />
                    </div>
                    <div class="hd-panel">
                        <div class="hd-kv"><span>Produits</span><span>{{ lines.length }}</span></div>
                        <div class="hd-kv"><span>Valeur du mouvement</span><span>{{ money( movementValue ) }}</span></div>
                    </div>
                    <button type="button" class="hd-btn primary lg w-full" :disabled="saving || lines.length === 0 || hasErrors" @click="submit"><i class="las la-check"></i> Enregistrer le mouvement</button>
                    <p v-if="hasErrors" class="hd-error !mt-0">Certaines quantités dépassent le stock disponible.</p>
                </div>
            </section>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdProductPicker from './components/HdProductPicker.vue';
import { api, url, money, number, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-stock-adjustment',
    components: { HdPageHeader, HdProductPicker },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            type: [ 'in', 'out', 'set', 'defective', 'lost', 'supplier_return' ].includes( this.props.type ) ? this.props.type : 'in',
            reason: '',
            lines: [] as any[],
            saving: false,
            types: [
                { value: 'in', label: 'Entrée', icon: 'la-arrow-down', help: 'Ajoute des quantités au stock (don, échantillons, correction positive).', placeholder: 'Ex. échantillons reçus' },
                { value: 'out', label: 'Sortie', icon: 'la-arrow-up', help: 'Retire des quantités du stock (usage interne, correction négative).', placeholder: 'Ex. usage interne' },
                { value: 'set', label: 'Inventaire', icon: 'la-clipboard-check', help: 'Remplace le stock par la quantité comptée physiquement.', placeholder: 'Ex. inventaire de fin de mois' },
                { value: 'defective', label: 'Casse', icon: 'la-heart-broken', help: 'Sort du stock des articles endommagés ou défectueux.', placeholder: 'Ex. emballage abîmé' },
                { value: 'lost', label: 'Perte', icon: 'la-question-circle', help: 'Sort du stock des articles perdus ou périmés.', placeholder: 'Ex. lot périmé' },
                { value: 'supplier_return', label: 'Retour fourn.', icon: 'la-undo-alt', help: 'Sort du stock des articles renvoyés au fournisseur.', placeholder: 'Ex. erreur de livraison' },
            ],
        };
    },
    computed: {
        currentType() {
            return this.types.find( t => t.value === this.type );
        },
        isOutgoing() {
            return [ 'out', 'defective', 'lost', 'supplier_return' ].includes( this.type );
        },
        hasErrors() {
            return this.lines.some( line => this.isShort( line ) );
        },
        movementValue() {
            return this.lines.reduce( ( sum, line ) => sum + Math.abs( this.delta( line ) ) * Number( line.unit_price || 0 ), 0 );
        },
    },
    methods: {
        url, money, number,
        delta( line ) {
            const quantity = Number( line.quantity || 0 );
            if ( this.type === 'set' ) {
                return quantity - Number( line.stock || 0 );
            }
            return this.isOutgoing ? -quantity : quantity;
        },
        after( line ) {
            return Number( line.stock || 0 ) + this.delta( line );
        },
        isShort( line ) {
            return this.isOutgoing && Number( line.quantity || 0 ) > Number( line.stock || 0 );
        },
        addProduct( product ) {
            const key = `${product.product_id}-${product.unit_id}`;
            const existing = this.lines.find( line => line.key === key );
            if ( existing ) {
                existing.quantity = Number( existing.quantity || 0 ) + 1;
                return;
            }
            this.lines.push( { key, product_id: product.product_id, unit_id: product.unit_id, unit_name: product.unit_name, name: product.name, sku: product.sku, stock: product.stock, quantity: this.type === 'set' ? product.stock : 1, unit_price: product.cost } );
        },
        async submit() {
            const label = this.currentType.label.toLowerCase();
            if ( ! await confirmAction( 'Enregistrer le mouvement', `Confirmer ${label === 'inventaire' ? 'l\'inventaire' : 'le mouvement « ' + this.currentType.label + ' »'} pour ${this.lines.length} produit(s) ?` ) ) {
                return;
            }
            this.saving = true;
            try {
                const result = await api( 'post', url( '/api/hdental/stock/adjustments' ), {
                    type: this.type,
                    reason: this.reason,
                    lines: this.lines.map( line => ({ product_id: line.product_id, unit_id: line.unit_id, quantity: Number( line.quantity || 0 ), unit_price: Number( line.unit_price || 0 ) }) ),
                });
                notifySuccess( result.message );
                this.lines = [];
                this.reason = '';
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
