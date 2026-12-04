<template>
    <div>
        <hd-page-header :title="title" :subtitle="subtitle" :breadcrumb="breadcrumb">
            <template #actions>
                <a :href="backUrl" class="hd-btn"><i class="las la-arrow-left"></i> Retour</a>
            </template>
        </hd-page-header>

        <div v-if="booting" class="py-24"><hd-spinner :size="34" label="Chargement…"></hd-spinner></div>

        <div v-else class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <div class="xl:col-span-8 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <div class="flex items-center justify-between mb-3">
                        <h2 class="hd-card-title flex items-center gap-2"><i class="las la-user-tie text-2xl text-[#0b6bff]"></i> Client</h2>
                        <a v-if="! form.customer_id" :href="links.newCustomer" target="_blank" class="hd-link">+ Nouveau client</a>
                    </div>
                    <hd-customer-picker v-model="form.customer_id" :initial="customer" :disabled="customerLocked" :invalid="!! errors.customer_id" @selected="onCustomerSelected"></hd-customer-picker>
                    <p v-if="errors.customer_id" class="hd-error">{{ errors.customer_id }}</p>
                    <p v-if="sourceLabel" class="hd-help mt-3"><i class="las la-link"></i> {{ sourceLabel }}</p>
                </div>

                <div class="hd-card p-6">
                    <div class="flex items-center justify-between mb-4 gap-3 flex-wrap">
                        <h2 class="hd-card-title flex items-center gap-2"><i class="las la-list text-2xl text-[#0b6bff]"></i> {{ mode === 'delivery' ? 'Articles livrés' : 'Produits' }}</h2>
                        <span class="text-sm hd-muted">{{ lines.length }} ligne(s)</span>
                    </div>
                    <div v-if="! linesLocked && ! sourceLines" class="mb-4">
                        <hd-product-picker @selected="addProduct"></hd-product-picker>
                    </div>
                    <div v-if="linesLocked" class="mb-4 rounded-xl bg-[#f4f7ff] border border-[#e3ebff] px-4 py-3 text-sm text-[#36406e]">
                        <i class="las la-info-circle text-[#0b6bff]"></i> Les lignes proviennent du document d'origine et ne peuvent pas être modifiées ici.
                    </div>
                    <div class="overflow-x-auto -mx-2">
                        <table class="hd-table">
                            <thead>
                                <tr v-if="mode === 'delivery'">
                                    <th>Désignation</th>
                                    <th class="num">Commandée</th>
                                    <th class="num">Déjà livrée</th>
                                    <th class="num">Reste</th>
                                    <th class="num w-[120px]">À livrer</th>
                                    <th class="num">Montant</th>
                                    <th v-if="! sourceLines"></th>
                                </tr>
                                <tr v-else>
                                    <th>Désignation</th>
                                    <th class="num w-[110px]">Qté</th>
                                    <th class="num w-[140px]">Prix unitaire</th>
                                    <th class="num w-[100px]">Remise %</th>
                                    <th class="num">Total</th>
                                    <th v-if="! linesLocked"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="( line, index ) of lines" :key="index">
                                    <td>
                                        <div class="font-semibold">{{ line.name }}</div>
                                        <div class="text-xs hd-muted">Réf. {{ line.sku || '—' }}<template v-if="line.unit_name"> · {{ line.unit_name }}</template><template v-if="line.stock !== undefined && mode !== 'quote'"> · Stock : {{ number( line.stock ) }}</template></div>
                                    </td>
                                    <template v-if="mode === 'delivery'">
                                        <td class="num">
                                            <input v-if="! sourceLines" type="number" min="0" step="1" class="hd-input sm text-right w-24" v-model.number="line.quantity_ordered" aria-label="Quantité commandée" />
                                            <span v-else>{{ number( line.quantity_ordered, 3 ) }}</span>
                                        </td>
                                        <td class="num hd-muted">{{ number( line.quantity_already_delivered || 0, 3 ) }}</td>
                                        <td class="num" :class="remaining( line ) > 0 ? 'text-[#f0600a] font-semibold' : 'text-[#0e9f6e]'">{{ number( remaining( line ), 3 ) }}</td>
                                        <td class="num"><input type="number" min="0" :max="sourceLines ? line.quantity_remaining : undefined" step="1" class="hd-input sm text-right" v-model.number="line.quantity_delivered" aria-label="Quantité à livrer" /></td>
                                        <td class="num font-semibold">{{ money( lineTotal( line.quantity_delivered, line.unit_price, line.discount_percentage ) ) }}</td>
                                        <td v-if="! sourceLines" class="num"><button type="button" class="hd-btn sm ghost" @click="removeLine( index )" aria-label="Supprimer la ligne"><i class="las la-trash text-[#dc2626]"></i></button></td>
                                    </template>
                                    <template v-else>
                                        <td class="num"><input type="number" min="1" step="1" class="hd-input sm text-right" v-model.number="line.quantity" :disabled="linesLocked" aria-label="Quantité" /></td>
                                        <td class="num"><input type="number" min="0" step="0.01" class="hd-input sm text-right" v-model.number="line.unit_price" :disabled="linesLocked" aria-label="Prix unitaire" /></td>
                                        <td class="num"><input type="number" min="0" max="100" step="0.5" class="hd-input sm text-right" v-model.number="line.discount_percentage" :disabled="linesLocked" aria-label="Remise en pourcentage" /></td>
                                        <td class="num font-semibold">{{ money( lineTotal( line.quantity, line.unit_price, line.discount_percentage ) ) }}</td>
                                        <td v-if="! linesLocked" class="num"><button type="button" class="hd-btn sm ghost" @click="removeLine( index )" aria-label="Supprimer la ligne"><i class="las la-trash text-[#dc2626]"></i></button></td>
                                    </template>
                                </tr>
                            </tbody>
                        </table>
                        <div v-if="lines.length === 0" class="hd-empty"><i class="las la-barcode"></i>Recherchez un produit par nom, référence ou code-barres pour l'ajouter.</div>
                    </div>
                    <p v-if="errors.items" class="hd-error">{{ errors.items }}</p>
                </div>
            </div>

            <div class="xl:col-span-4 flex flex-col gap-5">
                <div class="hd-card p-6 flex flex-col gap-4">
                    <h2 class="hd-card-title flex items-center gap-2"><i class="las la-calendar text-2xl text-[#0b6bff]"></i> Informations</h2>
                    <template v-if="mode === 'quote'">
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hd-label" for="issue_date">Date du devis</label><input id="issue_date" type="date" class="hd-input" v-model="form.issue_date" /></div>
                            <div><label class="hd-label" for="valid_until">Valable jusqu'au</label><input id="valid_until" type="date" class="hd-input" v-model="form.valid_until" /></div>
                        </div>
                    </template>
                    <template v-if="mode === 'invoice'">
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hd-label" for="inv_issue">Date d'émission</label><input id="inv_issue" type="date" class="hd-input" v-model="form.issue_date" /></div>
                            <div><label class="hd-label" for="inv_due">Échéance</label><input id="inv_due" type="date" class="hd-input" v-model="form.due_date" /></div>
                        </div>
                    </template>
                    <template v-if="mode === 'delivery'">
                        <div><label class="hd-label" for="delivery_date">Date de livraison</label><input id="delivery_date" type="date" class="hd-input" v-model="form.delivery_date" /></div>
                        <div><label class="hd-label" for="delivery_address">Adresse de livraison</label><input id="delivery_address" class="hd-input" v-model="form.delivery_address" placeholder="Adresse du cabinet / clinique" /></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hd-label" for="recipient">Réceptionnaire</label><input id="recipient" class="hd-input" v-model="form.recipient_name" placeholder="Nom" /></div>
                            <div><label class="hd-label" for="driver">Livreur</label><input id="driver" class="hd-input" v-model="form.driver_name" placeholder="Nom" /></div>
                        </div>
                    </template>
                    <div>
                        <label class="hd-label" for="notes">{{ mode === 'delivery' ? 'Observations' : 'Notes' }}</label>
                        <textarea id="notes" rows="3" class="hd-textarea" v-model="form.notes" placeholder="Visible sur le document PDF"></textarea>
                    </div>
                    <div v-if="mode === 'quote'">
                        <label class="hd-label" for="terms">Conditions</label>
                        <textarea id="terms" rows="3" class="hd-textarea" v-model="form.terms"></textarea>
                    </div>
                </div>

                <div class="hd-card p-6">
                    <h2 class="hd-card-title flex items-center gap-2 mb-4"><i class="las la-calculator text-2xl text-[#0b6bff]"></i> Totaux</h2>
                    <div v-if="mode !== 'delivery' && ! linesLocked" class="grid grid-cols-5 gap-2 mb-4">
                        <div class="col-span-2">
                            <label class="hd-label">Remise</label>
                            <div class="hd-segment w-full !flex">
                                <button type="button" class="flex-1 justify-center" :class="{ active: form.discount_type === 'percentage' }" @click="form.discount_type = 'percentage'">%</button>
                                <button type="button" class="flex-1 justify-center" :class="{ active: form.discount_type === 'flat' }" @click="form.discount_type = 'flat'">DA</button>
                            </div>
                        </div>
                        <div class="col-span-3">
                            <label class="hd-label" for="discount_value">Valeur</label>
                            <input id="discount_value" type="number" min="0" step="0.01" class="hd-input text-right" v-model.number="form.discount_value" />
                        </div>
                    </div>
                    <dl class="flex flex-col gap-2 text-[14px]">
                        <div class="flex justify-between"><dt class="hd-muted">Sous-total</dt><dd class="font-semibold">{{ money( totals.subtotal ) }}</dd></div>
                        <div v-if="totals.discount > 0" class="flex justify-between"><dt class="hd-muted">Remise</dt><dd class="font-semibold text-[#dc2626]">− {{ money( totals.discount ) }}</dd></div>
                        <template v-if="tvaRate > 0">
                            <div class="flex justify-between"><dt class="hd-muted">Total HT</dt><dd>{{ money( totals.withoutTax ) }}</dd></div>
                            <div class="flex justify-between"><dt class="hd-muted">TVA {{ tvaRate }} % (incluse)</dt><dd>{{ money( totals.tax ) }}</dd></div>
                        </template>
                        <div class="flex justify-between items-center pt-3 mt-1 hd-divider">
                            <dt class="font-bold hd-navy">{{ tvaRate > 0 ? 'Total TTC' : 'Net à payer' }}</dt>
                            <dd class="text-[22px] font-bold text-[#0b56f0]">{{ money( totals.total ) }}</dd>
                        </div>
                    </dl>
                </div>

                <div v-if="mode === 'invoice'" class="hd-card p-6">
                    <h2 class="hd-card-title flex items-center gap-2 mb-1"><i class="las la-money-bill-wave text-2xl text-[#0b6bff]"></i> Encaissement</h2>
                    <p class="hd-card-subtitle mb-4">Facultatif : enregistrez un acompte ou le paiement total maintenant.</p>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="hd-label">Mode</label>
                            <hd-select v-model="payment.identifier" :options="paymentTypes.map( type => ({ value: type.identifier, label: type.label }) )"></hd-select>
                        </div>
                        <div>
                            <label class="hd-label" for="pay_value">Montant</label>
                            <input id="pay_value" type="number" min="0" step="0.01" class="hd-input text-right" v-model.number="payment.value" placeholder="0" />
                        </div>
                    </div>
                    <div class="flex gap-2 mt-2">
                        <button type="button" class="hd-btn sm soft" @click="payment.value = totals.total">Tout payer</button>
                        <button type="button" class="hd-btn sm ghost" @click="payment.value = 0">Aucun</button>
                    </div>
                    <div v-if="payment.identifier !== 'cash-payment' && payment.value > 0" class="grid grid-cols-2 gap-3 mt-3">
                        <div><label class="hd-label" for="pay_ref">{{ payment.identifier === 'cheque-payment' ? 'N° de chèque' : 'Référence' }}</label><input id="pay_ref" class="hd-input" v-model="payment.reference" /></div>
                        <div><label class="hd-label" for="pay_bank">Banque</label><input id="pay_bank" class="hd-input" v-model="payment.bank" /></div>
                    </div>
                </div>

                <div class="hd-card p-5 flex flex-col gap-2">
                    <template v-if="mode === 'quote'">
                        <button type="button" class="hd-btn primary lg w-full" :disabled="saving" @click="save( 'sent' )"><i class="las la-paper-plane"></i> Enregistrer et marquer envoyé</button>
                        <button type="button" class="hd-btn lg w-full" :disabled="saving" @click="save( 'draft' )"><i class="las la-save"></i> Enregistrer en brouillon</button>
                    </template>
                    <template v-if="mode === 'delivery'">
                        <button type="button" class="hd-btn primary lg w-full" :disabled="saving" @click="save( 'validate' )"><i class="las la-check-circle"></i> Valider la livraison</button>
                        <button type="button" class="hd-btn lg w-full" :disabled="saving" @click="save( 'draft' )"><i class="las la-save"></i> Enregistrer en brouillon</button>
                        <p class="hd-help text-center">La validation sort les quantités du stock{{ form.order_id ? ' (déjà sorti par la facture)' : '' }}.</p>
                    </template>
                    <template v-if="mode === 'invoice'">
                        <button type="button" class="hd-btn primary lg w-full" :disabled="saving" @click="save( 'issue' )"><i class="las la-file-invoice"></i> Émettre la facture</button>
                        <p class="hd-help text-center">Le stock, le compte client et les paiements sont mis à jour automatiquement.</p>
                    </template>
                    <div v-if="saving" class="pt-2"><hd-spinner :size="22"></hd-spinner></div>
                </div>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdCustomerPicker from './components/HdCustomerPicker.vue';
