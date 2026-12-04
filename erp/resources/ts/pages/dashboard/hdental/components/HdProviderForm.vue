<template>
    <hd-modal :model-value="modelValue" @update:model-value="$emit( 'update:modelValue', $event )" :title="form.id ? 'Modifier le fournisseur' : 'Nouveau fournisseur'" subtitle="Coordonnées utilisées sur les bons de commande." size="md" icon="la-truck">
        <div v-if="loading" class="py-10 flex justify-center"><hd-spinner :size="24"></hd-spinner></div>
        <div v-else class="hd-form-grid cols-2">
            <div class="span-full"><label class="hd-label" for="pv_name">Nom / raison sociale <span class="hd-required">*</span></label><input id="pv_name" class="hd-input" :class="{ invalid: error }" v-model="form.first_name" placeholder="Ex. Dentsply Sirona Algérie" @keydown.enter.prevent="save" /><p v-if="error" class="hd-error">{{ error }}</p></div>
            <div><label class="hd-label" for="pv_phone">Téléphone</label><input id="pv_phone" class="hd-input" v-model="form.phone" /></div>
            <div><label class="hd-label" for="pv_email">E-mail</label><input id="pv_email" type="email" class="hd-input" v-model="form.email" /></div>
            <div class="span-full"><label class="hd-label" for="pv_a1">Adresse</label><input id="pv_a1" class="hd-input" v-model="form.address_1" /></div>
            <div class="span-full"><label class="hd-label" for="pv_a2">Ville / pays</label><input id="pv_a2" class="hd-input" v-model="form.address_2" /></div>
            <div class="span-full"><label class="hd-label" for="pv_desc">Notes (conditions, contact commercial…)</label><textarea id="pv_desc" rows="2" class="hd-textarea" v-model="form.description"></textarea></div>
        </div>
        <template #footer>
            <button type="button" class="hd-btn" @click="$emit( 'update:modelValue', false )">Annuler</button>
            <button type="button" class="hd-btn primary" :disabled="saving || loading" @click="save"><i class="las la-check"></i> Enregistrer</button>
        </template>
    </hd-modal>
</template>
<script lang="ts">
import HdModal from './HdModal.vue';
import HdSpinner from './HdSpinner.vue';
import { api, url, notifyError, notifySuccess } from '../shared';

const blank = () => ({ id: null, first_name: '', last_name: '', phone: '', email: '', address_1: '', address_2: '', description: '' });

export default {
    name: 'hd-provider-form',
    components: { HdModal, HdSpinner },
    props: {
        modelValue: { type: Boolean, default: false },
        provider: { type: Object, default: null },
    },
    emits: [ 'update:modelValue', 'saved' ],
    data() {
        return { form: blank() as any, loading: false, saving: false, error: '' };
    },
    watch: {
        async modelValue( open: boolean ) {
            if ( ! open ) {
                return;
            }
            this.error = '';
            this.form = blank();
            if ( this.provider?.id ) {
                this.loading = true;
                try {
                    const data = await api( 'get', url( `/api/hdental/providers/${this.provider.id}` ) );
                    this.form = { ...blank(), ...data, id: data.id };
                } catch ( error ) {
                    notifyError( error );
                } finally {
                    this.loading = false;
                }
            }
        },
    },
    methods: {
        async save() {
            if ( ! String( this.form.first_name || '' ).trim() ) {
                this.error = 'Le nom du fournisseur est obligatoire.';
                return;
            }
            this.saving = true;
            const payload = { first_name: this.form.first_name, last_name: this.form.last_name || '', phone: this.form.phone, email: this.form.email || null, address_1: this.form.address_1, address_2: this.form.address_2, description: this.form.description };
            try {
                const result = this.form.id
                    ? await api( 'put', url( `/api/hdental/providers/${this.form.id}` ), payload )
                    : await api( 'post', url( '/api/hdental/providers' ), payload );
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
