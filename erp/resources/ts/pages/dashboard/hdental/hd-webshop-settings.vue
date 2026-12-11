<template>
    <div>
        <hd-page-header title="Connexion boutique" subtitle="Relie le POS à la boutique en ligne : les commandes arrivent ici, le stock et les prix du POS partent vers le site." :breadcrumb="[ { label: 'Boutique en ligne', url: url( '/dashboard/boutique/commandes' ) }, { label: 'Connexion' } ]">
            <template #actions>
                <button type="button" class="hd-btn" :disabled="testing || ! settings || ! settings.url" @click="test"><i class="las la-heartbeat" :class="{ 'animate-pulse': testing }"></i> Tester</button>
                <button type="button" class="hd-btn primary" :disabled="saving || ! form" @click="save"><i class="las la-save"></i> Enregistrer</button>
            </template>
        </hd-page-header>

        <div v-if="! form" class="py-24"><hd-spinner :size="34"></hd-spinner></div>
        <div v-else class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
            <div class="xl:col-span-7 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-4"><i class="las la-store"></i> Boutique</h2>
                    <div class="flex flex-col gap-4">
                        <div>
                            <label class="hd-label" for="shop-url">Adresse de la boutique</label>
                            <input id="shop-url" class="hd-input" v-model.trim="form.url" placeholder="https://hdentalproducts.dz" />
                            <p class="hd-help">Adresse publique du site (celle qui sert l'API sous /api).</p>
                        </div>
                        <div>
                            <label class="hd-label" for="shop-key">Clé d'intégration</label>
                            <div class="flex gap-2">
                                <input id="shop-key" class="hd-input font-mono" :type="showKey ? 'text' : 'password'" v-model.trim="form.api_key" :placeholder="settings.has_key ? 'Enregistrée (' + settings.key_hint + ') — laisser vide pour conserver' : 'Collez la clé POS_API_KEY de la boutique'" autocomplete="off" />
                                <button type="button" class="hd-btn icon" :title="showKey ? 'Masquer' : 'Afficher'" @click="showKey = ! showKey"><i class="las" :class="showKey ? 'la-eye-slash' : 'la-eye'"></i></button>
                                <button type="button" class="hd-btn" title="Générer une clé" @click="generateKey"><i class="las la-key"></i> Générer</button>
                            </div>
                            <p class="hd-help">Au moins 24 caractères, identique des deux côtés. Elle signe aussi les notifications envoyées par la boutique.</p>
                        </div>
                        <div class="hd-divider pt-4 flex flex-col gap-4">
                            <hd-switch v-model="form.enabled" label="Synchronisation automatique" help="Récupère les commandes et envoie le stock chaque minute."></hd-switch>
                            <hd-switch v-model="form.push_stock" label="Envoyer le stock et les prix au site" help="Le POS fait foi : le stock du site suit celui du POS pour les produits associés."></hd-switch>
                        </div>
                    </div>
                </div>

                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-1"><i class="las la-store"></i> Affichage sur la boutique</h2>
                    <p class="hd-card-subtitle mb-4">Géré depuis le POS et envoyé au site à l'enregistrement.</p>
                    <div class="flex flex-col gap-4">
                        <hd-switch v-model="form.show_prices" label="Afficher les prix sur la boutique" help="Désactivé : le site affiche « Prix sur demande », le panier et les e-mails ne montrent aucun montant, et l'assistant ne donne pas de prix. Les commandes arrivent quand même au POS avec leurs prix."></hd-switch>
                        <div class="rounded-xl border border-[#e3ebff] bg-[#f7f9ff] px-4 py-3 text-[13px]">
                            <div class="font-semibold hd-navy mb-1">Coordonnées affichées sur le site</div>
                            <div class="hd-kv"><span>Téléphone</span><span>{{ settings.shop_contact.contact_phone || '—' }}</span></div>
                            <div class="hd-kv"><span>E-mail</span><span>{{ settings.shop_contact.contact_email || '—' }}</span></div>
                            <div class="hd-kv"><span>Adresse</span><span class="text-right">{{ settings.shop_contact.contact_address || '—' }}</span></div>
                            <p class="hd-help mt-1">Reprises de <a :href="url( '/dashboard/parametres/societe' )" class="hd-link">Paramètres › Société</a> : modifiez-les là-bas, le site suit.</p>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div><label class="hd-label" for="fb">Page Facebook</label><input id="fb" class="hd-input" v-model.trim="form.facebook_url" placeholder="https://facebook.com/…" /></div>
                            <div><label class="hd-label" for="ig">Instagram</label><input id="ig" class="hd-input" v-model.trim="form.instagram_url" placeholder="https://instagram.com/…" /></div>
                            <div><label class="hd-label" for="yt">YouTube</label><input id="yt" class="hd-input" v-model.trim="form.youtube_url" placeholder="https://youtube.com/…" /></div>
                        </div>
                        <p class="hd-help -mt-2">Laissez vide pour ne pas afficher l'icône sur le site.</p>
                        <div v-if="settings.shop_settings_error" class="rounded-xl border border-[#fde2c4] bg-[#fff8f0] px-3.5 py-2.5 text-[13px] text-[#9a4a00]">{{ settings.shop_settings_error }}</div>
                    </div>
                </div>

                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-1"><i class="las la-terminal"></i> Configuration côté boutique</h2>
                    <p class="hd-card-subtitle mb-4">À faire une fois sur le projet de la boutique (Cloudflare Workers).</p>
                    <ol class="flex flex-col gap-4 text-[13.5px]">
                        <li class="flex gap-3">
                            <span class="h-6 w-6 rounded-full bg-[#eaf2ff] text-[#0b6bff] text-[12px] font-bold flex items-center justify-center shrink-0">1</span>
                            <div class="min-w-0 flex-auto">
                                Enregistrer la clé d'intégration comme secret :
                                <div class="mt-2 flex items-center gap-2"><code class="flex-auto min-w-0 truncate rounded-lg bg-[#0a0e45] text-[#dbe6ff] px-3 py-2 text-[12.5px]">npx wrangler secret put POS_API_KEY</code></div>
                            </div>
                        </li>
                        <li class="flex gap-3">
                            <span class="h-6 w-6 rounded-full bg-[#eaf2ff] text-[#0b6bff] text-[12px] font-bold flex items-center justify-center shrink-0">2</span>
                            <div class="min-w-0 flex-auto">
                                Indiquer l'adresse de notification instantanée du POS :
                                <div class="mt-2 flex items-center gap-2">
                                    <code class="flex-auto min-w-0 truncate rounded-lg bg-[#0a0e45] text-[#dbe6ff] px-3 py-2 text-[12.5px]">POS_WEBHOOK_URL={{ settings.webhook_url }}</code>
                                    <button type="button" class="hd-btn icon sm" title="Copier" @click="copyText( settings.webhook_url )"><i class="las la-copy"></i></button>
                                </div>
                                <p class="hd-help">Le POS doit être joignable en HTTPS depuis Internet. Sans cela, les commandes arrivent quand même par la synchronisation de chaque minute.</p>
                            </div>
                        </li>
                        <li class="flex gap-3">
                            <span class="h-6 w-6 rounded-full bg-[#eaf2ff] text-[#0b6bff] text-[12px] font-bold flex items-center justify-center shrink-0">3</span>
                            <div class="min-w-0 flex-auto">Tester la connexion, puis choisir les produits à publier dans <a :href="url( '/dashboard/boutique/produits' )" class="hd-link">Catalogue en ligne</a>.</div>
                        </li>
                    </ol>
                </div>
            </div>

            <div class="xl:col-span-5 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-4"><i class="las la-heartbeat"></i> État</h2>
                    <div class="flex items-center gap-3 mb-4">
                        <span class="hd-stat-icon" :class="statusTone"><i class="las" :class="statusIcon"></i></span>
                        <div class="min-w-0">
                            <div class="font-semibold hd-navy">{{ statusLabel }}</div>
                            <div class="text-[12.5px] hd-muted">{{ statusHint }}</div>
                        </div>
                    </div>
                    <div class="hd-kv"><span>Dernière synchronisation</span><span>{{ settings.last_sync_at ? date( settings.last_sync_at, true ) : '—' }}</span></div>
                    <div class="hd-kv"><span>Dernier envoi de stock</span><span>{{ settings.last_stock_push_at ? date( settings.last_stock_push_at, true ) : '—' }}</span></div>
                    <div class="hd-kv"><span>Produits associés</span><span>{{ settings.linked_products }}</span></div>
                    <div v-if="settings.last_error" class="rounded-xl border border-[#fde2c4] bg-[#fff8f0] px-3.5 py-2.5 text-[13px] text-[#9a4a00] mt-3">{{ settings.last_error }}</div>
                    <div v-if="testResult" class="rounded-xl border border-[#c9f0dc] bg-[#f1fbf6] px-3.5 py-2.5 text-[13px] text-[#0b7a52] mt-3">
                        <b>Connexion réussie.</b> Boutique : {{ testResult.app || 'H Dental Products' }}<template v-if="testResult.time"> · {{ date( testResult.time, true ) }}</template>
                    </div>
                    <button type="button" class="hd-btn w-full justify-center mt-4" :disabled="syncing || ! settings.has_key" @click="sync"><i class="las la-sync" :class="{ 'animate-spin': syncing }"></i> Synchroniser maintenant</button>
                </div>
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-3"><i class="las la-route"></i> Fonctionnement</h2>
                    <ul class="flex flex-col gap-3 text-[13px]">
                        <li class="flex gap-2.5"><i class="las la-arrow-down text-[#0f5ffd] mt-0.5"></i><span><b>Commandes</b> : chaque nouvelle commande du site apparaît dans « Commandes web » (instantanément via notification signée, sinon dans la minute).</span></li>
                        <li class="flex gap-2.5"><i class="las la-arrow-up text-[#0e9f6e] mt-0.5"></i><span><b>Statuts</b> : confirmer, expédier ou annuler ici met à jour le site et prévient le client par e-mail.</span></li>
                        <li class="flex gap-2.5"><i class="las la-arrow-up text-[#0e9f6e] mt-0.5"></i><span><b>Stock & prix</b> : envoyés au site pour les produits associés, seulement quand ils changent.</span></li>
                        <li class="flex gap-2.5"><i class="las la-file-invoice text-[#6d4cff] mt-0.5"></i><span><b>Facturation</b> : une commande web devient une facture du POS en un clic (le stock sort à ce moment).</span></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdSwitch from './components/HdSwitch.vue';
import { api, url, date, notifyError, notifySuccess, copyText } from './shared';

export default {
    name: 'hd-webshop-settings',
    components: { HdPageHeader, HdSpinner, HdSwitch },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return { settings: null as any, form: null as any, saving: false, testing: false, syncing: false, showKey: false, testResult: null as any };
    },
    computed: {
        statusLabel() {
            if ( ! this.settings.url || ! this.settings.has_key ) {
                return 'Non configurée';
            }
            if ( this.settings.last_error ) {
                return 'Erreur de synchronisation';
            }
            return this.settings.enabled ? 'Synchronisation active' : 'Configurée, synchronisation en pause';
        },
        statusHint() {
            if ( ! this.settings.url || ! this.settings.has_key ) {
                return 'Renseignez l\'adresse et la clé d\'intégration.';
            }
            return this.settings.enabled ? 'Commandes et stock échangés chaque minute.' : 'Activez la synchronisation automatique.';
        },
        statusTone() {
            if ( ! this.settings.url || ! this.settings.has_key ) {
                return 'hd-tone-gray';
            }
            return this.settings.last_error ? 'hd-tone-orange' : ( this.settings.enabled ? 'hd-tone-green' : 'hd-tone-blue' );
        },
        statusIcon() {
            return this.settings.last_error ? 'la-exclamation-triangle' : ( this.settings.enabled ? 'la-check-circle' : 'la-plug' );
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        url, date, copyText,
        async load() {
            try {
                this.settings = await api( 'get', url( '/api/hdental/webshop/settings' ) );
                this.form = {
                    url: this.settings.url,
                    api_key: '',
                    enabled: this.settings.enabled,
                    push_stock: this.settings.push_stock,
                    show_prices: this.settings.show_prices,
                    facebook_url: this.settings.facebook_url,
                    instagram_url: this.settings.instagram_url,
                    youtube_url: this.settings.youtube_url,
                };
            } catch ( error ) {
                notifyError( error );
            }
        },
        generateKey() {
            const bytes = new Uint8Array( 24 );
            crypto.getRandomValues( bytes );
            this.form.api_key = Array.from( bytes, byte => byte.toString( 16 ).padStart( 2, '0' ) ).join( '' );
            this.showKey = true;
            copyText( this.form.api_key, 'Clé générée et copiée : enregistrez-la aussi sur la boutique (POS_API_KEY).' );
        },
        async save() {
            this.saving = true;
            try {
                const payload = { ...this.form };
                if ( ! payload.api_key ) {
                    delete payload.api_key;
                }
                const result = await api( 'post', url( '/api/hdental/webshop/settings' ), payload );
                notifySuccess( result.message );
                this.settings = result.data;
                this.form.api_key = '';
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async test() {
            this.testing = true;
            this.testResult = null;
            try {
                if ( this.form.api_key || this.form.url !== this.settings.url ) {
                    await this.save();
                }
                const result = await api( 'post', url( '/api/hdental/webshop/test' ) );
                this.testResult = result.data || {};
                notifySuccess( result.message );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.testing = false;
            }
        },
        async sync() {
            this.syncing = true;
            try {
                const result = await api( 'post', url( '/api/hdental/webshop/sync' ) );
                notifySuccess( result.message );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.syncing = false;
                await this.load();
            }
        },
    },
};
</script>
