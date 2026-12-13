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
                    <div v-if="revising" class="mb-4 rounded-xl bg-[#fff8eb] border border-[#ffe3b3] px-4 py-3 text-sm text-[#7a4a00]">
                        <i class="las la-history text-[#f0600a]"></i>
                        <template v-if="mode === 'invoice'">Vous modifiez une facture émise : le stock, les paiements, la comptabilité et les bons de livraison liés seront ajustés, et la modification sera gardée dans l'historique avec son motif.</template>
                        <template v-else>Vous modifiez un bon de livraison validé : seules les différences de quantités bougent le stock{{ linkedInvoice ? ', et la facture ' + linkedInvoice + ' pourra être mise à jour' : '' }}. La modification est gardée dans l'historique avec son motif.</template>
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
                                    <th class="num w-[140px]">Prix unitaire{{ effectiveRate > 0 ? ' HT' : '' }}</th>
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
                                        <td class="num"><input type="number" min="0" :max="sourceLines && ! form.order_id ? line.quantity_remaining : undefined" step="1" class="hd-input sm text-right" :class="{ 'hd-input-warning': sourceLines && form.order_id && Number( line.quantity_delivered ) > Number( line.quantity_remaining ) }" v-model.number="line.quantity_delivered" aria-label="Quantité à livrer" /></td>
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
                        <div v-if="totals.discount > 0 || effectiveRate <= 0" class="flex justify-between"><dt class="hd-muted">Sous-total</dt><dd class="font-semibold">{{ money( totals.subtotal ) }}</dd></div>
                        <div v-if="totals.discount > 0" class="flex justify-between"><dt class="hd-muted">Remise</dt><dd class="font-semibold text-[#dc2626]">− {{ money( totals.discount ) }}</dd></div>
                        <div v-if="mode === 'invoice' && revising" class="flex justify-between items-center gap-3">
                            <dt class="hd-muted"><label for="shipping">Frais de livraison</label></dt>
                            <dd><input id="shipping" type="number" min="0" step="0.01" class="hd-input sm text-right w-32" v-model.number="form.shipping" /></dd>
                        </div>
                        <template v-if="effectiveRate > 0">
                            <div class="flex justify-between"><dt class="hd-navy font-semibold">Total HT</dt><dd class="font-semibold">{{ money( totals.withoutTax ) }}</dd></div>
                            <div class="flex justify-between"><dt class="hd-muted">TVA {{ number( effectiveRate, 2 ) }} %</dt><dd>+ {{ money( totals.tax ) }}</dd></div>
                        </template>
                        <div class="flex justify-between items-center pt-3 mt-1 hd-divider">
                            <dt class="font-bold hd-navy">{{ effectiveRate > 0 ? 'Total TTC' : ( mode === 'delivery' ? 'Total' : 'Net à payer' ) }}</dt>
                            <dd class="text-[22px] font-bold text-[#0b56f0]">{{ money( totals.total ) }}</dd>
                        </div>
                        <div v-if="tvaRate > 0 || docRate > 0" class="pt-3 mt-1 hd-divider">
                            <hd-switch v-model="form.apply_tva" :disabled="tvaLocked" :label="`TVA ${ number( docRate > 0 ? docRate : tvaRate, 2 ) } % en plus des prix`" :help="form.apply_tva ? 'Prix HT + TVA = Total TTC à payer.' : 'Document sans TVA : le total est le montant des prix.'"></hd-switch>
                        </div>
                    </dl>
                </div>

                <div v-if="mode === 'invoice' && revising && invoiceInfo" class="hd-card p-6">
                    <h2 class="hd-card-title flex items-center gap-2 mb-3"><i class="las la-money-bill-wave text-2xl text-[#0b6bff]"></i> Paiements reçus</h2>
                    <dl class="flex flex-col gap-2 text-[14px]">
                        <div class="flex justify-between"><dt class="hd-muted">Déjà encaissé</dt><dd class="font-semibold">{{ money( invoiceInfo.paid ) }}</dd></div>
                        <div class="flex justify-between"><dt class="hd-muted">Reste à payer après modification</dt><dd class="font-semibold" :class="totals.total - invoiceInfo.paid > 0 ? 'text-[#f0600a]' : 'text-[#0e9f6e]'">{{ money( Math.max( 0, totals.total - invoiceInfo.paid ) ) }}</dd></div>
                        <div v-if="invoiceInfo.paid - totals.total > 0.009" class="rounded-xl bg-[#eef4ff] border border-[#d6e4ff] px-3 py-2 text-[13px] text-[#1b266e]">
                            <i class="las la-info-circle"></i> Le client a payé {{ money( invoiceInfo.paid - totals.total ) }} de plus que le nouveau total : vous choisirez à l'enregistrement de le rembourser ou de le garder en avoir sur son compte.
                        </div>
                    </dl>
                </div>

                <div v-if="mode === 'invoice' && ! revising" class="hd-card p-6">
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
                    <template v-if="revising">
                        <button type="button" class="hd-btn primary lg w-full" :disabled="saving" @click="openRevision"><i class="las la-save"></i> Enregistrer les modifications</button>
                        <p class="hd-help text-center">Un récapitulatif s'affiche avant d'enregistrer : motif, nouveau total et documents liés.</p>
                    </template>
                    <template v-else-if="mode === 'delivery'">
                        <button type="button" class="hd-btn primary lg w-full" :disabled="saving" @click="save( 'validate' )"><i class="las la-check-circle"></i> Valider la livraison</button>
                        <button type="button" class="hd-btn lg w-full" :disabled="saving" @click="save( 'draft' )"><i class="las la-save"></i> Enregistrer en brouillon</button>
                        <p class="hd-help text-center">La validation sort les quantités du stock{{ form.order_id ? ' (déjà sorti par la facture)' : '' }}.</p>
                    </template>
                    <template v-else-if="mode === 'invoice'">
                        <button type="button" class="hd-btn primary lg w-full" :disabled="saving" @click="save( 'issue' )"><i class="las la-file-invoice"></i> Émettre la facture</button>
                        <p class="hd-help text-center">Le stock, le compte client et les paiements sont mis à jour automatiquement.</p>
                    </template>
                    <div v-if="saving" class="pt-2"><hd-spinner :size="22"></hd-spinner></div>
                </div>
            </div>
        </div>

        <hd-modal v-model="revision.open" :title="mode === 'invoice' ? 'Confirmer la modification de la facture' : 'Confirmer la modification du bon de livraison'" icon="la-history" tone="orange" size="md" :persistent="saving">
            <div v-if="revision.loading" class="py-10"><hd-spinner :size="26" label="Calcul des changements…"></hd-spinner></div>
            <div v-else class="flex flex-col gap-4 text-[14px]">
                <template v-if="revision.preview && ( mode === 'invoice' || revision.preview.invoice_update )">
                    <div v-if="mode === 'delivery'" class="rounded-xl bg-[#fff8eb] border border-[#ffe3b3] px-4 py-3 text-[#7a4a00]">
                        <i class="las la-file-invoice"></i> La facture <strong>{{ revision.preview.invoice }}</strong> sera mise à jour avec les mêmes quantités et prix.
                    </div>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2">
                        <dt class="hd-muted">Total {{ mode === 'delivery' ? 'de la facture ' : '' }}avant</dt><dd class="text-right font-semibold">{{ money( revision.preview.total_before ) }}</dd>
                        <dt class="hd-muted">Nouveau total</dt><dd class="text-right font-bold text-[#0b56f0]">{{ money( revision.preview.total_after ) }}</dd>
                        <dt class="hd-muted">Déjà encaissé</dt><dd class="text-right">{{ money( revision.preview.paid ) }}</dd>
                        <dt class="hd-muted">Reste à payer</dt><dd class="text-right font-semibold" :class="revision.preview.due_after > 0 ? 'text-[#f0600a]' : 'text-[#0e9f6e]'">{{ money( revision.preview.due_after ) }}</dd>
                    </dl>
                    <div v-if="revision.preview.give_back > 0" class="rounded-xl border border-[#d6e4ff] bg-[#f4f7ff] p-4 flex flex-col gap-3">
                        <p class="font-semibold hd-navy">Le client a déjà payé {{ money( revision.preview.give_back ) }} de plus que le nouveau total. Que faire de cette somme ?</p>
                        <label class="flex items-start gap-2 cursor-pointer">
                            <input type="radio" value="credit" v-model="revision.give_back" class="mt-1" />
                            <span><strong>Garder en avoir</strong> sur le compte du client<br><span class="hd-muted text-[13px]">Il pourra l'utiliser sur ses prochains achats (mode « compte client »).</span></span>
                        </label>
                        <label class="flex items-start gap-2 cursor-pointer">
                            <input type="radio" value="refund" v-model="revision.give_back" class="mt-1" />
                            <span><strong>Rembourser</strong> le client maintenant</span>
                        </label>
                        <div v-if="revision.give_back === 'refund'" class="pl-6">
                            <label class="hd-label">Remboursé par</label>
                            <hd-select v-model="revision.refund_method" :options="refundMethods"></hd-select>
                        </div>
                    </div>
                    <p v-if="mode === 'invoice' && revision.preview.delivery_notes && revision.preview.delivery_notes.length" class="hd-help"><i class="las la-truck"></i> Bons de livraison liés, ajustés automatiquement : {{ revision.preview.delivery_notes.join( ', ' ) }}.</p>
                </template>
                <p v-else-if="mode === 'delivery' && revision.preview && revision.preview.invoice" class="hd-help"><i class="las la-file-invoice"></i> La facture {{ revision.preview.invoice }} n'est pas modifiée par ce changement.</p>
                <div>
                    <label class="hd-label" for="revision_reason">Motif de la modification <span class="text-[#dc2626]">*</span></label>
                    <textarea id="revision_reason" rows="3" class="hd-textarea" v-model="revision.reason" placeholder="Ex. : le client a rendu une boîte, erreur de prix, quantité livrée corrigée…"></textarea>
                    <p class="hd-help mt-1">Conservé dans l'historique du document avec votre nom et la date.</p>
                </div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" :disabled="saving" @click="revision.open = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="saving || revision.loading || revision.reason.trim().length < 3" @click="saveRevision"><i class="las la-check"></i> Confirmer la modification</button>
            </template>
        </hd-modal>

        <hd-modal v-model="invoicePrompt.open" title="Facturer ce bon de livraison ?" icon="la-file-invoice" tone="blue" size="sm" persistent>
            <p class="text-[14px]">Le bon de livraison <strong>{{ invoicePrompt.code }}</strong> est enregistré et n'est pas encore facturé. Voulez-vous créer sa facture maintenant ?</p>
            <template #footer>
                <a :href="invoicePrompt.later" class="hd-btn">Plus tard</a>
                <a :href="invoicePrompt.create" class="hd-btn primary"><i class="las la-file-invoice"></i> Créer la facture</a>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSelect from './components/HdSelect.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdCustomerPicker from './components/HdCustomerPicker.vue';
