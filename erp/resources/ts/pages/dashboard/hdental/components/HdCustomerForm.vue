<template>
    <hd-modal :model-value="modelValue" @update:model-value="$emit( 'update:modelValue', $event )" :title="form.id ? 'Modifier le client' : 'Nouveau client'" subtitle="Les informations légales apparaissent sur les devis et factures." size="lg" icon="la-user-plus">
        <div class="flex flex-col gap-5">
            <div class="hd-form-grid cols-2">
                <div><label class="hd-label" for="cu_first">Nom / raison sociale <span class="hd-required">*</span></label><input id="cu_first" class="hd-input" :class="{ invalid: errors.first_name }" v-model="form.first_name" placeholder="Dr. Benali / Clinique El Amel" /><p v-if="errors.first_name" class="hd-error">{{ errors.first_name }}</p></div>
                <div><label class="hd-label" for="cu_last">Prénom</label><input id="cu_last" class="hd-input" v-model="form.last_name" placeholder="Facultatif" /></div>
                <div><label class="hd-label" for="cu_phone">Téléphone</label><input id="cu_phone" class="hd-input" v-model="form.phone" placeholder="05 50 12 34 56" /></div>
                <div><label class="hd-label" for="cu_email">E-mail</label><input id="cu_email" type="email" class="hd-input" :class="{ invalid: errors.email }" v-model="form.email" /><p v-if="errors.email" class="hd-error">{{ errors.email }}</p></div>
                <div><label class="hd-label">Type de client</label><hd-select v-model="form.group_id" :options="groupChoices" placeholder="Choisir" clearable clear-label="Aucun"></hd-select></div>
                <div><label class="hd-label" for="cu_terms">Délai de paiement (jours)</label><input id="cu_terms" type="number" min="0" class="hd-input" v-model.number="form.payment_terms_days" placeholder="30" /></div>
            </div>
            <div>
                <h4 class="text-[12px] font-bold uppercase tracking-wider hd-muted mb-3">Adresse</h4>
                <div class="hd-form-grid cols-2">
                    <div class="span-full"><label class="hd-label" for="cu_address">Adresse</label><input id="cu_address" class="hd-input" v-model="form.address" placeholder="N°, rue, cité…" /></div>
                    <div><label class="hd-label" for="cu_city">Ville / wilaya</label><input id="cu_city" class="hd-input" v-model="form.city" /></div>
                    <div><label class="hd-label" for="cu_company">Raison sociale (facturation)</label><input id="cu_company" class="hd-input" v-model="form.company_name" /></div>
                </div>
            </div>
            <div>
                <h4 class="text-[12px] font-bold uppercase tracking-wider hd-muted mb-3">Identifiants fiscaux</h4>
                <div class="hd-form-grid cols-2">
                    <div><label class="hd-label" for="cu_rc">RC</label><input id="cu_rc" class="hd-input" v-model="form.rc" /></div>
                    <div><label class="hd-label" for="cu_nif">NIF</label><input id="cu_nif" class="hd-input" v-model="form.nif" /></div>
                    <div><label class="hd-label" for="cu_nis">NIS</label><input id="cu_nis" class="hd-input" v-model="form.nis" /></div>
                    <div><label class="hd-label" for="cu_ai">AI</label><input id="cu_ai" class="hd-input" v-model="form.ai" /></div>
                </div>
            </div>
            <div><label class="hd-label" for="cu_notes">Notes internes</label><textarea id="cu_notes" rows="2" class="hd-textarea" v-model="form.notes"></textarea></div>
        </div>
        <template #footer>
            <button type="button" class="hd-btn" @click="$emit( 'update:modelValue', false )">Annuler</button>
            <button type="button" class="hd-btn primary" :disabled="saving" @click="save"><i class="las la-check"></i> Enregistrer</button>
        </template>
    </hd-modal>
</template>
<script lang="ts">
import HdModal from './HdModal.vue';
import HdSelect from './HdSelect.vue';
import { api, url, notifyError, notifySuccess, errorMessage } from '../shared';

const blank = () => ({ id: null, first_name: '', last_name: '', phone: '', email: '', group_id: null, credit_limit_amount: 0, company_name: '', nif: '', rc: '', nis: '', ai: '', address: '', city: '', payment_terms_days: null, notes: '' });

export default {
    name: 'hd-customer-form',
    components: { HdModal, HdSelect },
    props: {
        modelValue: { type: Boolean, default: false },
        customerId: { type: Number, default: null },
        groups: { type: Array as () => any[], default: null },
    },
    emits: [ 'update:modelValue', 'saved' ],
    data() {
        return { form: blank() as any, errors: {} as Record<string, string>, saving: false, loadedGroups: [] as any[] };
    },
    computed: {
        groupChoices() {
            return ( this.groups || this.loadedGroups ).map( g => ({ value: g.id, label: g.name }) );
        },
    },
    watch: {
        async modelValue( open: boolean ) {
            if ( ! open ) {
                return;
            }
            this.errors = {};
            this.form = blank();
            if ( ! this.groups && this.loadedGroups.length === 0 ) {
                api( 'get', url( '/api/hdental/pos/bootstrap' ) ).then( boot => this.loadedGroups = boot.customer_groups || [] ).catch( () => {} );
            }
            if ( this.customerId ) {
                try {
                    this.form = { ...blank(), ...await api( 'get', url( `/api/hdental/customers/${this.customerId}/form` ) ) };
                } catch ( error ) {
                    notifyError( error );
                }
            }
        },
    },
    methods: {
        async save() {
            if ( ! String( this.form.first_name || '' ).trim() ) {
                this.errors = { first_name: 'Le nom du client est obligatoire.' };
                return;
            }
            this.saving = true;
            try {
                const result = this.form.id
                    ? await api( 'put', url( `/api/hdental/customers/${this.form.id}` ), this.form )
                    : await api( 'post', url( '/api/hdental/customers' ), this.form );
                notifySuccess( result.message );
                this.$emit( 'update:modelValue', false );
                this.$emit( 'saved', result.data );
            } catch ( error: any ) {
                const fieldErrors = error?.errors || error?.data?.errors;
                if ( fieldErrors ) {
                    this.errors = Object.fromEntries( Object.entries( fieldErrors ).map( ( [ key, value ]: any ) => [ key, Array.isArray( value ) ? value[ 0 ] : value ] ) );
                }
                notifyError( { message: errorMessage( error ) } );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
