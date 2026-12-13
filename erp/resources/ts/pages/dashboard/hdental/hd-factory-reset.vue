<template>
    <div>
        <hd-page-header title="Réinitialisation" subtitle="Effacez en une fois ce que vous choisissez (par exemple les ventes de test avant l'ouverture), au lieu de supprimer élément par élément." :breadcrumb="[ { label: 'Paramètres', url: url( '/dashboard/parametres' ) }, { label: 'Réinitialisation' } ]"></hd-page-header>

        <div v-if="! info" class="py-24"><hd-spinner :size="34"></hd-spinner></div>

        <div v-else-if="done" class="hd-card p-8 max-w-3xl">
            <h2 class="hd-card-title flex items-center gap-2"><i class="las la-check-circle text-2xl text-[#0e9f6e]"></i> Réinitialisation terminée</h2>
            <p class="mt-3 text-[14px]">Effacé : <strong>{{ done.groups.map( key => labelOf( key ) ).join( ', ' ) }}</strong>{{ done.numbering_reset ? ' — la numérotation des documents repart à 1.' : '.' }}</p>
            <p class="mt-2 text-[13px] hd-muted">Une copie des données effacées a été gardée sur le PC du POS : <code class="text-[12px]">{{ done.backup }}</code></p>
            <a :href="url( '/dashboard' )" class="hd-btn primary mt-5"><i class="las la-home"></i> Retour au tableau de bord</a>
        </div>

        <div v-else class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <div class="xl:col-span-8 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-1">Que voulez-vous effacer ?</h2>
                    <p class="hd-card-subtitle mb-4">Ce qui dépend d'un élément coché est coché aussi (par exemple : effacer les clients efface leurs ventes).</p>
                    <div class="flex flex-col gap-2">
                        <label v-for="group of info.groups" :key="group.key" class="flex items-start gap-3 rounded-xl border px-4 py-3 cursor-pointer transition" :class="isChecked( group.key ) ? 'border-[#f5b4b4] bg-[#fff6f6]' : 'border-[#e3ebff] hover:bg-[#f7f9ff]'">
                            <input type="checkbox" class="hd-check mt-1" :checked="isChecked( group.key )" :disabled="isForced( group.key )" @change="toggle( group.key )" />
                            <span class="min-w-0 flex-auto">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold hd-navy text-[14px]">{{ group.label }}</span>
                                    <span class="hd-badge gray sm">{{ group.count }}</span>
                                    <span v-if="isForced( group.key )" class="hd-badge orange sm">effacé avec {{ forcedBy( group.key ) }}</span>
                                </span>
                                <span class="block text-[12.5px] hd-muted mt-0.5">{{ group.description }}</span>
                            </span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="xl:col-span-4 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-3"><i class="las la-shield-alt text-[#0e9f6e]"></i> Toujours gardé</h2>
                    <ul class="flex flex-col gap-2 text-[13px]">
                        <li v-for="item of info.kept" :key="item" class="flex gap-2"><i class="las la-check text-[#0e9f6e] mt-0.5"></i><span>{{ item }}</span></li>
                    </ul>
                </div>

                <div class="hd-card p-6">
                    <h2 class="hd-card-title mb-3"><i class="las la-exclamation-triangle text-[#dc2626]"></i> Confirmer</h2>
                    <label class="hd-check-row text-[13.5px] mb-3" :class="{ 'opacity-50': ! checked.includes( 'sales' ) }">
                        <input type="checkbox" class="hd-check" v-model="resetNumbering" :disabled="! checked.includes( 'sales' )" />
                        Faire repartir la numérotation à 1 (FAC-…-0001, DEV-…-0001…)
                    </label>
                    <p v-if="checked.includes( 'products' )" class="text-[12.5px] text-[#b45309] mb-3"><i class="las la-info-circle"></i> Les produits déjà publiés sur la boutique en ligne y restent : retirez-les depuis la boutique si besoin.</p>
                    <div class="mb-3">
                        <label class="hd-label" for="reset-password">Votre mot de passe</label>
                        <input id="reset-password" type="password" class="hd-input" v-model="password" autocomplete="current-password" />
                    </div>
                    <div class="mb-4">
                        <label class="hd-label" for="reset-confirm">Tapez <strong>EFFACER</strong></label>
                        <input id="reset-confirm" class="hd-input uppercase" v-model="confirmation" placeholder="EFFACER" />
                    </div>
                    <button type="button" class="hd-btn danger w-full justify-center" :disabled="! canRun || running" @click="run">
                        <i class="las" :class="running ? 'la-spinner animate-spin' : 'la-eraser'"></i> Effacer définitivement
                    </button>
                    <p class="hd-help mt-3">Une copie des données effacées est gardée automatiquement. Pensez aussi à « Sauvegarder la base de données » depuis l'icône H près de l'horloge.</p>
                </div>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import { api, url, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-factory-reset',
    components: { HdPageHeader, HdSpinner },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            info: null as any,
            chosen: [] as string[],
            resetNumbering: false,
            password: '',
            confirmation: '',
            running: false,
            done: null as any,
        };
    },
    computed: {
        /**
         * Chosen groups plus the ones they pull in.
         */
        checked(): string[] {
            const groups = this.info?.groups || [];
            const selected = [ ...this.chosen ];
            let changed = true;
            while ( changed ) {
                changed = false;
                for ( const key of [ ...selected ] ) {
                    for ( const required of groups.find( group => group.key === key )?.requires || [] ) {
                        if ( ! selected.includes( required ) ) {
                            selected.push( required );
                            changed = true;
                        }
                    }
                }
            }
            return selected;
        },
        canRun(): boolean {
            return this.checked.length > 0 && this.password.length > 0 && this.confirmation.trim().toUpperCase() === 'EFFACER';
        },
    },
    watch: {
        checked( value: string[] ) {
            if ( ! value.includes( 'sales' ) ) {
                this.resetNumbering = false;
            }
        },
    },
    async mounted() {
        try {
            this.info = await api( 'get', url( '/api/hdental/settings/reset' ) );
        } catch ( error ) {
            notifyError( error );
        }
    },
    methods: {
        url,
        labelOf( key: string ): string {
            return this.info?.groups.find( group => group.key === key )?.label || key;
        },
        isChecked( key: string ): boolean {
            return this.checked.includes( key );
        },
        isForced( key: string ): boolean {
            return this.checked.includes( key ) && ! this.chosen.includes( key );
        },
        forcedBy( key: string ): string {
            const by = this.info.groups.filter( group => this.checked.includes( group.key ) && group.requires.includes( key ) ).map( group => group.label.toLowerCase() );
            return by.join( ', ' ) || '…';
        },
        toggle( key: string ) {
            this.chosen = this.chosen.includes( key ) ? this.chosen.filter( item => item !== key ) : [ ...this.chosen, key ];
        },
        async run() {
            const labels = this.checked.map( key => this.labelOf( key ) ).join( ', ' );
            if ( ! await confirmAction( 'Effacer définitivement', `Effacer : ${labels} ? Cette action ne peut pas être annulée depuis le POS.`, { confirmLabel: 'Effacer', tone: 'danger' } ) ) {
                return;
            }
            this.running = true;
            try {
                const result = await api( 'post', url( '/api/hdental/settings/reset' ), {
                    groups: this.checked,
                    reset_numbering: this.resetNumbering,
                    password: this.password,
                    confirmation: this.confirmation,
                } );
                notifySuccess( result.message );
                this.done = result.data;
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.running = false;
                this.password = '';
            }
        },
    },
};
</script>