import HdProductPicker from './components/HdProductPicker.vue';
import HdModal from './components/HdModal.vue';
import HdSwitch from './components/HdSwitch.vue';
import { api, url, money, number, todayIso, addDaysIso, notifyError, notifySuccess, errorMessage } from './shared';

export default {
    name: 'hd-document-editor',
    components: { HdSelect, HdPageHeader, HdSpinner, HdCustomerPicker, HdProductPicker, HdModal, HdSwitch },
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
            docRate: 0,
            tvaLocked: false,
            paymentTypes: [] as any[],
            errors: {} as Record<string, string>,
            noteStatus: 'draft',
            linkedInvoice: '',
            invoiceInfo: null as any,
            revision: { open: false, loading: false, preview: null as any, reason: '', give_back: 'credit', refund_method: 'cash-payment' },
            invoicePrompt: { open: false, code: '', create: '', later: '' },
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
                shipping: 0,
                apply_tva: false,
                notes: '',
                terms: '',
            },
            links: { newCustomer: url( '/dashboard/clients?nouveau=1' ) },
        };
    },
    computed: {
        /**
         * Changing an issued invoice or a validated delivery note (kept in the history with a reason).
         */
        revising(): boolean {
            return !! this.id && ( this.mode === 'invoice' || ( this.mode === 'delivery' && this.noteStatus !== 'draft' ) );
        },
        refundMethods() {
            return this.paymentTypes.filter( type => type.identifier !== 'account-payment' ).map( type => ({ value: type.identifier, label: type.label }) );
        },
        title() {
            const editing = !! this.id;
            return {
                quote: editing ? 'Modifier le devis' : 'Nouveau devis',
                delivery: editing ? 'Modifier le bon de livraison' : 'Nouveau bon de livraison',
                invoice: editing ? `Modifier la facture ${ this.invoiceInfo?.number || '' }`.trim() : 'Nouvelle facture',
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
                return url( { quote: `/dashboard/devis/${this.id}`, delivery: `/dashboard/bons-de-livraison/${this.id}`, invoice: `/dashboard/factures/${this.id}` }[ this.mode ] );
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
            const shipping = this.mode === 'invoice' && this.revising ? Math.max( 0, Number( this.form.shipping || 0 ) ) : 0;
            const withoutTax = this.round( subtotal - discount );
            const tax = this.effectiveRate > 0 ? this.round( withoutTax * this.effectiveRate / 100 ) : 0;
            return { subtotal, discount, withoutTax, tax, total: this.round( withoutTax + tax + shipping ) };
        },
        /**
         * TVA added on top of the HT prices (0 when the document has none).
         */
        effectiveRate(): number {
            if ( ! this.form.apply_tva ) {
                return 0;
            }
            return this.docRate > 0 ? this.docRate : this.tvaRate;
        },
    },
    async mounted() {
        try {
            const options = await api( 'get', url( '/api/hdental/catalog/options' ) );
            this.paymentTypes = options.payment_types;
            this.tvaRate = Number( options.company.tva_rate || 0 );
            const tvaOn = options.company.tva_on || {};
            this.form.apply_tva = !! { quote: tvaOn.quotes, delivery: tvaOn.delivery, invoice: tvaOn.invoices }[ this.mode ];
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
                    apply_tva: Number( quote.tax_rate ) > 0,
                });
                this.docRate = Number( quote.tax_rate || 0 );
                this.lines = quote.items.map( item => ({ ...item }) );
            }

            if ( this.mode === 'invoice' && this.id ) {
                const invoice = await api( 'get', url( `/api/hdental/invoices/${this.id}` ) );
                this.invoiceInfo = invoice;
                this.customer = invoice.customer;
                this.customerLocked = true;
                Object.assign( this.form, {
                    customer_id: invoice.customer.id,
                    issue_date: invoice.issue_date,
                    due_date: invoice.due_date || invoice.issue_date,
                    discount_type: invoice.discount_type === 'flat' ? 'flat' : 'percentage',
                    discount_value: invoice.discount_type === 'flat' ? invoice.discount : invoice.discount_percentage,
                    shipping: invoice.shipping || 0,
                    notes: invoice.notes || '',
                    apply_tva: Number( invoice.tax?.tax_rate || 0 ) > 0,
                });
                this.docRate = Number( invoice.tax?.tax_rate || 0 );
                this.lines = invoice.items.map( item => ({ ...item }) );
                this.sourceLabel = `Facture ${invoice.number} du ${invoice.issue_date}`;
                if ( ! invoice.editable ) {
                    this.linesLocked = true;
                    notifyError( { message: 'Cette facture ne peut pas être modifiée (annulée ou avec des produits retournés).' } );
                }
            }

            if ( this.mode === 'delivery' && this.id ) {
                const note = await api( 'get', url( `/api/hdental/delivery-notes/${this.id}` ) );
                this.noteStatus = note.status;
                this.linkedInvoice = note.invoice?.number || '';
                this.customer = note.customer;
                this.customerLocked = !! ( note.quote_id || note.order_id || note.status !== 'draft' );
                Object.assign( this.form, {
                    customer_id: note.customer.id,
                    quote_id: note.quote_id,
                    order_id: note.order_id,
                    delivery_date: note.delivery_date,
                    delivery_address: note.delivery_address || '',
                    recipient_name: note.recipient_name || '',
                    driver_name: note.driver_name || '',
                    notes: note.notes || '',
                    apply_tva: Number( note.tax?.tax_rate || 0 ) > 0,
                });
                this.docRate = Number( note.tax?.tax_rate || 0 );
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
                this.form.apply_tva = Number( quote.tax_rate ) > 0;
                this.docRate = Number( quote.tax_rate || 0 );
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
            const params = ( this.form.quote_id ? `quote_id=${this.form.quote_id}` : `order_id=${this.form.order_id}` ) + ( this.id ? `&ignore=${this.id}` : '' );
            const source = await api( 'get', url( `/api/hdental/delivery-notes/source-lines?${params}` ) );
            this.sourceLines = true;
            this.customerLocked = true;
            if ( source.customer ) {
                this.customer = source.customer;
                this.form.customer_id = source.customer.id;
            }
            this.sourceLabel = source.quote ? `Livraison du devis ${source.quote.code}` : ( source.order ? `Livraison de la facture ${source.order.code}` : '' );
            if ( ! this.id && source.tax_rate !== null && source.tax_rate !== undefined ) {
                this.form.apply_tva = Number( source.tax_rate ) > 0;
                this.docRate = Number( source.tax_rate || 0 );
            }
            this.lines = source.items.map( item => {
                const current = existing.find( e => e.source_item_id === item.source_item_id );
                if ( current ) {
                    return { ...item, quantity_delivered: current.quantity_delivered, quantity_remaining: item.quantity_remaining + 0 };
                }
                /**
                 * Editing an existing note: lines it did not deliver start at zero.
                 */
                return existing.length ? { ...item, quantity_delivered: 0 } : { ...item };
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
            if ( this.mode === 'delivery' && this.sourceLines && ! ( this.revising && this.form.order_id ) ) {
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
        invoicePayload() {
            return {
                issue_date: this.form.issue_date,
                due_date: this.form.due_date,
                discount_type: this.form.discount_type,
                discount_value: this.form.discount_value,
                shipping: this.form.shipping,
                notes: this.form.notes,
                apply_tva: this.form.apply_tva,
                items: this.lines.map( line => ({
                    order_product_id: line.order_product_id || null,
                    product_id: line.product_id,
                    unit_quantity_id: line.unit_quantity_id,
                    unit_id: line.unit_id,
                    name: line.name,
                    quantity: Number( line.quantity || 0 ),
                    unit_price: Number( line.unit_price || 0 ),
                    discount_percentage: Number( line.discount_percentage || 0 ),
                }) ),
            };
        },
        deliveryPayload() {
            return {
                ...this.form,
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
        },
        /**
         * Shows what the change implies (new total, money to give back, linked documents) and asks for a reason.
         */
        async openRevision() {
            if ( this.saving || ! this.validate() ) {
                return;
            }
            Object.assign( this.revision, { open: true, loading: true, preview: null } );
            try {
                this.revision.preview = this.mode === 'invoice'
                    ? await api( 'post', url( `/api/hdental/invoices/${this.id}/revision-preview` ), this.invoicePayload() )
                    : await api( 'post', url( `/api/hdental/delivery-notes/${this.id}/revision-preview` ), this.deliveryPayload() );
                if ( this.refundMethods.length && ! this.refundMethods.find( method => method.value === this.revision.refund_method ) ) {
                    this.revision.refund_method = this.refundMethods[ 0 ].value;
                }
            } catch ( error ) {
                this.revision.open = false;
                notifyError( { message: errorMessage( error ) } );
            } finally {
                this.revision.loading = false;
            }
        },
        async saveRevision() {
            if ( this.saving ) {
                return;
            }
            this.saving = true;
            const preview = this.revision.preview || {};
            const extra = {
                reason: this.revision.reason.trim(),
                give_back: preview.give_back > 0 ? this.revision.give_back : null,
                refund_method: this.revision.give_back === 'refund' ? this.revision.refund_method : null,
            };
            try {
                if ( this.mode === 'invoice' ) {
                    const result = await api( 'put', url( `/api/hdental/invoices/${this.id}` ), { ...this.invoicePayload(), ...extra } );
                    notifySuccess( result.message );
                    window.location.href = url( `/dashboard/factures/${this.id}` );
                    return;
                }
                const result = await api( 'put', url( `/api/hdental/delivery-notes/${this.id}` ), { ...this.deliveryPayload(), ...extra, update_invoice: !! preview.invoice_update } );
                notifySuccess( result.message );
                this.revision.open = false;
                if ( result.data.can_invoice ) {
                    Object.assign( this.invoicePrompt, {
                        open: true,
                        code: result.data.code,
                        create: url( `/dashboard/factures/nouvelle?delivery_note_ids=${this.id}` ),
                        later: url( `/dashboard/bons-de-livraison/${this.id}` ),
                    });
                    this.saving = false;
                    return;
                }
                window.location.href = url( `/dashboard/bons-de-livraison/${this.id}` );
            } catch ( error ) {
                notifyError( { message: errorMessage( error ) } );
                this.saving = false;
            }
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
                            apply_tva: this.form.apply_tva,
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
                            apply_tva: this.form.apply_tva,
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