import HdProductPicker from './components/HdProductPicker.vue';
import { api, url, money, number, todayIso, addDaysIso, notifyError, notifySuccess, errorMessage } from './shared';

export default {
    name: 'hd-document-editor',
    components: { HdSelect, HdPageHeader, HdSpinner, HdCustomerPicker, HdProductPicker },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const mode = this.props.mode || 'quote';
        return {
            mode,
            id: this.props.id || null,
            booting: true,
            saving: false,
            customer: null as any,
            customerLocked: false,
            linesLocked: false,
            sourceLines: false,
            sourceLabel: '',
            tvaRate: 0,
            paymentTypes: [] as any[],
            errors: {} as Record<string, string>,
            lines: [] as any[],
            payment: { identifier: 'cash-payment', value: 0, reference: '', bank: '' },
            form: {
                customer_id: this.props.customer_id ? Number( this.props.customer_id ) : null,
                quote_id: this.props.quote_id ? Number( this.props.quote_id ) : null,
                order_id: this.props.order_id ? Number( this.props.order_id ) : null,
                delivery_note_ids: ( this.props.delivery_note_ids || [] ).map( Number ),
                issue_date: todayIso(),
                valid_until: addDaysIso( 30 ),
                due_date: addDaysIso( 30 ),
                delivery_date: todayIso(),
                delivery_address: '',
                recipient_name: '',
                driver_name: '',
                discount_type: 'percentage',
                discount_value: 0,
                notes: '',
                terms: '',
            },
            links: { newCustomer: url( '/dashboard/clients?nouveau=1' ) },
        };
    },
    computed: {
        title() {
            const editing = !! this.id;
            return {
                quote: editing ? 'Modifier le devis' : 'Nouveau devis',
                delivery: editing ? 'Modifier le bon de livraison' : 'Nouveau bon de livraison',
                invoice: 'Nouvelle facture',
            }[ this.mode ];
        },
        subtitle() {
            return {
                quote: 'Proposition multi-produits avec remises, validité et conditions.',
                delivery: 'Livraison totale ou partielle, avec zones de signature sur le PDF.',
                invoice: 'Facture client avec échéance et paiements partiels.',
            }[ this.mode ];
        },
        breadcrumb() {
            const map = {
                quote: { label: 'Devis', url: url( '/dashboard/devis' ) },
                delivery: { label: 'Bons de livraison', url: url( '/dashboard/bons-de-livraison' ) },
                invoice: { label: 'Factures', url: url( '/dashboard/factures' ) },
            };
            return [ map[ this.mode ], { label: this.title } ];
        },
        backUrl() {
            if ( this.id ) {
                return url( this.mode === 'quote' ? `/dashboard/devis/${this.id}` : `/dashboard/bons-de-livraison/${this.id}` );
            }
            return { quote: url( '/dashboard/devis' ), delivery: url( '/dashboard/bons-de-livraison' ), invoice: url( '/dashboard/factures' ) }[ this.mode ];
        },
        totals() {
            const quantityKey = this.mode === 'delivery' ? 'quantity_delivered' : 'quantity';
            const subtotal = this.round( this.lines.reduce( ( sum, line ) => sum + this.lineTotal( line[ quantityKey ], line.unit_price, line.discount_percentage ), 0 ) );
            let discount = 0;
            if ( this.mode !== 'delivery' ) {
                discount = this.form.discount_type === 'flat'
                    ? Math.min( subtotal, Math.max( 0, Number( this.form.discount_value || 0 ) ) )
                    : this.round( subtotal * Math.min( 100, Math.max( 0, Number( this.form.discount_value || 0 ) ) ) / 100 );
            }
            const total = this.round( subtotal - discount );
            const withoutTax = this.tvaRate > 0 ? this.round( total / ( 1 + this.tvaRate / 100 ) ) : total;
            return { subtotal, discount, total, withoutTax, tax: this.round( total - withoutTax ) };
        },
    },
    async mounted() {
        try {
            const options = await api( 'get', url( '/api/hdental/catalog/options' ) );
            this.paymentTypes = options.payment_types;
            this.tvaRate = Number( options.company.tva_rate || 0 );
            this.form.valid_until = addDaysIso( options.company.quote_validity_days || 30 );
            this.form.due_date = addDaysIso( options.company.invoice_due_days || 30 );
            this.form.terms = options.company.quote_terms || '';
            if ( this.paymentTypes.length && ! this.paymentTypes.find( t => t.identifier === this.payment.identifier ) ) {
                this.payment.identifier = this.paymentTypes[ 0 ].identifier;
            }
            await this.boot();
        } catch ( error ) {
            notifyError( error );
        } finally {
            this.booting = false;
        }
    },
    methods: {
        money,
        number,
        round( value: number ) {
            return Math.round( ( Number( value ) || 0 ) * 100 ) / 100;
        },
        lineTotal( quantity: number, price: number, discount: number ) {
            const gross = ( Number( quantity ) || 0 ) * ( Number( price ) || 0 );
            return this.round( gross - gross * Math.min( 100, Math.max( 0, Number( discount ) || 0 ) ) / 100 );
        },
        remaining( line ) {
            const base = this.sourceLines ? Number( line.quantity_remaining || 0 ) : Number( line.quantity_ordered || 0 );
            return Math.max( 0, base - Number( line.quantity_delivered || 0 ) );
        },
        async boot() {
            if ( this.mode === 'quote' && this.id ) {
                const quote = await api( 'get', url( `/api/hdental/quotes/${this.id}` ) );
                this.customer = quote.customer;
                Object.assign( this.form, {
                    customer_id: quote.customer.id,
                    issue_date: quote.issue_date,
                    valid_until: quote.valid_until,
                    discount_type: quote.discount_type,
                    discount_value: quote.discount_value,
                    notes: quote.notes || '',
                    terms: quote.terms || '',
                });
                this.lines = quote.items.map( item => ({ ...item }) );
            }

            if ( this.mode === 'delivery' && this.id ) {
                const note = await api( 'get', url( `/api/hdental/delivery-notes/${this.id}` ) );
                this.customer = note.customer;
                this.customerLocked = !! ( note.quote_id || note.order_id );
                Object.assign( this.form, {
                    customer_id: note.customer.id,
                    quote_id: note.quote_id,
                    order_id: note.order_id,
                    delivery_date: note.delivery_date,
                    delivery_address: note.delivery_address || '',
                    recipient_name: note.recipient_name || '',
                    driver_name: note.driver_name || '',
                    notes: note.notes || '',
                });
                if ( note.quote_id || note.order_id ) {
                    await this.loadSourceLines( note.items );
                } else {
                    this.lines = note.items.map( item => ({ ...item }) );
                }
            }

            if ( this.mode === 'delivery' && ! this.id && ( this.form.quote_id || this.form.order_id ) ) {
                await this.loadSourceLines();
            }

            if ( this.mode === 'invoice' && this.form.quote_id ) {
                const quote = await api( 'get', url( `/api/hdental/quotes/${this.form.quote_id}` ) );
                this.customer = quote.customer;
                this.customerLocked = true;
                this.linesLocked = true;
                this.form.customer_id = quote.customer.id;
                this.form.discount_type = quote.discount_type;
                this.form.discount_value = quote.discount_value;
                this.lines = quote.items.map( item => ({ ...item }) );
                this.sourceLabel = `Facture issue du devis ${quote.code}`;
            }

            if ( this.mode === 'invoice' && this.form.delivery_note_ids.length ) {
                const notes = await Promise.all( this.form.delivery_note_ids.map( id => api( 'get', url( `/api/hdental/delivery-notes/${id}` ) ) ) );
                this.customer = notes[ 0 ].customer;
                this.customerLocked = true;
                this.linesLocked = true;
                this.form.customer_id = notes[ 0 ].customer.id;
                this.lines = notes.flatMap( ( note: any ) => note.items.filter( item => item.quantity_delivered > 0 ).map( item => ({ ...item, quantity: item.quantity_delivered }) ) );
                this.sourceLabel = `Facturation des bons de livraison : ${notes.map( ( n: any ) => n.code ).join( ', ' )}`;
            }
        },
        async loadSourceLines( existing: any[] = [] ) {
            const params = this.form.quote_id ? `quote_id=${this.form.quote_id}` : `order_id=${this.form.order_id}`;
            const source = await api( 'get', url( `/api/hdental/delivery-notes/source-lines?${params}` ) );
            this.sourceLines = true;
            this.customerLocked = true;
            if ( source.customer ) {
                this.customer = source.customer;
                this.form.customer_id = source.customer.id;
            }
            this.sourceLabel = source.quote ? `Livraison du devis ${source.quote.code}` : ( source.order ? `Livraison de la facture ${source.order.code}` : '' );
            this.lines = source.items.map( item => {
                const current = existing.find( e => e.source_item_id === item.source_item_id );
                if ( current ) {
                    return { ...item, quantity_delivered: current.quantity_delivered, quantity_remaining: item.quantity_remaining + 0 };
                }
                return { ...item };
            });
        },
        onCustomerSelected( customer ) {
            this.customer = customer;
            delete this.errors.customer_id;
        },
        addProduct( product ) {
            const existing = this.lines.find( line => line.unit_quantity_id === product.unit_quantity_id );
            if ( existing ) {
                if ( this.mode === 'delivery' ) {
                    existing.quantity_delivered += 1;
                    existing.quantity_ordered = Math.max( existing.quantity_ordered, existing.quantity_delivered );
                } else {
                    existing.quantity += 1;
                }
                return;
            }
            this.lines.push({
                product_id: product.product_id,
                unit_quantity_id: product.unit_quantity_id,
                unit_id: product.unit_id,
                name: product.name,
                sku: product.sku,
                unit_name: product.unit_name,
                stock: product.stock,
                quantity: 1,
                quantity_ordered: 1,
                quantity_delivered: 1,
                unit_price: product.sale_price,
                discount_percentage: 0,
            });
            delete this.errors.items;
        },
        removeLine( index: number ) {
            this.lines.splice( index, 1 );
        },
        validate(): boolean {
            this.errors = {};
            if ( ! this.form.customer_id ) {
                this.errors.customer_id = 'Veuillez sélectionner un client.';
            }
            const quantityKey = this.mode === 'delivery' ? 'quantity_delivered' : 'quantity';
            if ( this.lines.filter( line => Number( line[ quantityKey ] ) > 0 ).length === 0 ) {
                this.errors.items = this.mode === 'delivery' ? 'Indiquez au moins une quantité à livrer.' : 'Ajoutez au moins un produit avec une quantité.';
            }
            if ( this.mode === 'delivery' && this.sourceLines ) {
                const over = this.lines.find( line => Number( line.quantity_delivered ) > Number( line.quantity_remaining ) + 0.00001 );
                if ( over ) {
                    this.errors.items = `La quantité à livrer de « ${over.name} » dépasse le reste à livrer (${number( over.quantity_remaining, 3 )}).`;
                }
            }
            if ( Object.keys( this.errors ).length ) {
                notifyError( { message: Object.values( this.errors )[ 0 ] } );
                return false;
            }
            return true;
        },
        async save( action: string ) {
            if ( this.saving || ! this.validate() ) {
                return;
            }
            this.saving = true;
            try {
                if ( this.mode === 'quote' ) {
                    const payload = {
                        ...this.form,
                        status: action === 'sent' ? 'sent' : 'draft',
                        items: this.lines.map( line => ({
                            product_id: line.product_id,
                            unit_quantity_id: line.unit_quantity_id,
                            unit_id: line.unit_id,
                            name: line.name,
                            quantity: line.quantity,
                            unit_price: line.unit_price,
                            discount_percentage: line.discount_percentage || 0,
                        }) ),
                    };
                    const result = this.id
                        ? await api( 'put', url( `/api/hdental/quotes/${this.id}` ), payload )
                        : await api( 'post', url( '/api/hdental/quotes' ), payload );
                    if ( this.id && action === 'sent' ) {
                        await api( 'post', url( `/api/hdental/quotes/${this.id}/status` ), { status: 'sent' } ).catch( () => null );
                    }
                    notifySuccess( result.message );
                    window.location.href = url( `/dashboard/devis/${result.data.id}` );
                }

                if ( this.mode === 'delivery' ) {
                    const payload = {
                        ...this.form,
                        validate: action === 'validate',
                        items: this.lines.map( line => ({
                            source_item_id: line.source_item_id || null,
                            product_id: line.product_id,
                            unit_quantity_id: line.unit_quantity_id,
                            unit_id: line.unit_id,
                            name: line.name,
                            quantity_ordered: line.quantity_ordered,
                            quantity_delivered: Number( line.quantity_delivered || 0 ),
                            unit_price: line.unit_price,
                            discount_percentage: line.discount_percentage || 0,
                        }) ),
                    };
                    const result = this.id
                        ? await api( 'put', url( `/api/hdental/delivery-notes/${this.id}` ), payload )
                        : await api( 'post', url( '/api/hdental/delivery-notes' ), payload );
                    notifySuccess( result.message );
                    window.location.href = url( `/dashboard/bons-de-livraison/${result.data.id}` );
                }

                if ( this.mode === 'invoice' ) {
                    const payments = Number( this.payment.value ) > 0 ? [ { ...this.payment, value: Number( this.payment.value ) } ] : [];
                    let result;
                    if ( this.form.delivery_note_ids.length ) {
                        result = await api( 'post', url( '/api/hdental/delivery-notes/invoice' ), {
                            delivery_note_ids: this.form.delivery_note_ids,
                            due_date: this.form.due_date,
                            payments,
                        });
                    } else {
                        result = await api( 'post', url( '/api/hdental/invoices' ), {
                            customer_id: this.form.customer_id,
                            quote_id: this.form.quote_id,
                            issue_date: this.form.issue_date,
                            due_date: this.form.due_date,
                            discount_type: this.form.discount_type,
                            discount_value: this.form.discount_value,
                            notes: this.form.notes,
                            payments,
                            items: this.lines.map( line => ({
                                product_id: line.product_id,
                                unit_quantity_id: line.unit_quantity_id,
                                unit_id: line.unit_id,
                                name: line.name,
                                quantity: line.quantity,
                                unit_price: line.unit_price,
                                discount_percentage: line.discount_percentage || 0,
                            }) ),
                        });
                    }
                    notifySuccess( result.message );
                    window.location.href = url( `/dashboard/factures/${result.data.order_id}` );
                }
            } catch ( error ) {
                notifyError( { message: errorMessage( error ) } );
                this.saving = false;
            }
        },
    },
};
</script>
