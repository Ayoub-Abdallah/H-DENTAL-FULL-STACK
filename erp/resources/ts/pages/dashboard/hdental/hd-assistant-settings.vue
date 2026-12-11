<template>
    <div>
        <hd-page-header title="Réglages de l'assistant" subtitle="Intelligence artificielle, personnalité, widget du site et WhatsApp." :breadcrumb="[ { label: 'Assistant IA', url: url( '/dashboard/assistant' ) }, { label: 'Réglages' } ]">
            <template #badge>
                <span v-if="settings && settings.ready" class="hd-badge green"><span class="hd-dot bg-current !w-1.5 !h-1.5"></span> En ligne</span>
                <span v-else-if="settings && settings.enabled" class="hd-badge orange">Mode simplifié (sans clé API)</span>
                <span v-else-if="settings" class="hd-badge gray">Désactivé</span>
                <span v-if="settings && settings.hosted" class="hd-badge blue"><i class="las la-cloud"></i> Hébergé avec la boutique</span>
            </template>
            <template #actions>
                <button type="button" class="hd-btn primary" :disabled="saving || ! form" @click="save"><i class="las la-save"></i> Enregistrer</button>
            </template>
        </hd-page-header>

        <div v-if="settings && settings.hosted_error" class="hd-card p-4 mb-5 flex items-start gap-3 border-l-4 !border-l-[#f59e0b]">
            <i class="las la-exclamation-triangle text-[22px] text-[#f59e0b] shrink-0"></i>
            <div class="text-[13.5px]"><span class="font-semibold hd-navy">La boutique n'a pas encore reçu les derniers réglages :</span> {{ settings.hosted_error }}</div>
        </div>
        <div v-else-if="settings && settings.hosted" class="hd-card p-4 mb-5 flex items-start gap-3">
            <i class="las la-cloud text-[22px] text-[#0f5ffd] shrink-0"></i>
            <div class="text-[13.5px] hd-muted">L'assistant fonctionne en ligne avec la boutique (<a :href="settings.shop_url" target="_blank" rel="noopener" class="hd-link">{{ settings.shop_url }}</a>), 24 h/24, même quand le POS est éteint. Ce que vous enregistrez ici lui est envoyé ; les conversations arrivent dans la boîte de réception du POS.</div>
        </div>

        <div v-if="! form" class="py-24"><hd-spinner :size="34"></hd-spinner></div>
        <div v-else class="grid grid-cols-1 2xl:grid-cols-[minmax(0,1fr)_420px] gap-5 items-start">
            <div class="min-w-0">
                <div class="hd-tabs mb-5">
                    <button v-for="item of tabs" :key="item.value" type="button" :class="{ active: tab === item.value }" @click="tab = item.value"><i :class="item.icon"></i>{{ item.label }}</button>
                </div>

                <!-- Intelligence -->
                <div v-show="tab === 'ai'" class="flex flex-col gap-5">
                    <div class="hd-card p-6 flex flex-col gap-5">
                        <hd-switch v-model="form.enabled" label="Assistant activé" help="Répond automatiquement sur le site et sur WhatsApp. Désactivé : le message d'absence est envoyé et la conversation est signalée à l'équipe."></hd-switch>
                        <div class="hd-divider pt-5">
                            <label class="hd-label" for="ai-key">Clé API Google Gemini</label>
                            <div class="flex gap-2">
                                <hd-password-input id="ai-key" class="font-mono" v-model.trim="form.api_key" :placeholder="settings.has_api_key ? 'Enregistrée (' + settings.api_key_hint + ') — laisser vide pour conserver' : 'AIza…'" autocomplete="off"></hd-password-input>
                                <button v-if="settings.has_api_key" type="button" class="hd-btn icon" title="Supprimer la clé" @click="clearSecret( 'api_key' )"><i class="las la-trash"></i></button>
                            </div>
                            <p class="hd-help">Clé gratuite à créer sur <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener" class="hd-link">aistudio.google.com/apikey</a>. Sans clé, l'assistant répond en mode simplifié (recherche dans le catalogue et la base de connaissances).</p>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="hd-label">Modèle</label>
                                <div class="flex gap-2">
                                    <hd-select v-model="form.model" :options="modelOptions" class="flex-auto" searchable></hd-select>
                                    <button type="button" class="hd-btn icon" :disabled="loadingModels" title="Charger les modèles disponibles pour la clé" @click="loadModels"><i class="las la-sync" :class="{ 'animate-spin': loadingModels }"></i></button>
                                </div>
                                <p class="hd-help">« Flash-Lite (dernière version) » : rapide, économique et jamais retiré, recommandé. Si un modèle est retiré par Google, l'assistant bascule automatiquement sur un modèle actuel.</p>
                            </div>
                            <div>
                                <label class="hd-label" for="ai-temperature">Créativité · {{ Number( form.temperature ).toFixed( 1 ) }}</label>
                                <input id="ai-temperature" type="range" min="0" max="1" step="0.1" v-model.number="form.temperature" class="w-full accent-[#0f5ffd] mt-2" />
                                <p class="hd-help">0 = réponses factuelles et constantes · 1 = plus variées. Recommandé : 0,3 – 0,5.</p>
                            </div>
                            <div>
                                <label class="hd-label" for="ai-tokens">Longueur maximale d'une réponse</label>
                                <input id="ai-tokens" type="number" min="128" max="8192" step="64" class="hd-input" v-model.number="form.max_tokens" />
                                <p class="hd-help">En jetons (≈ 0,75 mot). 1024 convient à la plupart des réponses.</p>
                            </div>
                            <div>
                                <label class="hd-label" for="ai-history">Mémoire de la conversation</label>
                                <input id="ai-history" type="number" min="2" max="40" class="hd-input" v-model.number="form.history_size" />
                                <p class="hd-help">Nombre de messages précédents relus à chaque réponse.</p>
                            </div>
                        </div>
                    </div>
                    <div class="hd-card p-6 flex flex-col gap-5">
                        <h2 class="hd-card-title"><i class="las la-tools"></i> Ce que l'assistant peut faire</h2>
                        <hd-switch v-model="form.show_prices" label="Donner les prix" help="Prix de vente TTC du POS, à jour."></hd-switch>
                        <hd-switch v-model="form.show_stock" label="Donner les quantités en stock" help="Sinon, seulement « En stock / Stock limité / Rupture »."></hd-switch>
                        <hd-switch v-model="form.allow_orders" label="Prendre des commandes" help="L'assistant récapitule et enregistre une commande dans « Commandes web », à confirmer par l'équipe."></hd-switch>
                        <div class="rounded-xl bg-[#f5f8ff] border border-[#e3ebff] px-4 py-3 text-[13px] text-[#33407a]">
                            Toujours actifs : recherche dans le catalogue, fiche produit, base de connaissances, transfert à un conseiller et suivi des questions sans réponse.
                        </div>
                    </div>
                </div>

                <!-- Persona -->
                <div v-show="tab === 'persona'" class="flex flex-col gap-5">
                    <div class="hd-card p-6">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div><label class="hd-label" for="p-name">Prénom de l'assistant</label><input id="p-name" class="hd-input" v-model="form.name" maxlength="60" /></div>
                            <div><label class="hd-label" for="p-role">Rôle</label><input id="p-role" class="hd-input" v-model="form.role" maxlength="160" /></div>
                            <div><label class="hd-label" for="p-tone">Ton</label><input id="p-tone" class="hd-input" v-model="form.tone" maxlength="160" /></div>
                        </div>
                        <div class="mt-4"><label class="hd-label" for="p-greeting">Message d'accueil</label><textarea id="p-greeting" rows="2" class="hd-textarea" v-model="form.greeting" maxlength="600"></textarea><p class="hd-help">Affiché à l'ouverture du chat sur le site.</p></div>
                    </div>
                    <div class="hd-card p-6 flex flex-col gap-4">
                        <div><label class="hd-label" for="p-instructions">Consignes</label><textarea id="p-instructions" rows="5" class="hd-textarea" v-model="form.instructions" maxlength="6000"></textarea><p class="hd-help">Style, longueur, ce qu'il doit toujours proposer… En langage naturel.</p></div>
                        <div><label class="hd-label" for="p-shop">Informations boutique</label><textarea id="p-shop" rows="4" class="hd-textarea" v-model="form.shop_info" maxlength="4000"></textarea><p class="hd-help">Faits que l'assistant doit connaître en permanence (horaires, livraison, paiement…). Pour le détail, utilisez la <a :href="url( '/dashboard/assistant/connaissances' )" class="hd-link">base de connaissances</a> ({{ settings.knowledge_count }} article(s) actif(s)).</p></div>
                        <div><label class="hd-label" for="p-forbidden">Sujets interdits</label><textarea id="p-forbidden" rows="2" class="hd-textarea" v-model="form.forbidden_topics" maxlength="1500"></textarea></div>
                    </div>
                    <div class="hd-card p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div><label class="hd-label" for="p-handoff">Message de transfert à un conseiller</label><textarea id="p-handoff" rows="3" class="hd-textarea" v-model="form.handoff_message" maxlength="600"></textarea></div>
                        <div><label class="hd-label" for="p-offline">Message d'absence</label><textarea id="p-offline" rows="3" class="hd-textarea" v-model="form.offline_message" maxlength="600"></textarea><p class="hd-help">Envoyé quand l'assistant est désactivé.</p></div>
                    </div>
                </div>

                <!-- Widget -->
                <div v-show="tab === 'widget'" class="flex flex-col gap-5">
                    <div class="hd-card p-6 flex flex-col gap-5">
                        <hd-switch v-model="form.widget_enabled" label="Chat sur le site" help="Bulle de discussion en bas de page de la boutique."></hd-switch>
                        <div class="hd-divider pt-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div><label class="hd-label" for="w-title">Titre</label><input id="w-title" class="hd-input" v-model="form.widget_title" maxlength="60" /></div>
                            <div><label class="hd-label" for="w-subtitle">Sous-titre</label><input id="w-subtitle" class="hd-input" v-model="form.widget_subtitle" maxlength="80" /></div>
                            <div>
                                <label class="hd-label" for="w-color">Couleur</label>
                                <div class="flex gap-2"><input id="w-color" type="color" class="h-11 w-14 rounded-xl border border-[#dfe6f5] p-1 bg-white cursor-pointer" v-model="form.widget_color" /><input class="hd-input font-mono" v-model="form.widget_color" maxlength="7" aria-label="Code couleur" /></div>
                            </div>
                            <div>
                                <label class="hd-label">Position</label>
                                <div class="hd-segment w-full"><button type="button" class="flex-1 justify-center" :class="{ active: form.widget_position === 'left' }" @click="form.widget_position = 'left'">Gauche</button><button type="button" class="flex-1 justify-center" :class="{ active: form.widget_position === 'right' }" @click="form.widget_position = 'right'">Droite</button></div>
                            </div>
                        </div>
                        <div v-if="! settings.hosted">
                            <label class="hd-label" for="w-origins">Sites autorisés</label>
                            <textarea id="w-origins" rows="2" class="hd-textarea font-mono text-[12.5px]" v-model="form.widget_origins" placeholder="https://hdentalproducts.dz&#10;https://www.hdentalproducts.dz"></textarea>
                            <p class="hd-help">Un site par ligne. Vide = tout site connaissant la clé (déconseillé en production).</p>
                        </div>
                        <div v-if="! settings.hosted">
                            <label class="hd-label" for="w-product-url">Lien des fiches produit</label>
                            <input id="w-product-url" class="hd-input font-mono text-[12.5px]" v-model.trim="form.product_url_template" placeholder="https://hdentalproducts.dz/produits/{sku}" />
                            <p class="hd-help">Les cartes produits du chat pointent vers le site. {sku} = référence du produit en ligne associé, {slug} = nom du produit.</p>
                        </div>
                    </div>
                    <div v-if="settings.hosted" class="hd-card p-6">
                        <h2 class="hd-card-title mb-1"><i class="las la-check-circle text-[#16a34a]"></i> Chat intégré à la boutique</h2>
                        <p class="hd-card-subtitle">La bulle de chat s'affiche sur toutes les pages de <a :href="settings.shop_url" target="_blank" rel="noopener" class="hd-link">{{ settings.shop_url }}</a> dès que « Chat du site activé » est coché. Aucun code à installer ; les fiches produit s'ouvrent directement sur la boutique.</p>
                    </div>
                    <div v-else class="hd-card p-6">
                        <h2 class="hd-card-title mb-1"><i class="las la-code"></i> Code à intégrer</h2>
                        <p class="hd-card-subtitle mb-4">À coller une fois dans la page de la boutique, juste avant &lt;/body&gt;.</p>
                        <div class="relative">
                            <pre class="rounded-xl bg-[#0a0e45] text-[#dbe6ff] p-4 pr-14 text-[12.5px] whitespace-pre-wrap break-all">{{ settings.widget_snippet }}</pre>
                            <button type="button" class="hd-btn icon sm absolute top-2.5 right-2.5" title="Copier" @click="copyText( settings.widget_snippet )"><i class="las la-copy"></i></button>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 mt-3">
                            <button type="button" class="hd-btn sm" @click="regenerate( 'widget_key' )"><i class="las la-key"></i> Nouvelle clé du widget</button>
                            <span class="text-[12px] hd-muted">L'ancien code cessera de fonctionner.</span>
                        </div>
                    </div>
                </div>

                <!-- WhatsApp -->
                <div v-show="tab === 'whatsapp'" class="flex flex-col gap-5">
                    <div class="hd-card p-6 flex flex-col gap-5">
                        <div class="flex items-start gap-3">
                            <span class="hd-stat-icon hd-tone-green shrink-0"><i class="lab la-whatsapp"></i></span>
                            <div class="min-w-0">
                                <h2 class="hd-card-title">WhatsApp Business (API Cloud de Meta)</h2>
                                <p class="text-[13px] hd-muted mt-0.5">L'assistant répond sur votre numéro WhatsApp Business ; vous reprenez la main depuis « Conversations ». Réponse libre possible jusqu'à 24 h après le dernier message du client.</p>
                            </div>
                        </div>
                        <hd-switch v-model="form.wa_enabled" label="Répondre sur WhatsApp" :help="settings.whatsapp_ready ? 'Numéro connecté.' : 'Renseignez les identifiants ci-dessous puis testez.'"></hd-switch>
                        <div class="hd-divider pt-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div><label class="hd-label" for="wa-phone-id">Identifiant du numéro (Phone number ID)</label><input id="wa-phone-id" class="hd-input font-mono" v-model.trim="form.wa_phone_number_id" inputmode="numeric" /></div>
                            <div><label class="hd-label" for="wa-waba">Identifiant du compte WhatsApp Business</label><input id="wa-waba" class="hd-input font-mono" v-model.trim="form.wa_business_account_id" inputmode="numeric" /></div>
                            <div class="md:col-span-2">
                                <label class="hd-label" for="wa-token">Jeton d'accès permanent (utilisateur système)</label>
                                <div class="flex gap-2">
                                    <hd-password-input id="wa-token" class="font-mono" v-model.trim="form.wa_access_token" :placeholder="settings.has_wa_access_token ? 'Enregistré (' + settings.wa_access_token_hint + ')' : 'EAAG…'" autocomplete="off"></hd-password-input>
                                    <button v-if="settings.has_wa_access_token" type="button" class="hd-btn icon" title="Supprimer" @click="clearSecret( 'wa_access_token' )"><i class="las la-trash"></i></button>
                                </div>
                            </div>
                            <div>
                                <label class="hd-label" for="wa-secret">Clé secrète de l'application Meta</label>
                                <div class="flex gap-2">
                                    <hd-password-input id="wa-secret" class="font-mono" v-model.trim="form.wa_app_secret" :placeholder="settings.has_wa_app_secret ? 'Enregistrée (' + settings.wa_app_secret_hint + ')' : 'App secret'" autocomplete="off"></hd-password-input>
                                    <button v-if="settings.has_wa_app_secret" type="button" class="hd-btn icon" title="Supprimer" @click="clearSecret( 'wa_app_secret' )"><i class="las la-trash"></i></button>
                                </div>
                                <p class="hd-help">Vérifie que les messages reçus viennent bien de Meta.</p>
                            </div>
                            <div><label class="hd-label" for="wa-display">Numéro affiché</label><input id="wa-display" class="hd-input" v-model.trim="form.wa_display_phone" placeholder="+213 5xx xx xx xx" /><p class="hd-help">Ajoute un bouton WhatsApp dans le chat du site.</p></div>
                            <div><label class="hd-label" for="wa-version">Version de l'API Graph</label><input id="wa-version" class="hd-input font-mono" v-model.trim="form.wa_graph_version" placeholder="v21.0" /></div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="hd-btn" :disabled="testingWhatsApp" @click="testWhatsApp"><i class="las la-heartbeat"></i> Tester la connexion</button>
                        </div>
                    </div>
                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-1"><i class="las la-link"></i> Webhook à déclarer dans Meta</h2>
                        <p class="hd-card-subtitle mb-4">Meta for Developers › votre application › WhatsApp › Configuration › Webhook, puis abonnez-vous au champ « messages ».</p>
                        <label class="hd-label">URL de rappel</label>
                        <div class="flex gap-2 mb-4"><input class="hd-input font-mono text-[12.5px]" :value="settings.whatsapp_webhook_url" readonly /><button type="button" class="hd-btn icon" title="Copier" @click="copyText( settings.whatsapp_webhook_url )"><i class="las la-copy"></i></button></div>
                        <label class="hd-label">Jeton de vérification</label>
                        <div class="flex gap-2"><input class="hd-input font-mono text-[12.5px]" :value="settings.wa_verify_token" readonly /><button type="button" class="hd-btn icon" title="Copier" @click="copyText( settings.wa_verify_token )"><i class="las la-copy"></i></button><button type="button" class="hd-btn icon" title="Régénérer" @click="regenerate( 'wa_verify_token' )"><i class="las la-redo-alt"></i></button></div>
                        <p v-if="settings.hosted" class="hd-help mt-3">Les messages WhatsApp arrivent sur la boutique en ligne : rien à ouvrir sur le POS. Enregistrez d'abord les réglages, puis déclarez cette adresse dans Meta.</p>
                        <p v-else class="hd-help mt-3">Le POS doit être accessible en HTTPS depuis Internet pour recevoir les messages WhatsApp.</p>
                    </div>
                </div>
            </div>

            <!-- Playground -->
            <div class="hd-card overflow-hidden flex flex-col 2xl:sticky 2xl:top-4 h-[640px]">
                <div class="px-5 py-4 border-b border-[#eef2fb] flex items-center gap-3">
                    <span class="h-10 w-10 rounded-full flex items-center justify-center text-white text-[18px] shrink-0" :style="{ background: form.widget_color }"><i class="las la-robot"></i></span>
                    <div class="min-w-0 flex-auto">
                        <div class="font-semibold hd-navy truncate">Tester {{ form.name || 'l\'assistant' }}</div>
                        <div class="text-[12px] hd-muted">Avec les réglages enregistrés · non compté dans les statistiques</div>
                    </div>
                    <button type="button" class="hd-btn icon sm ghost" title="Nouvelle conversation" @click="resetPlayground"><i class="las la-redo-alt"></i></button>
                </div>
                <div ref="thread" class="flex-auto overflow-y-auto hd-scroll p-4 flex flex-col gap-4 bg-[#fcfdff]">
                    <div class="rounded-2xl bg-[#f1f4fb] px-3.5 py-2.5 text-[13.5px] max-w-[85%]">{{ form.greeting }}</div>
                    <template v-for="message of playground" :key="message.id">
                        <hd-chat-message :message="message" contact-name="Vous"></hd-chat-message>
                        <div v-if="message.trace && message.trace.length" class="flex flex-wrap gap-1 justify-end -mt-2">
                            <span v-for="( call, index ) of message.trace" :key="index" class="text-[11px] rounded-md bg-[#eef6ff] text-[#0b6bff] px-1.5 py-0.5 font-mono" :title="JSON.stringify( call.args )">{{ call.name }}</span>
                        </div>
                    </template>
                    <div v-if="thinking" class="flex justify-end"><span class="rounded-2xl bg-[#eaf2ff] px-4 py-3 flex gap-1"><span class="h-2 w-2 rounded-full bg-[#0f5ffd] animate-bounce"></span><span class="h-2 w-2 rounded-full bg-[#0f5ffd] animate-bounce [animation-delay:120ms]"></span><span class="h-2 w-2 rounded-full bg-[#0f5ffd] animate-bounce [animation-delay:240ms]"></span></span></div>
                </div>
                <div class="p-3 border-t border-[#eef2fb]">
                    <div class="flex flex-wrap gap-1.5 mb-2" v-if="! playground.length">
                        <button v-for="example of examples" :key="example" type="button" class="text-[12px] rounded-full border border-[#dfe6f5] px-2.5 py-1 hover:bg-[#f5f8ff]" @click="draft = example; sendPlayground()">{{ example }}</button>
                    </div>
                    <div class="flex gap-2">
                        <input v-model="draft" class="hd-input flex-auto" placeholder="Écrivez comme un client…" @keydown.enter.prevent="sendPlayground" aria-label="Message de test" />
                        <button type="button" class="hd-btn primary icon" :disabled="thinking || ! draft.trim()" aria-label="Envoyer" @click="sendPlayground"><i class="las la-paper-plane"></i></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPasswordInput from './components/HdPasswordInput.vue';
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdSwitch from './components/HdSwitch.vue';
import HdSelect from './components/HdSelect.vue';
import HdChatMessage from './components/HdChatMessage.vue';
import { api, url, notifyError, notifySuccess, copyText, confirmAction } from './shared';

