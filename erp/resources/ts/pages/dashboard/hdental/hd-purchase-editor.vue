<template>
    <div>
        <hd-page-header :title="id ? 'Modifier la commande' : 'Nouvelle commande fournisseur'" subtitle="Achat local ou importation : prix d'achat, frais de transport, douane et transit." :breadcrumb="[ { label: 'Achats', url: links.list }, { label: id ? 'Modifier' : 'Nouvelle commande' } ]">
            <template #actions><a :href="id ? links.show : links.list" class="hd-btn"><i class="las la-arrow-left"></i> Retour</a></template>
        </hd-page-header>

        <div v-if="booting" class="py-24"><hd-spinner :size="34" label="Chargement…"></hd-spinner></div>

        <div v-else class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <div class="xl:col-span-8 flex flex-col gap-5">
                <div class="hd-card p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="md:col-span-2 flex items-center justify-between">
                        <h2 class="hd-card-title flex items-center gap-2"><i class="las la-industry text-2xl text-[#0b6bff]"></i> Fournisseur</h2>
                        <a :href="links.newProvider" target="_blank" class="hd-link">+ Nouveau fournisseur</a>
                    </div>
                    <div class="md:col-span-2">
                        <label class="hd-label">Fournisseur</label>
                        <hd-select v-model="form.provider_id" :options="providers.map( provider => ({ value: provider.id, label: provider.name }) )" placeholder="Sélectionner un fournisseur…" :invalid="!! errors.provider" searchable></hd-select>
                    </div>
                    <div>
                        <label class="hd-label">Type d'achat</label>
                        <div class="hd-segment">
                            <button type="button" :class="{ active: form.origin === 'local' }" @click="form.origin = 'local'; form.currency = 'DZD'">Achat local</button>
                            <button type="button" :class="{ active: form.origin === 'import' }" @click="form.origin = 'import'">Importation</button>
                        </div>
                    </div>
                    <div><label class="hd-label" for="supplier_ref">Réf. fournisseur / proforma</label><input id="supplier_ref" class="hd-input" v-model="form.supplier_reference" /></div>
                    <div><label class="hd-label" for="order_date">Date de commande</label><input id="order_date" type="date" class="hd-input" v-model="form.order_date" /></div>
                    <div><label class="hd-label" for="expected_date">Livraison prévue</label><input id="expected_date" type="date" class="hd-input" v-model="form.expected_date" /></div>
                    <template v-if="form.origin === 'import'">
                        <div>
                            <label class="hd-label">Devise</label>
                            <hd-select v-model="form.currency" :options="[ { value: 'EUR', label: 'EUR — Euro' }, { value: 'USD', label: 'USD — Dollar' }, { value: 'CNY', label: 'CNY — Yuan' }, { value: 'TRY', label: 'TRY — Livre turque' }, { value: 'AED', label: 'AED — Dirham' } ]"></hd-select>
                        </div>
                        <div><label class="hd-label" for="rate">Taux de change (1 {{ form.currency }} = ? DA)</label><input id="rate" type="number" min="0" step="0.0001" class="hd-input" v-model.number="form.exchange_rate" :disabled="form.currency === 'DZD'" /></div>
                    </template>
                </div>

                <div class="hd-card p-6">
                    <h2 class="hd-card-title flex items-center gap-2 mb-4"><i class="las la-list text-2xl text-[#0b6bff]"></i> Produits commandés</h2>
                    <div class="mb-4"><hd-product-picker price-field="cost" @selected="addProduct"></hd-product-picker></div>
                    <div class="overflow-x-auto -mx-2">
                        <table class="hd-table">
                            <thead><tr><th>Produit</th><th class="num w-[110px]">Qté</th><th class="num w-[150px]">P.U. ({{ form.currency }})</th><th class="num">Total ({{ form.currency }})</th><th class="num">Prix de revient</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="( line, index ) of lines" :key="index">
                                    <td><div class="font-semibold">{{ line.name }}</div><div class="text-xs hd-muted">Réf. {{ line.sku || '—' }} · {{ line.unit_name }}<template v-if="line.quantity_received"> · reçu {{ number( line.quantity_received ) }}</template></div></td>
                                    <td class="num"><input type="number" min="1" step="1" class="hd-input sm text-right" v-model.number="line.quantity_ordered" aria-label="Quantité" /></td>
                                    <td class="num"><input type="number" min="0" step="0.01" class="hd-input sm text-right" v-model.number="line.unit_price" aria-label="Prix unitaire" /></td>
                                    <td class="num font-semibold">{{ number( line.quantity_ordered * line.unit_price, 2 ) }}</td>
                                    <td class="num text-[#0b56f0] font-semibold">{{ money( landed( line ) ) }}</td>
                                    <td class="num"><button v-if="! line.quantity_received" type="button" class="hd-btn sm ghost" @click="lines.splice( index, 1 )" aria-label="Supprimer"><i class="las la-trash text-[#dc2626]"></i></button></td>
                                </tr>
                            </tbody>
                        </table>
                        <div v-if="lines.length === 0" class="hd-empty"><i class="las la-box-open"></i>Ajoutez les produits à commander.</div>
                    </div>
                </div>
            </div>

            <div class="xl:col-span-4 flex flex-col gap-5">
                <div class="hd-card p-6 flex flex-col gap-3">
                    <h2 class="hd-card-title flex items-center gap-2"><i class="las la-ship text-2xl text-[#0b6bff]"></i> Frais d'approche (DA)</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="hd-label" for="f_transport">Transport</label><input id="f_transport" type="number" min="0" class="hd-input text-right" v-model.number="form.transport_fees" /></div>
                        <div><label class="hd-label" for="f_customs">Douane</label><input id="f_customs" type="number" min="0" class="hd-input text-right" v-model.number="form.customs_fees" /></div>
                        <div><label class="hd-label" for="f_transit">Transit</label><input id="f_transit" type="number" min="0" class="hd-input text-right" v-model.number="form.transit_fees" /></div>
                        <div><label class="hd-label" for="f_other">Autres</label><input id="f_other" type="number" min="0" class="hd-input text-right" v-model.number="form.other_fees" /></div>
                    </div>
                    <div>
                        <label class="hd-label">Répartition des frais</label>
                        <hd-select v-model="form.fees_allocation" :options="[ { value: 'value', label: 'Au prorata de la valeur' }, { value: 'quantity', label: 'Au prorata des quantités' } ]"></hd-select>
                        <p class="hd-help">Les frais sont intégrés au prix de revient de chaque produit lors de la réception.</p>
                    </div>
                </div>
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-3">Récapitulatif</h2>
                    <dl class="flex flex-col gap-2 text-[14px]">
                        <div class="flex justify-between"><dt class="hd-muted">Marchandises ({{ form.currency }})</dt><dd>{{ number( subtotal, 2 ) }}</dd></div>
                        <div v-if="form.currency !== 'DZD'" class="flex justify-between"><dt class="hd-muted">Marchandises (DA)</dt><dd>{{ money( subtotal * rate ) }}</dd></div>
                        <div class="flex justify-between"><dt class="hd-muted">Frais d'approche</dt><dd>{{ money( fees ) }}</dd></div>
                        <div class="flex justify-between items-center pt-3 hd-divider"><dt class="font-bold">Coût total</dt><dd class="text-[22px] font-bold text-[#0b56f0]">{{ money( subtotal * rate + fees ) }}</dd></div>
                    </dl>
                    <div class="mt-4"><label class="hd-label" for="p_notes">Notes</label><textarea id="p_notes" rows="2" class="hd-textarea" v-model="form.notes"></textarea></div>
                </div>
                <div class="hd-card p-5 flex flex-col gap-2">
                    <button v-if="! id || status === 'draft'" type="button" class="hd-btn primary lg w-full" :disabled="saving" @click="save( 'ordered' )"><i class="las la-paper-plane"></i> Enregistrer et commander</button>
                    <button type="button" class="hd-btn lg w-full" :disabled="saving" @click="save( 'draft' )"><i class="las la-save"></i> {{ id ? 'Enregistrer les modifications' : 'Enregistrer en brouillon' }}</button>
                </div>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdProductPicker from './components/HdProductPicker.vue';
