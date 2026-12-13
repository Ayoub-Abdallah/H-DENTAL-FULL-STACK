<template>
    <div>
        <hd-page-header title="Connexion & réseau" subtitle="Durée des sessions et ouverture du POS depuis les autres postes du magasin." :breadcrumb="[ { label: 'Paramètres', url: url( '/dashboard/parametres' ) }, { label: 'Connexion & réseau' } ]">
            <template #actions>
                <button type="button" class="hd-btn" :disabled="loading" @click="load"><i class="las la-sync" :class="{ 'animate-spin': loading }"></i> Actualiser</button>
            </template>
        </hd-page-header>

        <div class="hd-segment mb-5">
            <button type="button" :class="{ active: tab === 'network' }" @click="setTab( 'network' )"><i class="las la-network-wired"></i> Accès depuis les autres postes</button>
            <button type="button" :class="{ active: tab === 'session' }" @click="setTab( 'session' )"><i class="las la-user-clock"></i> Sessions</button>
        </div>

        <div v-if="! info" class="py-24"><hd-spinner :size="34" label="Chargement…"></hd-spinner></div>

        <template v-else-if="tab === 'network'">
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="xl:col-span-7 flex flex-col gap-5">
                    <div class="hd-card p-6 flex items-start gap-4">
                        <span class="hd-stat-icon shrink-0" :class="status.tone"><i class="las" :class="status.icon"></i></span>
                        <div class="min-w-0">
                            <h2 class="text-[17px] font-bold hd-navy">{{ status.title }}</h2>
                            <p class="text-[13.5px] hd-muted mt-1">{{ status.text }}</p>
                            <p v-if="info.checked_at" class="text-[12px] hd-muted mt-2">Vérifié {{ date( info.checked_at, true ) }}</p>
                        </div>
                    </div>

                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-1"><i class="las la-link"></i> Adresses à ouvrir sur les autres postes</h2>
                        <p class="hd-card-subtitle mb-4">Tapez une de ces adresses dans Chrome ou Edge, sur un ordinateur ou une tablette du même réseau.</p>
                        <div v-if="info.addresses.length" class="flex flex-col gap-2">
                            <div v-for="( address, index ) of info.addresses" :key="address" class="flex items-center gap-2">
                                <code class="flex-auto min-w-0 truncate rounded-lg bg-[#0a0e45] text-[#dbe6ff] px-3 py-2.5 text-[14px]">{{ address }}</code>
                                <span v-if="address === info.lan" class="hd-badge sm green shrink-0" title="Adresse du PC sur le réseau du magasin : fonctionne sur les ordinateurs, tablettes et téléphones">Réseau local</span>
                                <button type="button" class="hd-btn icon sm" :class="{ 'soft': address === qrAddress }" title="Afficher le QR code de cette adresse" @click="qrChoice = address"><i class="las la-qrcode"></i></button>
                                <button type="button" class="hd-btn icon sm" title="Copier" @click="copyText( address )"><i class="las la-copy"></i></button>
                            </div>
                        </div>
                        <div v-else class="rounded-xl border border-[#e3ebff] bg-[#f7f9ff] px-4 py-3 text-[13.5px] text-[#36406e]">
                            <template v-if="info.desktop">Les adresses s'affichent dès que l'application Windows a démarré (elles sont actualisées chaque minute).</template>
                            <template v-else>Le POS tourne sur un serveur (Docker). Les autres postes ouvrent <strong>http://&lt;adresse IP du serveur&gt;:{{ info.port }}</strong> : l'adresse IP du serveur s'obtient avec <code>ipconfig</code> (Windows) ou <code>ip a</code> (Linux) sur la machine qui héberge le POS.</template>
                        </div>
                        <p v-if="! info.opened_locally" class="hd-help mt-3"><i class="las la-check-circle text-[#0e9f6e]"></i> Vous êtes déjà connecté depuis le réseau : <strong>{{ info.current }}</strong></p>
                    </div>

                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-4"><i class="las la-list-ol"></i> Ouvrir le POS sur un autre poste</h2>
                        <ol class="flex flex-col gap-4 text-[13.5px]">
                            <li v-for="( step, index ) of steps" :key="index" class="flex gap-3">
                                <span class="h-6 w-6 rounded-full bg-[#eaf2ff] text-[#0b6bff] text-[12px] font-bold flex items-center justify-center shrink-0">{{ index + 1 }}</span>
                                <div class="min-w-0"><div class="font-semibold hd-navy">{{ step.title }}</div><div class="hd-muted mt-0.5" v-html="step.text"></div></div>
                            </li>
                        </ol>
                    </div>
                </div>

                <div class="xl:col-span-5 flex flex-col gap-5">
                    <div v-if="qrAddress" class="hd-card p-6 flex flex-col items-center text-center">
                        <h2 class="hd-card-title mb-1"><i class="las la-qrcode"></i> Tablettes et téléphones</h2>
                        <p class="hd-card-subtitle mb-4">Scannez avec l'appareil photo pour ouvrir le POS.</p>
                        <img v-if="qrImage" :src="qrImage" :alt="'QR code de ' + qrAddress" class="w-48 h-48 rounded-xl border border-[#e3ebff] p-2 bg-white" />
                        <code class="mt-3 text-[13px] hd-navy">{{ qrAddress }}</code>
                    </div>

                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3"><i class="las la-shield-alt"></i> Bonnes pratiques</h2>
                        <ul class="flex flex-col gap-3 text-[13px]">
                            <li class="flex gap-2.5"><i class="las la-power-off text-[#0f5ffd] mt-0.5"></i><span><b>Laissez ce PC allumé</b> pendant les heures d'ouverture et désactivez sa mise en veille (Paramètres Windows › Alimentation) : les autres postes passent par lui.</span></li>
                            <li class="flex gap-2.5"><i class="las la-thumbtack text-[#0f5ffd] mt-0.5"></i><span><b>Adresse fixe</b> : utilisez l'adresse avec le nom du PC, ou réservez son adresse IP dans la box internet (« réservation DHCP ») pour qu'elle ne change pas.</span></li>
                            <li class="flex gap-2.5"><i class="las la-lock text-[#0e9f6e] mt-0.5"></i><span><b>Réseau local uniquement</b> : le POS n'est pas accessible depuis Internet, seulement depuis les appareils branchés sur le réseau du magasin.</span></li>
                            <li class="flex gap-2.5"><i class="las la-user-shield text-[#0e9f6e] mt-0.5"></i><span><b>Un compte par personne</b> : chaque vendeur se connecte avec son compte, ses ventes et ses droits suivent (Paramètres › Utilisateurs, Rôles & permissions).</span></li>
                        </ul>
                    </div>

                    <div class="hd-card p-6">
                        <h2 class="hd-card-title mb-3"><i class="las la-tools"></i> Si un poste n'arrive pas à se connecter</h2>
                        <ul class="flex flex-col gap-2.5 text-[13px] list-disc pl-5">
                            <li>Vérifiez que ce PC est allumé et que le POS tourne (icône <b>H</b> près de l'horloge).</li>
                            <li>Essayez l'adresse avec les chiffres (adresse IP) au lieu du nom du PC.</li>
                            <li v-if="info.desktop">Clic droit sur l'icône <b>H</b> › <b>Autoriser l'accès réseau (pare-feu Windows)</b>, puis acceptez la demande de Windows.</li>
                            <li>Le poste doit être sur le même réseau : un Wi-Fi « invité » isole souvent les appareils, utilisez le réseau principal.</li>
                            <li>Un antivirus avec pare-feu (Kaspersky, ESET…) peut bloquer le port {{ info.port }} : autorisez « H Dental POS » dans ses réglages.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </template>

        <template v-else>
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
                <div class="xl:col-span-8 hd-card p-6">
                    <h2 class="hd-card-title mb-1"><i class="las la-user-clock"></i> Quand fermer la session des utilisateurs ?</h2>
                    <p class="hd-card-subtitle mb-5">S'applique à tous les postes (caisse, bureau, tablettes) dès leur prochaine action.</p>
                    <div class="flex flex-col gap-3">
                        <label v-for="option of sessionOptions" :key="option.value" class="rounded-xl border px-4 py-3.5 flex items-start gap-3 cursor-pointer transition"
                            :class="session.mode === option.value ? 'border-[#0f5ffd] bg-[#eef4ff] ring-2 ring-[#0f5ffd]/15' : 'border-[#dfe7fa] bg-white hover:bg-[#f7f9ff]'">
                            <input type="radio" name="session_mode" :value="option.value" v-model="session.mode" class="mt-1" />
                            <span class="min-w-0">
                                <span class="flex items-center gap-2 flex-wrap"><span class="font-semibold hd-navy">{{ option.label }}</span><span v-if="option.badge" class="hd-badge sm" :class="option.badgeTone">{{ option.badge }}</span></span>
                                <span class="block text-[13px] hd-muted mt-0.5">{{ option.text }}</span>
                                <span v-if="option.value !== 'stay' && session.mode === option.value" class="flex items-center gap-2 mt-3">
                                    <span class="text-[13px] hd-navy">{{ option.value === 'close' ? 'Et après' : 'Après' }}</span>
                                    <input type="number" min="5" max="1440" step="5" class="hd-input sm w-24 text-right" v-model.number="session.minutes" aria-label="Minutes d'inactivité" />
                                    <span class="text-[13px] hd-navy">minutes sans activité</span>
                                </span>
                            </span>
                        </label>
                    </div>
                    <div class="flex justify-end mt-5">
                        <button type="button" class="hd-btn primary" :disabled="saving" @click="saveSession"><i class="las la-save"></i> Enregistrer</button>
                    </div>
                </div>
                <div class="xl:col-span-4 hd-card p-6 text-[13px] text-[#36406e] flex flex-col gap-3">
                    <h2 class="hd-card-title"><i class="las la-info-circle"></i> À savoir</h2>
                    <p>Se déconnecter reste toujours possible à la main (menu en haut à droite › Déconnexion).</p>
                    <p><b>Rester connecté</b> est pratique pour une caisse partagée, mais évitez-le sur un poste que des personnes extérieures peuvent utiliser.</p>
                    <p>Avec la déconnexion automatique, un utilisateur qui revient après la limite retrouve la page de connexion ; ce qui était déjà enregistré n'est pas perdu.</p>
                </div>
            </div>
        </template>
    </div>
</template>
<script lang="ts">
import QRCode from 'qrcode';
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import { api, url, date, notifyError, notifySuccess, copyText } from './shared';

export default {
    name: 'hd-access-settings',
    components: { HdPageHeader, HdSpinner },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            tab: 'network',
            loading: false,
            saving: false,
            info: null as any,
            session: { mode: 'inactivity', minutes: 120 },
            qrImage: '',
            qrChoice: '',
            sessionOptions: [
                { value: 'stay', label: 'Rester connecté', text: 'La session ne se ferme jamais d\'elle-même : chacun reste connecté sur son poste jusqu\'à ce qu\'il se déconnecte.', badge: '', badgeTone: '' },
                { value: 'inactivity', label: 'Déconnecter après une période sans activité', text: 'La session se ferme quand le poste n\'est pas utilisé pendant la durée choisie.', badge: 'Recommandé', badgeTone: 'green' },
                { value: 'close', label: 'Déconnecter à la fermeture de l\'application ou du navigateur', text: 'Il faut se reconnecter à chaque ouverture du POS (et après la durée choisie sans activité).', badge: 'Le plus sûr', badgeTone: 'blue' },
            ],
        };
    },
    computed: {
        status() {
            const info = this.info;
            if ( ! info.desktop ) {
                return { tone: 'hd-tone-blue', icon: 'la-server', title: 'POS installé sur un serveur', text: `Les autres postes du réseau ouvrent le POS sur le port ${info.port} du serveur qui l'héberge.` };
            }
            if ( info.firewall === 'ok' ) {
                return { tone: 'hd-tone-green', icon: 'la-check-circle', title: 'Les autres postes peuvent se connecter', text: `Ce PC partage le POS sur le réseau du magasin (port ${info.port}, réseau local uniquement).` };
            }
            if ( info.firewall === 'missing' ) {
                return { tone: 'hd-tone-orange', icon: 'la-exclamation-triangle', title: 'Le pare-feu Windows bloque les autres postes', text: 'Clic droit sur l\'icône H près de l\'horloge › « Autoriser l\'accès réseau (pare-feu Windows) », puis acceptez la demande de Windows.' };
            }
            return { tone: 'hd-tone-blue', icon: 'la-hourglass-half', title: 'Vérification en cours', text: 'L\'état du réseau est vérifié par l\'application Windows chaque minute.' };
        },
        /**
         * The shop network (LAN) address by default: phones and tablets can't open a Windows PC name.
         */
        qrAddress(): string {
            const addresses = this.info?.addresses || [];
            if ( this.qrChoice && addresses.includes( this.qrChoice ) ) {
                return this.qrChoice;
            }
            return this.info?.lan || addresses.find( address => /\/\/\d+\.\d+\.\d+\.\d+/.test( address ) ) || addresses[ 0 ] || '';
        },
        steps() {
            const escape = ( text: string ) => text.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' );
            const address = escape( this.info?.lan || this.info?.addresses?.[ 0 ] || `http://<adresse IP du PC>:${this.info?.port || 8900}` );
            return [
                { title: 'Même réseau', text: 'Branchez l\'autre ordinateur ou la tablette sur le même réseau que ce PC (même box, même Wi-Fi ou même switch).' },
                { title: 'Ouvrir le navigateur', text: `Sur l'autre poste, ouvrez Chrome ou Edge et tapez <code>${address}</code> dans la barre d'adresse.` },
                { title: 'Se connecter', text: 'Chacun se connecte avec son propre nom d\'utilisateur et mot de passe.' },
                { title: 'Garder un raccourci', text: 'Ajoutez la page aux favoris, ou créez un raccourci sur le bureau (Chrome › ⋮ › Caster, enregistrer et partager › Créer un raccourci).' },
                { title: 'Tablettes et téléphones', text: 'Scannez le QR code de cette page avec l\'appareil photo.' },
            ];
        },
    },
    watch: {
        qrAddress: {
            async handler( address: string ) {
                this.qrImage = address ? await QRCode.toDataURL( address, { margin: 1, width: 192, color: { dark: '#0a0e45', light: '#ffffff' } } ).catch( () => '' ) : '';
            },
        },
    },
    mounted() {
        const hash = window.location.hash.replace( '#', '' );
        if ( [ 'network', 'session' ].includes( hash ) ) {
            this.tab = hash;
        }
        this.load();
    },
    methods: {
        url, date, copyText,
        setTab( tab: string ) {
            this.tab = tab;
            history.replaceState( null, '', `#${tab}` );
        },
        async load() {
            this.loading = true;
            try {
                this.info = await api( 'get', url( '/api/hdental/access' ) );
                this.session = { ...this.info.session };
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        async saveSession() {
            this.saving = true;
            try {
                const result = await api( 'post', url( '/api/hdental/access/session' ), this.session );
                this.session = { ...result.data };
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