const secretFields = [ 'api_key', 'wa_access_token', 'wa_app_secret' ];

export default {
    name: 'hd-assistant-settings',
    components: { HdPageHeader, HdSpinner, HdSwitch, HdSelect, HdChatMessage, HdPasswordInput },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            settings: null as any,
            form: null as any,
            tab: 'ai',
            saving: false,
            models: [] as any[],
            loadingModels: false,
            testingWhatsApp: false,
            playground: [] as any[],
            token: null as string | null,
            draft: '',
            thinking: false,
            tabs: [
                { value: 'ai', label: 'Intelligence', icon: 'las la-brain' },
                { value: 'persona', label: 'Personnalité', icon: 'las la-user-astronaut' },
                { value: 'widget', label: 'Chat du site', icon: 'las la-comment-dots' },
                { value: 'whatsapp', label: 'WhatsApp', icon: 'lab la-whatsapp' },
            ],
            examples: [ 'Vous avez du composite A2 ?', 'Quels sont les délais de livraison à Oran ?', 'Je veux commander 2 boîtes de gants M' ],
        };
    },
    computed: {
        modelOptions() {
            const defaults = [
                { id: 'gemini-flash-lite-latest', name: 'Gemini Flash-Lite (dernière version, recommandé)' },
                { id: 'gemini-flash-latest', name: 'Gemini Flash (dernière version)' },
                { id: 'gemini-3.5-flash-lite', name: 'Gemini 3.5 Flash-Lite' },
                { id: 'gemini-3.5-flash', name: 'Gemini 3.5 Flash' },
            ];
            const list = this.models.length ? this.models : defaults;
            const options = list.map( model => ({ value: model.id, label: model.name + ' · ' + model.id }) );
            if ( this.form && this.form.model && ! options.find( option => option.value === this.form.model ) ) {
                options.unshift( { value: this.form.model, label: this.form.model } );
            }
            return options;
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        url, copyText,
        fill( settings: any ) {
            this.settings = settings;
            const form = { ...settings };
            secretFields.forEach( key => {
                form[ key ] = '';
            });
            this.form = form;
        },
        async load() {
            try {
                this.fill( await api( 'get', url( '/api/hdental/assistant/settings' ) ) );
                if ( this.settings.has_api_key ) {
                    this.loadModels( true );
                }
            } catch ( error ) {
                notifyError( error );
            }
        },
        payload() {
            const payload = { ...this.form };
            secretFields.forEach( key => {
                if ( ! payload[ key ] ) {
                    delete payload[ key ];
                }
            });
            [ 'ready', 'whatsapp_webhook_url', 'whatsapp_ready', 'widget_script_url', 'widget_snippet', 'knowledge_count', 'widget_key', 'wa_verify_token', 'hosted', 'shop_url', 'hosted_error' ].forEach( key => delete payload[ key ] );
            Object.keys( payload ).filter( key => key.startsWith( 'has_' ) || key.endsWith( '_hint' ) ).forEach( key => delete payload[ key ] );
            return payload;
        },
        async save() {
            this.saving = true;
            try {
                const hadNewKey = !! this.form.api_key;
                const result = await api( 'post', url( '/api/hdental/assistant/settings' ), this.payload() );
                notifySuccess( result.message );
                this.fill( result.data );
                if ( hadNewKey ) {
                    this.loadModels( true );
                }
                return true;
            } catch ( error ) {
                notifyError( error );
                return false;
            } finally {
                this.saving = false;
            }
        },
        async clearSecret( key: string ) {
            if ( ! await confirmAction( 'Supprimer la clé', 'La clé enregistrée sera effacée.', { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'post', url( '/api/hdental/assistant/settings' ), { [ 'clear_' + key ]: true } );
                notifySuccess( result.message );
                this.fill( result.data );
            } catch ( error ) {
                notifyError( error );
            }
        },
        async regenerate( key: string ) {
            if ( ! await confirmAction( 'Générer une nouvelle clé', key === 'widget_key' ? 'Le code du widget déjà installé sur le site devra être remplacé.' : 'Le jeton devra être mis à jour dans la configuration du webhook Meta.', { confirmLabel: 'Générer' } ) ) {
                return;
            }
            try {
                const result = await api( 'post', url( '/api/hdental/assistant/settings/regenerate' ), { key } );
                notifySuccess( result.message );
                const form = this.form;
                this.fill( result.data );
                Object.keys( form ).forEach( name => {
                    if ( ! [ 'widget_key', 'wa_verify_token', 'widget_snippet' ].includes( name ) && name in this.form ) {
                        this.form[ name ] = form[ name ];
                    }
                });
            } catch ( error ) {
                notifyError( error );
            }
        },
        async loadModels( silent = false ) {
            this.loadingModels = true;
            try {
                const response = await api( 'post', url( '/api/hdental/assistant/models' ), this.form.api_key ? { api_key: this.form.api_key } : {} );
                this.models = response.data;
                if ( ! silent ) {
                    notifySuccess( `${this.models.length} modèle(s) disponible(s) pour cette clé.` );
                }
            } catch ( error ) {
                if ( ! silent ) {
                    notifyError( error );
                }
            } finally {
                this.loadingModels = false;
            }
        },
        async testWhatsApp() {
            this.testingWhatsApp = true;
            try {
                if ( this.form.wa_access_token || this.form.wa_app_secret || this.form.wa_phone_number_id !== this.settings.wa_phone_number_id ) {
                    if ( ! await this.save() ) {
                        return;
                    }
                }
                const result = await api( 'post', url( '/api/hdental/assistant/whatsapp/test' ) );
                notifySuccess( result.message );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.testingWhatsApp = false;
            }
        },
        resetPlayground() {
            this.playground = [];
            this.token = null;
        },
        scrollDown() {
            this.$nextTick( () => {
                const thread = this.$refs.thread as HTMLElement | undefined;
                if ( thread ) {
                    thread.scrollTop = thread.scrollHeight;
                }
            });
        },
        async sendPlayground() {
            const message = this.draft.trim();
            if ( ! message || this.thinking ) {
                return;
            }
            this.draft = '';
            this.playground.push( { id: 'u' + Date.now(), role: 'user', content: message, created_at: new Date().toISOString() } );
            this.thinking = true;
            this.scrollDown();
            try {
                const response = await api( 'post', url( '/api/hdental/assistant/playground' ), { message, token: this.token } );
                this.token = response.token;
                if ( response.reply ) {
                    this.playground.push( { ...response.reply, trace: response.trace } );
                }
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.thinking = false;
                this.scrollDown();
            }
        },
    },
};
</script>
