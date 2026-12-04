<template>
    <hd-modal :model-value="modelValue" @update:model-value="$emit( 'update:modelValue', $event )" title="Enregistrer un paiement" :subtitle="'Reste à payer : ' + money( due )" icon="la-hand-holding-usd" tone="green">
        <div class="flex flex-col gap-4">
            <div>
                <span class="hd-label">Mode de paiement</span>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    <button v-for="type of paymentTypes" :key="type.identifier" type="button" @click="form.identifier = type.identifier"
                        class="rounded-xl border px-2 py-2.5 flex flex-col items-center gap-1 text-[12.5px] font-semibold transition"
                        :class="form.identifier === type.identifier ? 'border-[#0f5ffd] bg-[#eef4ff] text-[#0b56f0] ring-2 ring-[#0f5ffd]/15' : 'border-[#dfe7fa] bg-white hd-navy hover:bg-[#f7f9ff]'">
                        <i class="las text-[22px]" :class="paymentIcon( type.identifier )"></i>{{ type.label.replace( ' bancaire', '' ) }}
                    </button>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="hd-label" for="pm_value">Montant</label>
                    <div class="hd-input-group">
                        <input id="pm_value" type="number" min="0" step="0.01" class="hd-input lg text-right font-semibold" v-model.number="form.value" />
                        <span class="hd-input-suffix">DA</span>
                    </div>
                    <div class="flex gap-2 mt-2">
                        <button type="button" class="hd-btn xs soft" @click="form.value = due">Solde total</button>
                        <button type="button" class="hd-btn xs ghost" @click="form.value = Math.round( due / 2 * 100 ) / 100">50 %</button>
                    </div>
                </div>
                <div>
                    <label class="hd-label" for="pm_date">Date du paiement</label>
                    <input id="pm_date" type="date" class="hd-input lg" v-model="form.payment_date" />
                </div>
                <template v-if="form.identifier !== 'cash-payment'">
                    <div><label class="hd-label" for="pm_ref">{{ form.identifier === 'cheque-payment' ? 'N° de chèque' : 'Référence' }}</label><input id="pm_ref" class="hd-input" v-model="form.reference" /></div>
                    <div><label class="hd-label" for="pm_bank">Banque</label><input id="pm_bank" class="hd-input" v-model="form.bank" /></div>
                </template>
                <div class="sm:col-span-2"><label class="hd-label" for="pm_note">Note</label><input id="pm_note" class="hd-input" v-model="form.note" placeholder="Facultatif" /></div>
            </div>
        </div>
        <template #footer>
            <button type="button" class="hd-btn" @click="$emit( 'update:modelValue', false )">Annuler</button>
            <button type="button" class="hd-btn primary" :disabled="saving" @click="submit"><i class="las la-check"></i> Enregistrer {{ form.value > 0 ? money( form.value ) : '' }}</button>
        </template>
    </hd-modal>
</template>
<script lang="ts">
import HdModal from './HdModal.vue';
import { api, url, money, todayIso, paymentIcon, notifyError, notifySuccess } from '../shared';

export default {
    name: 'hd-payment-modal',
    components: { HdModal },
    props: {
        modelValue: { type: Boolean, default: false },
        orderId: { type: Number, required: true },
        due: { type: Number, default: 0 },
        paymentTypes: { type: Array as () => any[], default: () => [] },
    },
    emits: [ 'update:modelValue', 'saved' ],
    data() {
        return {
            saving: false,
            form: { identifier: 'cash-payment', value: 0, payment_date: todayIso(), reference: '', bank: '', note: '' },
        };
    },
    watch: {
        modelValue( open ) {
            if ( open ) {
                this.form = { identifier: this.paymentTypes[ 0 ]?.identifier || 'cash-payment', value: this.due, payment_date: todayIso(), reference: '', bank: '', note: '' };
            }
        },
    },
    methods: {
        money, paymentIcon,
        async submit() {
            if ( ! ( Number( this.form.value ) > 0 ) ) {
                notifyError( { message: 'Saisissez un montant supérieur à zéro.' } );
                return;
            }
            if ( Number( this.form.value ) > this.due + 0.01 ) {
                notifyError( { message: 'Le montant dépasse le reste à payer.' } );
                return;
            }
            this.saving = true;
            try {
                const result = await api( 'post', url( `/api/hdental/invoices/${this.orderId}/payments` ), this.form );
                notifySuccess( result.message );
                this.$emit( 'update:modelValue', false );
                this.$emit( 'saved', result.data );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
