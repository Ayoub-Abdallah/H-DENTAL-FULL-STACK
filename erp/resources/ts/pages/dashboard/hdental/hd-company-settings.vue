<template>
    <div>
        <hd-page-header title="Société & documents" subtitle="Ces informations apparaissent sur les devis, bons de livraison, factures, reçus et tickets." :breadcrumb="[ { label: 'Paramètres', url: links.settings }, { label: 'Société & documents' } ]">
            <template #actions>
                <button type="button" class="hd-btn primary" :disabled="saving || ! form" @click="save"><i class="las la-save"></i> Enregistrer</button>
            </template>
        </hd-page-header>
        <div v-if="! form" class="py-24"><hd-spinner :size="34"></hd-spinner></div>
        <div v-else class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <div class="xl:col-span-8 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-4">Identité de la société</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div v-for="field of identityFields" :key="field.key" :class="field.wide ? 'md:col-span-2' : ''">
                            <label class="hd-label" :for="field.key">{{ field.label }}</label>
                            <input :id="field.key" class="hd-input" :type="field.type || 'text'" v-model="form[ field.key ]" :placeholder="field.placeholder || ''" />
                            <p class="hd-help">{{ field.help }}</p>
                        </div>
                    </div>
                </div>
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-1">Identifiants fiscaux & bancaires</h2>
                    <p class="hd-card-subtitle mb-4">RC, NIF, NIS et AI sont imprimés en tête de tous les documents (BL, factures, proforma).</p>
                    <div v-if="placeholders.length" class="mb-4 rounded-xl bg-[#fff8eb] border border-[#ffe3b3] px-4 py-3 text-sm text-[#7a4a00]">
                        <i class="las la-exclamation-triangle text-[#f0600a]"></i>
                        {{ placeholders.join( ', ' ) }} : numéro(s) d'exemple (format seulement). Tapez les vrais numéros de la société puis enregistrez.
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div v-for="field of legalFields" :key="field.key">
                            <label class="hd-label" :for="field.key">{{ field.label }}</label>
                            <input :id="field.key" class="hd-input" v-model="form[ field.key ]" :placeholder="field.placeholder || ''" />
                            <p class="hd-help">{{ field.help }}</p>
                        </div>
                    </div>
                </div>
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-1">TVA</h2>
                    <p class="hd-card-subtitle mb-4">Les prix saisis sont HT. La TVA s'ajoute en plus : 100 DA HT + {{ form.hd_tva_rate || 0 }} % = {{ ( 100 * ( 1 + Number( form.hd_tva_rate || 0 ) / 100 ) ).toFixed( 2 ).replace( '.', ',' ) }} DA TTC. Ces réglages s'appliquent aux nouveaux documents ; chaque document peut l'activer ou la retirer.</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                        <div>
                            <label class="hd-label" for="hd_tva_rate">Taux de TVA (%)</label>
                            <input id="hd_tva_rate" type="number" min="0" max="100" step="0.01" class="hd-input" v-model.number="form.hd_tva_rate" />
                            <p class="hd-help">0 si la société n'est pas assujettie.</p>
                        </div>
                    </div>
                    <div class="flex flex-col gap-4">
                        <hd-switch v-for="item of tvaSwitches" :key="item.key" :label="item.label" :help="item.help" :model-value="isOn( form[ item.key ] )" @update:model-value="value => form[ item.key ] = value ? 'yes' : 'no'"></hd-switch>
                    </div>
                </div>
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-4">Mentions des documents</h2>
                    <div class="flex flex-col gap-4">
                        <div><label class="hd-label" for="hd_quote_terms">Conditions des devis</label><textarea id="hd_quote_terms" rows="2" class="hd-textarea" v-model="form.hd_quote_terms"></textarea><p class="hd-help">Texte proposé par défaut en bas de chaque nouveau devis.</p></div>
                        <div><label class="hd-label" for="hd_invoice_terms">Conditions de paiement des factures</label><textarea id="hd_invoice_terms" rows="2" class="hd-textarea" v-model="form.hd_invoice_terms"></textarea><p class="hd-help">Imprimé sur toutes les factures.</p></div>
                        <div><label class="hd-label" for="hd_proforma_terms">Mention des factures proforma</label><textarea id="hd_proforma_terms" rows="2" class="hd-textarea" v-model="form.hd_proforma_terms"></textarea><p class="hd-help">Imprimée sur les factures proforma (devis imprimé en proforma).</p></div>
                        <div><label class="hd-label" for="hd_delivery_terms">Mention des bons de livraison</label><textarea id="hd_delivery_terms" rows="2" class="hd-textarea" v-model="form.hd_delivery_terms"></textarea><p class="hd-help">Imprimée au-dessus des signatures de chaque BL.</p></div>
                        <div><label class="hd-label" for="hd_documents_footer">Pied de page</label><input id="hd_documents_footer" class="hd-input" v-model="form.hd_documents_footer" /><p class="hd-help">Ligne libre ajoutée au pied de page de tous les PDF (ex. capital social).</p></div>
                    </div>
                </div>
            </div>
            <div class="xl:col-span-4 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-1"><i class="las la-palette"></i> Identité visuelle</h2>
                    <p class="hd-card-subtitle mb-5">Glissez une image ou cliquez pour la choisir. PNG transparent recommandé.</p>
                    <div class="flex flex-col gap-6">
                        <div v-for="slot of logoSlots" :key="slot.key">
                            <div class="flex items-center gap-4 mb-3">
                                <div class="w-16 h-16 rounded-2xl bg-white border border-[#e3ebff] flex items-center justify-center overflow-hidden shrink-0 p-1.5"><img :src="form[ slot.key ] || slot.fallback" alt="" class="max-w-full max-h-full object-contain" /></div>
                                <div class="min-w-0">
                                    <p class="text-[13.5px] font-semibold hd-navy">{{ slot.label }}</p>
                                    <p class="text-[12px] hd-muted">{{ slot.help }}</p>
                                    <button v-if="form[ slot.key ]" type="button" class="hd-btn xs ghost danger mt-1.5 !px-1" @click="form[ slot.key ] = ''"><i class="las la-undo"></i> Logo par défaut</button>
                                </div>
                            </div>
                            <hd-image-uploader :model-value="[]" :max="1" endpoint="/api/hdental/settings/logo" @update:model-value="images => images.length && ( form[ slot.key ] = images[ 0 ].url )"></hd-image-uploader>
                        </div>
                    </div>
                    <p class="hd-help mt-4">Enregistrez la page pour appliquer les nouveaux logos.</p>
                </div>
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-4">Règles commerciales</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <div v-for="field of ruleFields" :key="field.key">
                            <label class="hd-label" :for="field.key">{{ field.label }}</label>
                            <input :id="field.key" type="number" min="0" class="hd-input" v-model.number="form[ field.key ]" />
                            <p class="hd-help">{{ field.help }}</p>
                        </div>
                    </div>
                </div>
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-4">Numérotation</h2>
                    <div class="grid grid-cols-2 gap-3">
                        <div v-for="field of prefixFields" :key="field.key">
                            <label class="hd-label" :for="field.key">{{ field.label }}</label>
                            <input :id="field.key" class="hd-input uppercase" v-model="form[ field.key ]" />
                        </div>
                    </div>
                    <p class="hd-help mt-2">Format : PRÉFIXE-ANNÉE-0001, numérotation unique et continue par année.</p>
                </div>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdImageUploader from './components/HdImageUploader.vue';
