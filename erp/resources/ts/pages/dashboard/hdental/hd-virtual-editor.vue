<template>
    <div>
        <hd-page-header :title="title" subtitle="Document virtuel : aucun mouvement de stock, aucune vente ni paiement enregistré." :breadcrumb="[ { label: type === 'delivery' ? 'BL virtuels' : 'Factures virtuelles', url: url( `/dashboard/virtuel?type=${type}` ) }, { label: title } ]">
            <template #actions>
                <a :href="backUrl" class="hd-btn"><i class="las la-arrow-left"></i> Retour</a>
            </template>
        </hd-page-header>

        <div v-if="booting" class="py-24"><hd-spinner :size="34" label="Chargement…"></hd-spinner></div>

        <div v-else class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <div class="xl:col-span-8 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title flex items-center gap-2 mb-3"><i class="las la-user-tie text-2xl text-[#d91c1c]"></i> Client</h2>
                    <hd-customer-picker v-model="form.customer_id" :initial="customer" :invalid="! form.customer_id && tried" @selected="customer = $event"></hd-customer-picker>
                </div>

                <div class="hd-card p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="hd-card-title flex items-center gap-2"><i class="las la-list text-2xl text-[#d91c1c]"></i> Produits</h2>
                        <span class="text-sm hd-muted">{{ lines.length }} ligne(s)</span>
                    </div>
                    <div class="mb-4"><hd-product-picker @selected="addProduct"></hd-product-picker></div>
                    <div class="overflow-x-auto -mx-2">
                        <table class="hd-table">
                            <thead>
                                <tr>
                                    <th>Désignation</th>
                                    <th class="num w-[110px]">Qté</th>
                                    <th class="num w-[140px]">Prix unitaire HT</th>
                                    <th class="num w-[100px]">Remise %</th>
                                    <th class="num">Total HT</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="( line, index ) of lines" :key="index">
                                    <td>
                                        <div class="font-semibold">{{ line.name }}</div>
                                        <div class="text-xs hd-muted">Réf. {{ line.sku || '—' }}<template v-if="line.unit_name"> · {{ line.unit_name }}</template><template v-if="line.stock !== undefined"> · Stock : {{ number( line.stock ) }}</template></div>
                                    </td>
                                    <td class="num"><input type="number" min="1" step="1" class="hd-input sm text-right" v-model.number="line.quantity" aria-label="Quantité" /></td>
                                    <td class="num"><input type="number" min="0" step="0.01" class="hd-input sm text-right" v-model.number="line.unit_price" aria-label="Prix unitaire" /></td>
                                    <td class="num"><input type="number" min="0" max="100" step="0.5" class="hd-input sm text-right" v-model.number="line.discount_percentage" aria-label="Remise en pourcentage" /></td>
                                    <td class="num font-semibold">{{ money( lineTotal( line ) ) }}</td>
                                    <td class="num"><button type="button" class="hd-btn sm ghost" @click="lines.splice( index, 1 )" aria-label="Supprimer la ligne"><i class="las la-trash text-[#dc2626]"></i></button></td>
                                </tr>
                            </tbody>
                        </table>
                        <div v-if="lines.length === 0" class="hd-empty"><i class="las la-barcode"></i>Recherchez un produit par nom, référence ou code-barres pour l'ajouter.</div>
                    </div>
                </div>
            </div>

            <div class="xl:col-span-4 flex flex-col gap-5">
                <div class="hd-card p-6 flex flex-col gap-4">
                    <h2 class="hd-card-title flex items-center gap-2"><i class="las la-calendar text-2xl text-[#d91c1c]"></i> Informations</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="hd-label" for="v-issue">{{ type === 'delivery' ? 'Date de livraison' : 'Date d\'émission' }}</label><input id="v-issue" type="date" class="hd-input" v-model="form.issue_date" /></div>
                        <div v-if="type === 'invoice'"><label class="hd-label" for="v-due">Échéance</label><input id="v-due" type="date" class="hd-input" v-model="form.due_date" /></div>
                    </div>
                    <template v-if="type === 'delivery'">
                        <div><label class="hd-label" for="v-address">Adresse de livraison</label><input id="v-address" class="hd-input" v-model="form.delivery_address" /></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hd-label" for="v-recipient">Réceptionnaire</label><input id="v-recipient" class="hd-input" v-model="form.recipient_name" /></div>
                            <div><label class="hd-label" for="v-driver">Livreur</label><input id="v-driver" class="hd-input" v-model="form.driver_name" /></div>
                        </div>
                    </template>
                    <div><label class="hd-label" for="v-notes">Notes</label><textarea id="v-notes" rows="3" class="hd-textarea" v-model="form.notes" placeholder="Visible sur le PDF"></textarea></div>
                </div>

                <div class="hd-card p-6">
                    <h2 class="hd-card-title flex items-center gap-2 mb-4"><i class="las la-calculator text-2xl text-[#d91c1c]"></i> Totaux</h2>
                    <div class="grid grid-cols-5 gap-2 mb-4">
                        <div class="col-span-2">
                            <label class="hd-label">Remise</label>
                            <div class="hd-segment w-full !flex">
                                <button type="button" class="flex-1 justify-center" :class="{ active: form.discount_type === 'percentage' }" @click="form.discount_type = 'percentage'">%</button>
                                <button type="button" class="flex-1 justify-center" :class="{ active: form.discount_type === 'flat' }" @click="form.discount_type = 'flat'">DA</button>
                            </div>
                        </div>
                        <div class="col-span-3"><label class="hd-label" for="v-discount">Valeur</label><input id="v-discount" type="number" min="0" step="0.01" class="hd-input text-right" v-model.number="form.discount_value" /></div>
                    </div>
                    <dl class="flex flex-col gap-2 text-[14px]">
                        <div class="flex justify-between"><dt class="hd-muted">Sous-total</dt><dd class="font-semibold">{{ money( totals.subtotal ) }}</dd></div>
                        <div v-if="totals.discount > 0" class="flex justify-between"><dt class="hd-muted">Remise</dt><dd class="font-semibold text-[#dc2626]">− {{ money( totals.discount ) }}</dd></div>
                        <template v-if="rate > 0">
                            <div class="flex justify-between"><dt class="hd-navy font-semibold">Total HT</dt><dd class="font-semibold">{{ money( totals.withoutTax ) }}</dd></div>
                            <div class="flex justify-between"><dt class="hd-muted">TVA {{ number( rate, 2 ) }} %</dt><dd>+ {{ money( totals.tax ) }}</dd></div>
                        </template>
                        <div class="flex justify-between items-center pt-3 mt-1 hd-divider">
                            <dt class="font-bold hd-navy">{{ rate > 0 ? 'Total TTC' : 'Total' }}</dt>
                            <dd class="text-[22px] font-bold text-[#d91c1c]">{{ money( totals.total ) }}</dd>
                        </div>
                        <div v-if="tvaRate > 0 || docRate > 0" class="pt-3 mt-1 hd-divider">
                            <hd-switch v-model="form.apply_tva" :label="`TVA ${ number( docRate > 0 ? docRate : tvaRate, 2 ) } % en plus des prix`"></hd-switch>
                        </div>
                        <div v-if="type === 'invoice'" class="pt-3 mt-1 hd-divider flex justify-between items-center gap-3">
                            <dt class="hd-muted"><label for="v-paid">Montant réglé (affiché sur la facture)</label></dt>
                            <dd><input id="v-paid" type="number" min="0" step="0.01" class="hd-input sm text-right w-32" v-model.number="form.paid" /></dd>
                        </div>
                    </dl>
                </div>

                <button type="button" class="hd-btn primary lg w-full justify-center virtual-accent" :disabled="saving" @click="save">
                    <i class="las" :class="saving ? 'la-spinner animate-spin' : 'la-save'"></i> Enregistrer {{ type === 'delivery' ? 'le BL' : 'la facture' }}
                </button>
                <p class="hd-help text-center"><i class="las la-info-circle"></i> Le stock n'est pas modifié.</p>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdCustomerPicker from './components/HdCustomerPicker.vue';
import HdProductPicker from './components/HdProductPicker.vue';
import HdSwitch from './components/HdSwitch.vue';
import { api, url, money, number, todayIso, addDaysIso, notifyError, notifySuccess } from './shared';

export default {
    name: 'hd-virtual-editor',
    components: { HdPageHeader, HdSpinner, HdCustomerPicker, HdProductPicker, HdSwitch },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            id: this.props.id || null,
            type: this.props.type === 'delivery' ? 'delivery' : 'invoice',
            booting: true,
            saving: false,
            tried: false,
            customer: null as any,
            lines: [] as any[],
            tvaRate: 0,
            docRate: 0,
            form: {
                customer_id: null as number | null,
                issue_date: todayIso(),
                due_date: addDaysIso( 30 ),
                delivery_address: '',
                recipient_name: '',
                driver_name: '',
                notes: '',
                discount_type: 'percentage',
                discount_value: 0,
                apply_tva: false,
                paid: 0,
            },
        };
    },
    computed: {
        title(): string {
            if ( this.id ) {
                return 'Modifier le document virtuel';
            }
            return this.type === 'delivery' ? 'Nouveau BL virtuel' : 'Nouvelle facture virtuelle';
        },
        backUrl(): string {
            return url( this.id ? `/dashboard/virtuel/${this.id}` : `/dashboard/virtuel?type=${this.type}` );
        },
        rate(): number {
            return this.form.apply_tva ? ( this.docRate > 0 ? this.docRate : this.tvaRate ) : 0;
        },
        totals() {
            const subtotal = this.round( this.lines.reduce( ( sum, line ) => sum + this.lineTotal( line ), 0 ) );
            const value = Math.max( 0, Number( this.form.discount_value || 0 ) );
            const discount = this.form.discount_type === 'flat' ? Math.min( subtotal, value ) : this.round( subtotal * Math.min( 100, value ) / 100 );
            const withoutTax = this.round( subtotal - discount );
            const tax = this.rate > 0 ? this.round( withoutTax * this.rate / 100 ) : 0;
            return { subtotal, discount, withoutTax, tax, total: this.round( withoutTax + tax ) };
        },
    },
    async mounted() {
        try {
            const options = await api( 'get', url( '/api/hdental/catalog/options' ) );
            this.tvaRate = Number( options.company.tva_rate || 0 );
            const tvaOn = options.company.tva_on || {};
            this.form.apply_tva = !! ( this.type === 'delivery' ? tvaOn.delivery : tvaOn.invoices );
            this.form.due_date = addDaysIso( options.company.invoice_due_days || 30 );
            const source = this.id || this.props.copy;
            if ( source ) {
                const document = await api( 'get', url( `/api/hdental/virtual/${source}` ) );
                this.customer = document.customer;
                Object.assign( this.form, {
                    customer_id: document.customer.id,
                    issue_date: this.id ? document.issue_date : todayIso(),
                    due_date: this.id ? ( document.due_date || this.form.due_date ) : this.form.due_date,
                    delivery_address: document.delivery_address || '',
                    recipient_name: document.recipient_name || '',
                    driver_name: document.driver_name || '',
                    notes: document.notes || '',
                    discount_type: document.discount_type,
                    discount_value: document.discount_value,
                    apply_tva: Number( document.tax_rate ) > 0,
                    paid: this.id ? document.paid : 0,
                } );
                this.docRate = this.id ? Number( document.tax_rate || 0 ) : 0;
                this.lines = document.items.map( item => ( { ...item } ) );
            }
        } catch ( error ) {
            notifyError( error );
        } finally {
            this.booting = false;
        }
    },
    methods: {
        url, money, number,
        round( value: number ) {
            return Math.round( ( Number( value ) || 0 ) * 100 ) / 100;
        },
        lineTotal( line ) {
            const gross = ( Number( line.quantity ) || 0 ) * ( Number( line.unit_price ) || 0 );
            return this.round( gross - gross * Math.min( 100, Math.max( 0, Number( line.discount_percentage ) || 0 ) ) / 100 );
        },
        addProduct( product ) {
            const existing = this.lines.find( line => line.unit_quantity_id === product.unit_quantity_id );
            if ( existing ) {
                existing.quantity += 1;
                return;
            }
            this.lines.push( {
                product_id: product.product_id,
                unit_quantity_id: product.unit_quantity_id,
                unit_id: product.unit_id,
                name: product.name,
                sku: product.sku,
                unit_name: product.unit_name,
                stock: product.stock,
                quantity: 1,
                unit_price: product.sale_price,
                discount_percentage: 0,
            } );
        },
        async save() {
            this.tried = true;
            if ( ! this.form.customer_id ) {
                notifyError( { message: 'Veuillez sélectionner un client.' } );
                return;
            }
            if ( ! this.lines.some( line => Number( line.quantity ) > 0 ) ) {
                notifyError( { message: 'Ajoutez au moins un produit avec une quantité.' } );
                return;
            }
            this.saving = true;
            const payload = {
                ...this.form,
                type: this.type,
                items: this.lines.map( line => ( {
                    product_id: line.product_id,
                    unit_quantity_id: line.unit_quantity_id,
                    unit_id: line.unit_id,
                    name: line.name,
                    quantity: Number( line.quantity || 0 ),
                    unit_price: Number( line.unit_price || 0 ),
                    discount_percentage: Number( line.discount_percentage || 0 ),
                } ) ),
            };
            try {
                const result = this.id
                    ? await api( 'put', url( `/api/hdental/virtual/${this.id}` ), payload )
                    : await api( 'post', url( '/api/hdental/virtual' ), payload );
                notifySuccess( result.message );
                window.location.href = url( `/dashboard/virtuel/${result.data.id}` );
            } catch ( error ) {
                notifyError( error );
                this.saving = false;
            }
        },
    },
};
</script>
<style scoped>
.virtual-accent { background: #d91c1c !important; border-color: #d91c1c !important; }
</style>
