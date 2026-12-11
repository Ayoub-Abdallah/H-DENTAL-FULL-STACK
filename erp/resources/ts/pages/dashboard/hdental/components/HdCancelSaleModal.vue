<template>
    <hd-modal :model-value="modelValue" :title="title" icon="la-ban" tone="red" size="md" :persistent="saving" @update:model-value="$emit( 'update:modelValue', $event )">
        <div v-if="loading" class="py-10"><hd-spinner :size="26" label="Vérification…"></hd-spinner></div>
        <div v-else-if="preview" class="flex flex-col gap-4 text-[14px]">
            <div class="rounded-xl bg-[#fff5f5] border border-[#fde2e2] px-4 py-3 text-[#7f1d1d]">
                <p class="font-semibold">À utiliser quand le client rend toute la marchandise ou que la vente n'a pas eu lieu.</p>
                <ul class="list-disc pl-5 mt-1 text-[13px]">
                    <li>Tous les produits reviennent en stock.</li>
                    <li>Le document reste visible avec le statut « Annulée » (le numéro est conservé).</li>
                    <li v-if="preview.delivery_notes.length">Bons de livraison annulés aussi : {{ preview.delivery_notes.join( ', ' ) }}.</li>
                </ul>
                <p class="text-[13px] mt-2">Pour une partie seulement des produits, utilisez plutôt <b>Retour</b>.</p>
            </div>
            <div v-if="preview.kept > 0" class="rounded-xl border border-[#d6e4ff] bg-[#f4f7ff] p-4 flex flex-col gap-3">
                <p class="font-semibold hd-navy">Le client a payé {{ money( preview.kept ) }}. Que faire de cette somme ?</p>
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="radio" value="refund" v-model="giveBack" class="mt-1" />
                    <span><strong>Rembourser</strong> le client maintenant</span>
                </label>
                <div v-if="giveBack === 'refund'" class="pl-6">
                    <label class="hd-label">Remboursé par</label>
                    <hd-select v-model="refundMethod" :options="refundMethods"></hd-select>
                </div>
                <label class="flex items-start gap-2" :class="preview.has_customer ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed'">
                    <input type="radio" value="credit" v-model="giveBack" class="mt-1" :disabled="! preview.has_customer" />
                    <span><strong>Garder en avoir</strong> sur le compte du client<br><span class="hd-muted text-[13px]">{{ preview.has_customer ? 'Il pourra l\'utiliser sur ses prochains achats (mode « compte client »).' : 'Impossible : vente sans client identifié.' }}</span></span>
                </label>
            </div>
            <div>
                <label class="hd-label" for="cancel_reason">Motif de l'annulation <span class="text-[#dc2626]">*</span></label>
                <textarea id="cancel_reason" rows="2" class="hd-textarea" v-model="reason" placeholder="Ex. le client a rendu la marchandise, vente saisie par erreur…"></textarea>
            </div>
        </div>
        <template #footer>
            <button type="button" class="hd-btn" :disabled="saving" @click="$emit( 'update:modelValue', false )">Fermer</button>
            <button type="button" class="hd-btn danger" :disabled="saving || loading || ! preview || reason.trim().length < 3" @click="confirm"><i class="las la-ban"></i> Confirmer l'annulation</button>
        </template>
    </hd-modal>
</template>
<script lang="ts">
import HdModal from './HdModal.vue';
import HdSelect from './HdSelect.vue';
import HdSpinner from './HdSpinner.vue';
import { api, money, notifyError, notifySuccess, errorMessage } from '../shared';

/**
 * Cancels a sale or an invoice: stock back, money refunded or kept as a customer credit, delivery notes cancelled.
 */
export default {
    name: 'hd-cancel-sale-modal',
    components: { HdModal, HdSelect, HdSpinner },
    props: {
        modelValue: { type: Boolean, default: false },
        title: { type: String, default: 'Annuler' },
        previewUrl: { type: String, required: true },
        cancelUrl: { type: String, required: true },
        paymentTypes: { type: Array, default: () => [] },
    },
    emits: [ 'update:modelValue', 'saved' ],
    data() {
        return { loading: false, saving: false, preview: null as any, reason: '', giveBack: 'refund', refundMethod: 'cash-payment' };
    },
    computed: {
        refundMethods() {
            return ( this.paymentTypes as any[] ).filter( type => type.identifier !== 'account-payment' ).map( type => ({ value: type.identifier, label: type.label }) );
        },
    },
    watch: {
        modelValue( open: boolean ) {
            if ( open ) {
                this.load();
            }
        },
    },
    methods: {
        money,
        async load() {
            Object.assign( this, { loading: true, preview: null, reason: '', giveBack: 'refund' } );
            if ( this.refundMethods.length && ! this.refundMethods.find( method => method.value === this.refundMethod ) ) {
                this.refundMethod = this.refundMethods[ 0 ].value;
            }
            try {
                this.preview = await api( 'get', this.previewUrl );
            } catch ( error ) {
                notifyError( { message: errorMessage( error ) } );
                this.$emit( 'update:modelValue', false );
            } finally {
                this.loading = false;
            }
        },
        async confirm() {
            this.saving = true;
            try {
                const result = await api( 'post', this.cancelUrl, {
                    reason: this.reason.trim(),
                    give_back: this.preview.kept > 0 ? this.giveBack : null,
                    refund_method: this.giveBack === 'refund' ? this.refundMethod : null,
                } );
                notifySuccess( result.message );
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