import HdSwitch from './components/HdSwitch.vue';
import { api, url, notifyError, notifySuccess } from './shared';

export default {
    name: 'hd-company-settings',
    components: { HdPageHeader, HdSpinner, HdImageUploader, HdSwitch },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            form: null as any,
            placeholders: [] as string[],
            saving: false,
            tvaSwitches: [
                { key: 'hd_tva_invoices', label: 'TVA sur les factures', help: 'Total HT, TVA et Total TTC ; le client paie le TTC.' },
                { key: 'hd_tva_quotes', label: 'TVA sur les devis / proforma', help: 'Le devis converti en facture garde sa TVA.' },
                { key: 'hd_tva_delivery', label: 'TVA sur les bons de livraison', help: 'Montants HT, TVA et TTC imprimés sur le BL.' },
                { key: 'hd_tva_pos', label: 'TVA à la caisse (point de vente)', help: 'Désactivé : les prix de détail du comptoir sont des prix finaux. Le caissier peut l\'activer pour une vente.' },
            ],
            savedAppLogo: '',
            defaultLogo: '/images/hdental/logo-badge.png',
            logoSlots: [
                { key: 'hd_app_logo', label: 'Logo de l\'application', help: 'Menu latéral, page de connexion et icône de l\'onglet.', fallback: '/images/hdental/logo-h.png' },
                { key: 'hd_company_logo', label: 'Logo des documents', help: 'En-tête des devis, BL, factures, reçus et tickets.', fallback: '/images/hdental/logo-badge.png' },
            ],
            links: { settings: url( '/dashboard/parametres' ), medias: url( '/dashboard/medias' ) },
            identityFields: [
                { key: 'hd_company_name', label: 'Raison sociale', help: 'Nom légal affiché en tête des documents.', wide: true },
                { key: 'hd_company_activity', label: 'Activité', help: 'Sous-titre sous la raison sociale.', wide: true },
                { key: 'hd_company_address', label: 'Adresse', help: 'Adresse du siège ou du dépôt.', wide: true },
                { key: 'hd_company_city', label: 'Ville / wilaya', help: 'Ex. Alger, Oran, Sétif.' },
                { key: 'hd_company_website', label: 'Site web', help: 'Facultatif.' },
                { key: 'hd_company_phone', label: 'Téléphone', help: 'Numéro principal.' },
                { key: 'hd_company_phone2', label: 'Téléphone 2', help: 'Mobile ou fax, facultatif.' },
                { key: 'hd_company_email', label: 'E-mail', help: 'Adresse de contact commerciale.', type: 'email', wide: true },
            ],
            legalFields: [
                { key: 'hd_company_rc', label: 'Registre du commerce (RC)', help: 'Format : 00/00-0000000 B 00', placeholder: '16/00-1234567 B 21' },
                { key: 'hd_company_nif', label: 'NIF', help: 'Numéro d\'identification fiscale (15 chiffres).', placeholder: '000000000000000' },
                { key: 'hd_company_nis', label: 'NIS', help: 'Numéro d\'identification statistique (15 chiffres).', placeholder: '000000000000000' },
                { key: 'hd_company_ai', label: 'Article d\'imposition (AI)', help: 'Article d\'imposition (11 chiffres).', placeholder: '00000000000' },
                { key: 'hd_company_legal_form', label: 'Forme juridique', help: 'Ex. SARL, EURL, SPA, personne physique.' },
                { key: 'hd_company_capital', label: 'Capital social', help: 'Ex. 1 000 000 DA (sociétés).' },
                { key: 'hd_company_agrement', label: 'N° d\'agrément / autorisation', help: 'Facultatif (ex. agrément de distribution de dispositifs médicaux).' },
                { key: 'hd_company_bank', label: 'Banque', help: 'Nom de la banque pour les virements.' },
                { key: 'hd_company_rib', label: 'RIB', help: 'Relevé d\'identité bancaire imprimé sur les factures.' },
                { key: 'hd_company_ccp', label: 'Compte CCP', help: 'Facultatif : imprimé à côté du RIB.' },
            ],
            ruleFields: [
                { key: 'hd_quote_validity_days', label: 'Validité devis (j)', help: 'Par défaut pour les nouveaux devis.' },
                { key: 'hd_invoice_due_days', label: 'Échéance facture (j)', help: 'Délai de paiement par défaut.' },
                { key: 'hd_low_stock_default', label: 'Seuil stock défaut', help: 'Si le produit n\'a pas de seuil.' },
                { key: 'hd_expiry_alert_days', label: 'Alerte péremption (j)', help: 'Délai d\'alerte avant péremption.' },
                { key: 'hd_max_seller_discount', label: 'Remise max vendeur (%)', help: 'Remise maximale autorisée au rôle Vendeur au POS.' },
            ],
            prefixFields: [
                { key: 'hd_prefix_quote', label: 'Devis' },
                { key: 'hd_prefix_delivery', label: 'Bons de livraison' },
                { key: 'hd_prefix_invoice', label: 'Factures' },
                { key: 'hd_prefix_receipt', label: 'Reçus' },
                { key: 'hd_prefix_purchase', label: 'Commandes' },
                { key: 'hd_prefix_reception', label: 'Réceptions' },
            ],
        };
    },
    async mounted() {
        try {
            const result = await api( 'get', url( '/api/hdental/settings/company' ) );
            this.form = result.values;
            this.placeholders = result.placeholders || [];
            this.savedAppLogo = this.form.hd_app_logo || '';
        } catch ( error ) {
            notifyError( error );
        }
    },
    methods: {
        isOn( value ) {
            return [ 'yes', '1', 'true', 'on', true, 1 ].includes( value );
        },
        async save() {
            this.saving = true;
            try {
                const result = await api( 'post', url( '/api/hdental/settings/company' ), this.form );
                notifySuccess( result.message );
                this.placeholders = result.data?.placeholders || [];
                if ( ( this.form.hd_app_logo || '' ) !== this.savedAppLogo ) {
                    setTimeout( () => window.location.reload(), 600 );
                }
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
