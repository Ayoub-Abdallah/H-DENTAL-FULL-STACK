<template>
    <div>
        <div v-if="! data" class="py-24"><hd-spinner :size="34" label="Chargement de la fiche client…"></hd-spinner></div>
        <template v-else>
            <hd-page-header :title="data.customer.name" :subtitle="[ data.customer.group, data.customer.phone, data.customer.email ].filter( Boolean ).join( ' · ' ) || 'Client'" :breadcrumb="[ { label: 'Clients', url: links.list }, { label: data.customer.name } ]">
                <template #actions>
                    <button type="button" class="hd-btn" @click="formOpen = true"><i class="las la-pen"></i> Modifier</button>
                    <a :href="links.quote" class="hd-btn"><i class="las la-file-alt"></i> Nouveau devis</a>
                    <a :href="links.invoice" class="hd-btn primary"><i class="las la-file-invoice"></i> Nouvelle facture</a>
                </template>
            </hd-page-header>

            <div class="hd-stat-grid mb-5">
                <hd-stat-tile label="Total des achats" :value="money( data.stats.total_purchases )" :hint="data.stats.orders + ' vente(s) / facture(s)'" icon="la-shopping-cart" tone="blue"></hd-stat-tile>
                <hd-stat-tile label="Total réglé" :value="money( data.stats.total_paid )" icon="la-check-circle" tone="green"></hd-stat-tile>
                <hd-stat-tile label="Solde dû" :value="money( data.stats.balance_due )" icon="la-hourglass-half" :tone="data.stats.balance_due > 0 ? 'orange' : 'green'"></hd-stat-tile>
                <hd-stat-tile label="Panier moyen" :value="money( data.stats.average_basket )" :hint="data.stats.last_purchase ? 'Dernier achat le ' + date( data.stats.last_purchase ) : 'Aucun achat'" icon="la-chart-line" tone="indigo"></hd-stat-tile>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="xl:col-span-8 hd-card p-6 min-w-0">
                    <div class="hd-tabs mb-4">
                        <button v-for="t of tabs" :key="t.value" type="button" :class="{ active: tab === t.value }" @click="tab = t.value">{{ t.label }} <span class="hd-muted font-normal">({{ data[ t.value ].length }})</span></button>
                    </div>
                    <div class="hd-table-wrap -mx-6">
                    <table v-if="tab === 'invoices'" class="hd-table">
                        <thead><tr><th>Document</th><th>Date</th><th class="num">Montant</th><th class="num">Payé</th><th class="num">Reste</th><th>Statut</th></tr></thead>
                        <tbody>
                            <tr v-for="row of data.invoices" :key="row.id" class="clickable" @click="go( '/dashboard/factures/' + row.id )">
                                <td class="font-semibold text-[#0b56f0]">{{ row.number || 'Vente ' + row.code }}</td><td>{{ date( row.date ) }}</td><td class="num">{{ money( row.total ) }}</td><td class="num">{{ money( row.paid ) }}</td>
                                <td class="num" :class="row.due > 0 ? 'text-[#f0600a] font-semibold' : 'hd-muted'">{{ money( row.due ) }}</td><td><hd-badge type="invoice" :value="row.status"></hd-badge></td>
                            </tr>
                        </tbody>
                    </table>
                    <table v-if="tab === 'quotes'" class="hd-table">
                        <thead><tr><th>Devis</th><th>Date</th><th class="num">Montant</th><th>Statut</th></tr></thead>
                        <tbody>
                            <tr v-for="row of data.quotes" :key="row.id" class="clickable" @click="go( '/dashboard/devis/' + row.id )">
                                <td class="font-semibold text-[#0b56f0]">{{ row.code }}</td><td>{{ date( row.date ) }}</td><td class="num">{{ money( row.total ) }}</td><td><hd-badge type="quote" :value="row.status"></hd-badge></td>
                            </tr>
                        </tbody>
                    </table>
                    <table v-if="tab === 'delivery_notes'" class="hd-table">
                        <thead><tr><th>BL</th><th>Date</th><th class="num">Valeur</th><th>Statut</th></tr></thead>
                        <tbody>
                            <tr v-for="row of data.delivery_notes" :key="row.id" class="clickable" @click="go( '/dashboard/bons-de-livraison/' + row.id )">
                                <td class="font-semibold text-[#0b56f0]">{{ row.code }}</td><td>{{ date( row.date ) }}</td><td class="num">{{ money( row.total ) }}</td><td><hd-badge type="delivery" :value="row.status"></hd-badge></td>
                            </tr>
                        </tbody>
                    </table>
                    <table v-if="tab === 'payments'" class="hd-table">
                        <thead><tr><th>Reçu</th><th>Date</th><th>Mode</th><th>Référence</th><th class="num">Montant</th></tr></thead>
                        <tbody>
                            <tr v-for="row of data.payments" :key="row.id" class="clickable" @click="go( '/dashboard/factures/' + row.order_id )">
                                <td class="font-semibold text-[#0b56f0]">{{ row.receipt_number || '—' }}</td><td>{{ date( row.date ) }}</td><td>{{ row.label }}</td><td>{{ row.reference || '—' }}</td><td class="num font-semibold">{{ money( row.value ) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                    <div v-if="data[ tab ].length === 0" class="hd-empty"><i class="las la-inbox"></i>Aucun élément.</div>
                </div>

                <div class="xl:col-span-4 hd-card p-6">
                    <h2 class="hd-card-title mb-1">Informations légales</h2>
                    <p class="hd-card-subtitle mb-4">Reprises sur les devis, BL et factures (cabinets et cliniques).</p>
                    <div class="flex flex-col gap-3">
                        <div><label class="hd-label" for="cp_company">Raison sociale</label><input id="cp_company" class="hd-input" v-model="profile.company_name" placeholder="Clinique, cabinet…" /></div>
                        <div><label class="hd-label" for="cp_address">Adresse</label><input id="cp_address" class="hd-input" v-model="profile.address" /></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="hd-label" for="cp_city">Ville / wilaya</label><input id="cp_city" class="hd-input" v-model="profile.city" /></div>
                            <div><label class="hd-label" for="cp_terms">Délai de paiement (j)</label><input id="cp_terms" type="number" min="0" class="hd-input" v-model.number="profile.payment_terms_days" /></div>
                            <div><label class="hd-label" for="cp_rc">RC</label><input id="cp_rc" class="hd-input" v-model="profile.rc" /></div>
                            <div><label class="hd-label" for="cp_nif">NIF</label><input id="cp_nif" class="hd-input" v-model="profile.nif" /></div>
                            <div><label class="hd-label" for="cp_nis">NIS</label><input id="cp_nis" class="hd-input" v-model="profile.nis" /></div>
                            <div><label class="hd-label" for="cp_ai">AI</label><input id="cp_ai" class="hd-input" v-model="profile.ai" /></div>
                        </div>
                        <div><label class="hd-label" for="cp_notes">Notes internes</label><textarea id="cp_notes" rows="2" class="hd-textarea" v-model="profile.notes"></textarea></div>
                        <button type="button" class="hd-btn primary" :disabled="saving" @click="saveProfile"><i class="las la-save"></i> Enregistrer</button>
                    </div>
                </div>
            </div>
        </template>
        <hd-customer-form v-model="formOpen" :customer-id="Number( props.id )" @saved="load"></hd-customer-form>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdBadge from './components/HdBadge.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdCustomerForm from './components/HdCustomerForm.vue';
import { api, url, money, date, notifyError, notifySuccess } from './shared';

export default {
    name: 'hd-customer-profile',
    components: { HdPageHeader, HdSpinner, HdBadge, HdStatTile, HdCustomerForm },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const id = this.props.id;
        return {
            data: null as any,
            profile: {} as any,
            saving: false,
            formOpen: false,
            tab: 'invoices',
            tabs: [
                { value: 'invoices', label: 'Achats & factures' },
                { value: 'quotes', label: 'Devis' },
                { value: 'delivery_notes', label: 'Bons de livraison' },
                { value: 'payments', label: 'Paiements' },
            ],
            links: {
                list: url( '/dashboard/customers' ),
                quote: url( `/dashboard/devis/nouveau?customer_id=${id}` ),
                invoice: url( `/dashboard/factures/nouvelle?customer_id=${id}` ),
            },
        };
    },
    mounted() {
        this.load();
    },
    methods: {
        money, date,
        go( path: string ) {
            window.location.href = url( path );
        },
        async load() {
            try {
                this.data = await api( 'get', url( `/api/hdental/customers/${this.props.id}` ) );
                this.profile = { ...this.data.profile };
            } catch ( error ) {
                notifyError( error );
            }
        },
        async saveProfile() {
            this.saving = true;
            try {
                const result = await api( 'put', url( `/api/hdental/customers/${this.props.id}/profile` ), this.profile );
                notifySuccess( result.message );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>
