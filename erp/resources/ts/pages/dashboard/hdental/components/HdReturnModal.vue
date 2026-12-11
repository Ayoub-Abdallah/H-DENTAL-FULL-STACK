<template>
    <hd-modal :model-value="modelValue" :title="title" subtitle="Les articles en bon état reviennent en stock automatiquement." size="lg" icon="la-undo-alt" tone="purple" :persistent="saving" @update:model-value="$emit( 'update:modelValue', $event )">
        <div class="flex flex-col gap-4">
            <div class="rounded-xl border border-[#e6ecfa] overflow-hidden">
                <table class="hd-table compact">
                    <thead><tr><th>Article</th><th class="num">Facturé</th><th class="center" style="width: 150px">Rendu</th><th style="width: 170px">État</th><th class="num">Valeur</th></tr></thead>
                    <tbody>
                        <tr v-for="line of rows" :key="line.order_product_id" :class="{ 'opacity-50': line.max <= 0 }">
                            <td><div class="hd-cell-main">{{ line.name }}</div><div class="hd-cell-sub">{{ money( line.unit_value ) }} / {{ line.unit || 'unité' }}</div></td>
                            <td class="num">{{ number( line.max, 2 ) }}</td>
                            <td>
                                <div class="flex items-center justify-center rounded-[10px] border border-[#dbe3f6] bg-white overflow-hidden w-[128px] mx-auto">
                                    <button type="button" class="w-9 h-9 hover:bg-[#f1f5ff] disabled:opacity-40" :disabled="line.quantity <= 0" @click="line.quantity = Math.max( 0, line.quantity - 1 )" aria-label="Diminuer"><i class="las la-minus"></i></button>
                                    <input type="number" min="0" :max="line.max" step="any" v-model.number="line.quantity" class="w-12 h-9 text-center text-[13.5px] font-semibold outline-none" :disabled="line.max <= 0" aria-label="Quantité rendue" @blur="line.quantity = Math.min( line.max, Math.max( 0, Number( line.quantity ) || 0 ) )" />
                                    <button type="button" class="w-9 h-9 hover:bg-[#f1f5ff] disabled:opacity-40" :disabled="line.quantity >= line.max" @click="line.quantity = Math.min( line.max, line.quantity + 1 )" aria-label="Augmenter"><i class="las la-plus"></i></button>
                                </div>
                            </td>
                            <td><hd-select v-model="line.condition" :options="conditions" size="sm" :disabled="line.max <= 0" aria-label="État de l'article"></hd-select></td>
                            <td class="num font-semibold">{{ money( line.quantity * line.unit_value ) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="hd-btn sm soft" @click="rows.forEach( line => line.quantity = line.max )"><i class="las la-check-double"></i> Tout rendu</button>
                <button type="button" class="hd-btn sm ghost" @click="rows.forEach( line => line.quantity = 0 )">Réinitialiser</button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="flex flex-col gap-3">
                    <div v-if="refund > 0">
                        <label class="hd-label">Rendre l'argent par</label>
                        <hd-select v-model="refundMethod" :options="refundMethods"></hd-select>
                        <p class="hd-help">« Avoir sur le compte client » garde la somme pour ses prochains achats.</p>
                    </div>
                    <div>
                        <label class="hd-label" for="return_reason">Motif</label>
                        <input id="return_reason" class="hd-input" v-model="reason" placeholder="Ex. produit non adapté, erreur de référence…" />
                    </div>
                </div>
                <div class="hd-panel">
                    <div class="hd-kv"><span>Valeur rendue</span><span>{{ money( value ) }}</span></div>
                    <div class="hd-kv"><span>Nouveau total</span><span>{{ money( Math.max( 0, total - value ) ) }}</span></div>
                    <div class="hd-kv"><span>Déjà payé</span><span>{{ money( paid ) }}</span></div>
                    <div class="hd-kv pt-2 mt-1 border-t border-[#e6ecfa] !text-[15px]"><span class="!text-[#0a0e45] font-semibold">À rendre au client</span><span class="!text-[18px]" :class="refund > 0 ? '!text-[#dc2626]' : ''">{{ money( refund ) }}</span></div>
                    <p v-if="refund <= 0 && value > 0" class="hd-help">Le retour réduit le reste à payer : rien à rendre.</p>
                </div>
            </div>
        </div>
        <template #footer>
            <button type="button" class="hd-btn" :disabled="saving" @click="$emit( 'update:modelValue', false )">Annuler</button>
            <button type="button" class="hd-btn primary" :disabled="value <= 0 || saving" @click="submit"><i class="las la-check"></i> Valider le retour</button>
        </template>
    </hd-modal>
</template>
<script lang="ts">
import HdModal from './HdModal.vue';
import HdSelect from './HdSelect.vue';
import { api, money, number, notifyError, notifySuccess, errorMessage } from '../shared';

/**
 * Products given back by the customer: stock (good condition), new total, money refunded or kept as a credit.
 */
export default {
    name: 'hd-return-modal',
    components: { HdModal, HdSelect },
    props: {
        modelValue: { type: Boolean, default: false },
        title: { type: String, default: 'Retour de marchandise' },
        lines: { type: Array, default: () => [] },
        total: { type: Number, default: 0 },
        paid: { type: Number, default: 0 },
        hasCustomer: { type: Boolean, default: true },
        submitUrl: { type: String, required: true },
        paymentTypes: { type: Array, default: () => [] },
    },
    emits: [ 'update:modelValue', 'saved' ],
    data() {
        return {
            rows: [] as any[],
            reason: '',
            refundMethod: 'cash-payment',
            saving: false,
            conditions: [ { value: 'unspoiled', label: 'Bon état (remis en stock)' }, { value: 'damaged', label: 'Abîmé (pas remis en stock)' } ],
        };
    },
    computed: {
        refundMethods() {
            return ( this.paymentTypes as any[] )
                .filter( type => type.identifier !== 'account-payment' || this.hasCustomer )
                .map( type => ({ value: type.identifier, label: type.identifier === 'account-payment' ? 'Avoir sur le compte client' : type.label }) );
        },
        value(): number {
            return Math.round( this.rows.reduce( ( sum, line ) => sum + Number( line.quantity || 0 ) * line.unit_value, 0 ) * 100 ) / 100;
        },
        refund(): number {
            return Math.max( 0, Math.round( ( this.paid - Math.max( 0, this.total - this.value ) ) * 100 ) / 100 );
        },
    },
    watch: {
        modelValue( open: boolean ) {
            if ( open ) {
                this.rows = ( this.lines as any[] ).map( line => ({
                    order_product_id: line.id,
                    name: line.name,
                    unit: line.unit_name || line.unit,
                    unit_value: Number( line.quantity ) > 0 ? Math.min( Number( line.unit_price ), Number( line.total ) / Number( line.quantity ) ) : Number( line.unit_price ),
                    max: Number( line.quantity ),
                    quantity: 0,
                    condition: 'unspoiled',
                }) );
                this.reason = '';
                if ( this.refundMethods.length && ! this.refundMethods.find( method => method.value === this.refundMethod ) ) {
                    this.refundMethod = this.refundMethods[ 0 ].value;
                }
            }
        },
    },
    methods: {
        money, number,
        async submit() {
            const lines = this.rows.filter( line => line.quantity > 0 ).map( line => ({ order_product_id: line.order_product_id, quantity: line.quantity, condition: line.condition }) );
            if ( ! lines.length ) {
                return;
            }
            this.saving = true;
            try {
                const result = await api( 'post', this.submitUrl, { lines, refund_method: this.refundMethod, reason: this.reason } );
                notifySuccess( result.message + ( result.data.refunded_amount > 0 ? ` À rendre au client : ${money( result.data.refunded_amount )}.` : '' ) );
                this.$emit( 'update:modelValue', false );
                this.$emit( 'saved', result.data );
            } catch ( error ) {
                notifyError( { message: errorMessage( error ) } );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