import { api, url, money, number, todayIso, addDaysIso, notifyError, notifySuccess } from './shared';

export default {
    name: 'hd-purchase-editor',
    components: { HdSelect, HdPageHeader, HdSpinner, HdProductPicker },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const id = this.props.id || null;
        return {
            id,
            status: 'draft',
            booting: true,
            saving: false,
            providers: [] as any[],
            lines: [] as any[],
            errors: {} as Record<string, string>,
            form: {
                provider_id: null as number | null,
                origin: 'local',
                order_date: todayIso(),
                expected_date: addDaysIso( 15 ),
                currency: 'DZD',
                exchange_rate: 1,
                transport_fees: 0,
                customs_fees: 0,
                transit_fees: 0,
                other_fees: 0,
                fees_allocation: 'value',
                supplier_reference: '',
                notes: '',
            },
            links: { list: url( '/dashboard/achats' ), show: url( `/dashboard/achats/${id}` ), newProvider: url( '/dashboard/fournisseurs?nouveau=1' ) },
        };
    },
    computed: {
        rate() {
            return this.form.currency === 'DZD' ? 1 : Number( this.form.exchange_rate || 0 );
        },
        subtotal() {
            return this.lines.reduce( ( sum, line ) => sum + Number( line.quantity_ordered || 0 ) * Number( line.unit_price || 0 ), 0 );
        },
        fees() {
            return [ 'transport_fees', 'customs_fees', 'transit_fees', 'other_fees' ].reduce( ( sum, key ) => sum + Number( this.form[ key ] || 0 ), 0 );
        },
    },
    async mounted() {
        try {
            this.providers = await api( 'get', url( '/api/hdental/catalog/providers' ) );
            if ( this.id ) {
                const purchase = await api( 'get', url( `/api/hdental/purchases/${this.id}` ) );
                this.status = purchase.status;
                Object.keys( this.form ).forEach( key => {
                    if ( purchase[ key ] !== undefined ) {
                        this.form[ key ] = purchase[ key ] ?? this.form[ key ];
                    }
                });
                this.form.provider_id = purchase.provider.id;
                this.lines = purchase.items.map( item => ({ ...item }) );
            } else if ( this.props?.provider_id ) {
                this.form.provider_id = this.props.provider_id;
            }
        } catch ( error ) {
            notifyError( error );
        } finally {
            this.booting = false;
        }
    },
    methods: {
        money, number,
        landed( line ) {
            const quantity = Number( line.quantity_ordered || 0 );
            const price = Number( line.unit_price || 0 );
            let perUnit = 0;
            if ( this.form.fees_allocation === 'quantity' ) {
                const totalQty = this.lines.reduce( ( sum, l ) => sum + Number( l.quantity_ordered || 0 ), 0 );
                perUnit = totalQty > 0 ? this.fees / totalQty : 0;
            } else if ( this.subtotal > 0 && quantity > 0 ) {
                perUnit = ( this.fees * ( quantity * price / this.subtotal ) ) / quantity;
            }
            return Math.round( ( price * this.rate + perUnit ) * 100 ) / 100;
        },
        addProduct( product ) {
            const existing = this.lines.find( line => line.product_id === product.product_id && line.unit_id === product.unit_id );
            if ( existing ) {
                existing.quantity_ordered += 1;
                return;
            }
            this.lines.push({
                product_id: product.product_id,
                unit_id: product.unit_id,
                name: product.name,
                sku: product.sku,
                unit_name: product.unit_name,
                quantity_ordered: 1,
                unit_price: this.form.currency === 'DZD' ? product.cost : 0,
            });
        },
        async save( status: string ) {
            this.errors = {};
            if ( ! this.form.provider_id ) {
                this.errors.provider = 'Fournisseur requis';
                notifyError( { message: 'Veuillez sélectionner un fournisseur.' } );
                return;
            }
            if ( this.lines.length === 0 ) {
                notifyError( { message: 'Ajoutez au moins un produit.' } );
                return;
            }
            this.saving = true;
            try {
                const payload = { ...this.form, status, items: this.lines.map( line => ({ id: line.id, product_id: line.product_id, unit_id: line.unit_id, quantity_ordered: line.quantity_ordered, unit_price: line.unit_price }) ) };
                const result = this.id
                    ? await api( 'put', url( `/api/hdental/purchases/${this.id}` ), payload )
                    : await api( 'post', url( '/api/hdental/purchases' ), payload );
                if ( this.id && status === 'ordered' && this.status === 'draft' ) {
                    await api( 'post', url( `/api/hdental/purchases/${this.id}/order` ) );
                }
                notifySuccess( result.message );
                window.location.href = url( `/dashboard/achats/${result.data.id}` );
            } catch ( error ) {
                notifyError( error );
                this.saving = false;
            }
        },
    },
};
</script>
