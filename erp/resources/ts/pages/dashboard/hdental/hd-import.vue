<template>
    <div>
        <hd-page-header title="Import Excel" subtitle="Ajoutez ou mettez à jour des listes entières depuis un fichier Excel. Le fichier est vérifié ligne par ligne avant tout enregistrement." :breadcrumb="[ { label: 'Paramètres', url: url( '/dashboard/parametres' ) }, { label: 'Import Excel' } ]"></hd-page-header>

        <div class="hd-segment mb-5" role="tablist">
            <button v-for="item of types" :key="item.value" type="button" role="tab" :aria-selected="type === item.value" :class="{ active: type === item.value }" @click="setType( item.value )">
                <i class="las" :class="item.icon"></i> {{ item.label }}
            </button>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <div class="xl:col-span-4 flex flex-col gap-5">
                <div class="hd-card p-6">
                    <h2 class="hd-card-title flex items-center gap-2 mb-1"><span class="hd-step">1</span> Télécharger le modèle</h2>
                    <p class="hd-card-subtitle mb-4">Le modèle contient les bonnes colonnes et un onglet « Aide » avec les valeurs acceptées (catégories, unités…).</p>
                    <a :href="url( `/api/hdental/import/${type}/template` )" class="hd-btn w-full justify-center"><i class="las la-file-download"></i> Modèle {{ current.label.toLowerCase() }} (.xlsx)</a>
                    <ul class="mt-4 flex flex-col gap-1.5 text-[13px] hd-muted">
                        <li v-for="tip of current.tips" :key="tip" class="flex gap-2"><i class="las la-check text-[#0e9f6e] mt-0.5"></i><span>{{ tip }}</span></li>
                    </ul>
                </div>

                <div class="hd-card p-6">
                    <h2 class="hd-card-title flex items-center gap-2 mb-1"><span class="hd-step">2</span> Choisir le fichier rempli</h2>
                    <p class="hd-card-subtitle mb-4">Excel (.xlsx, .xls), LibreOffice (.ods) ou .csv.</p>
                    <label class="hd-dropzone" :class="{ filled: file }">
                        <input type="file" accept=".xlsx,.xls,.ods,.csv" class="sr-only" @change="pick( $event, 'file' )" />
                        <i class="las la-file-excel text-3xl text-[#0e9f6e]"></i>
                        <span class="font-semibold hd-navy">{{ file ? file.name : 'Cliquez pour choisir le fichier Excel' }}</span>
                        <span v-if="file" class="text-[12px] hd-muted">{{ size( file.size ) }}</span>
                    </label>
                    <template v-if="type === 'products'">
                        <label class="hd-dropzone mt-3" :class="{ filled: images }">
                            <input type="file" accept=".zip" class="sr-only" @change="pick( $event, 'images' )" />
                            <i class="las la-images text-3xl text-[#0b6bff]"></i>
                            <span class="font-semibold hd-navy">{{ images ? images.name : 'Photos en .zip (facultatif)' }}</span>
                            <span class="text-[12px] hd-muted">{{ images ? size( images.size ) : 'Le nom de chaque photo est écrit dans la colonne Photo.' }}</span>
                        </label>
                    </template>
                    <button type="button" class="hd-btn primary w-full justify-center mt-4" :disabled="! file || analyzing" @click="analyze">
                        <i class="las" :class="analyzing ? 'la-spinner animate-spin' : 'la-search'"></i> Vérifier le fichier
                    </button>
                </div>
            </div>

            <div class="xl:col-span-8 flex flex-col gap-5">
                <div v-if="! analysis && ! result" class="hd-card p-10 hd-empty">
                    <i class="las la-clipboard-check"></i>
                    <span class="hd-empty-title">Rien n'est enregistré avant votre accord</span>
                    <span>Après la vérification, vous voyez chaque ligne (nouvelle, mise à jour ou erreur). L'import n'est possible que si le fichier n'a aucune erreur, et il se fait en une seule fois.</span>
                </div>

                <div v-if="result" class="hd-card p-6 hd-tone-green">
                    <h2 class="hd-card-title flex items-center gap-2"><i class="las la-check-circle text-2xl text-[#0e9f6e]"></i> Import terminé</h2>
                    <p class="mt-2 text-[14px]">{{ result.created }} créé(s) · {{ result.updated }} mis à jour.</p>
                    <div class="flex flex-wrap gap-2 mt-4">
                        <a :href="current.list" class="hd-btn primary"><i class="las la-list"></i> Voir {{ current.label.toLowerCase() }}</a>
                        <button type="button" class="hd-btn" @click="restart">Importer un autre fichier</button>
                    </div>
                </div>

                <div v-if="analysis && ! result" class="hd-card overflow-hidden">
                    <div class="px-6 py-5 flex flex-wrap items-center gap-3">
                        <h2 class="hd-card-title"><span class="hd-step">3</span> Vérification de « {{ analysis.file }} »</h2>
                        <div class="flex flex-wrap gap-2 ml-auto text-[13px]">
                            <span class="hd-badge blue">{{ analysis.counts.total }} ligne(s)</span>
                            <span class="hd-badge green">{{ analysis.counts.create }} nouvelle(s)</span>
                            <span class="hd-badge sky">{{ analysis.counts.update }} mise(s) à jour</span>
                            <span v-if="analysis.counts.warnings" class="hd-badge orange">{{ analysis.counts.warnings }} avec remarque</span>
                            <span class="hd-badge" :class="analysis.counts.errors ? 'red' : 'green'">{{ analysis.counts.errors }} erreur(s)</span>
                        </div>
                    </div>
                    <div v-if="analysis.counts.errors" class="mx-6 mb-4 rounded-xl bg-[#feecec] border border-[#fbd0d0] px-4 py-3 text-[13.5px] text-[#991b1b]">
                        <i class="las la-exclamation-circle"></i> Corrigez les lignes en rouge dans votre fichier Excel, enregistrez-le, puis cliquez à nouveau sur « Vérifier le fichier ». Rien n'a été enregistré.
                    </div>
                    <div class="hd-table-wrap max-h-[60vh] overflow-auto">
                        <table class="hd-table">
                            <thead><tr><th style="width: 70px;">Ligne</th><th>Élément</th><th style="width: 130px;">Action</th><th>Remarques</th></tr></thead>
                            <tbody>
                                <tr v-for="row of visibleRows" :key="row.line" :class="{ 'bg-[#fff5f5]': row.errors.length }">
                                    <td class="hd-num">{{ row.line }}</td>
                                    <td>
                                        <div class="hd-cell-main flex items-center gap-2">{{ row.label || '—' }} <i v-if="row.has_image" class="las la-image text-[#0b6bff]" title="Photo trouvée"></i></div>
                                        <div v-if="row.reference" class="hd-cell-sub">{{ row.reference }}</div>
                                    </td>
                                    <td>
                                        <span v-if="row.errors.length" class="hd-badge red">Erreur</span>
                                        <span v-else-if="row.action === 'update'" class="hd-badge sky">Mise à jour</span>
                                        <span v-else class="hd-badge green">Nouveau</span>
                                    </td>
                                    <td class="text-[13px]">
                                        <div v-for="message of row.errors" :key="message" class="text-[#b91c1c]"><i class="las la-times-circle"></i> {{ message }}</div>
                                        <div v-for="message of row.warnings" :key="message" class="text-[#b45309]"><i class="las la-info-circle"></i> {{ message }}</div>
                                        <span v-if="! row.errors.length && ! row.warnings.length" class="hd-muted">OK</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-6 py-4 flex flex-wrap items-center gap-3 hd-divider">
                        <label v-if="analysis.counts.errors" class="hd-check-row text-[13px]"><input type="checkbox" class="hd-check" v-model="onlyErrors" /> Afficher seulement les erreurs</label>
                        <button type="button" class="hd-btn primary ml-auto" :disabled="! analysis.can_import || importing" @click="run">
                            <i class="las" :class="importing ? 'la-spinner animate-spin' : 'la-file-import'"></i>
                            {{ analysis.can_import ? `Importer ${analysis.counts.total} ligne(s)` : 'Import impossible : corrigez les erreurs' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import { api, url, notifyError, notifySuccess, errorMessage, confirmAction } from './shared';

export default {
    name: 'hd-import',
    components: { HdPageHeader },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const initial = [ 'products', 'categories', 'customers', 'providers' ].includes( this.props.type ) ? this.props.type : 'products';
        return {
            type: initial,
            file: null as File | null,
            images: null as File | null,
            analyzing: false,
            importing: false,
            analysis: null as any,
            result: null as any,
            onlyErrors: false,
            types: [
                {
                    value: 'products', label: 'Produits', icon: 'la-cube', list: url( '/dashboard/produits' ),
                    tips: [
                        'Une référence déjà connue met le produit à jour ; sans référence, une référence HD-xxxx est créée.',
                        'Les catégories et marques inconnues sont créées.',
                        'Photos : collez-les sur la ligne dans Excel, ou mettez-les dans un .zip et écrivez le nom du fichier dans la colonne Photo.',
                        'Prix HT (la TVA s\'ajoute sur les factures et devis).',
                    ],
                },
                {
                    value: 'categories', label: 'Catégories', icon: 'la-sitemap', list: url( '/dashboard/produits/categories' ),
                    tips: [ 'Une catégorie qui existe déjà (même nom) est mise à jour.', 'La catégorie parente peut être dans le fichier ou déjà dans le POS.' ],
                },
                {
                    value: 'customers', label: 'Clients', icon: 'la-user-friends', list: url( '/dashboard/clients' ),
                    tips: [ 'Un client avec le même e-mail ou téléphone est mis à jour.', 'RC, NIF, NIS et AI sont imprimés sur ses factures et BL.' ],
                },
                {
                    value: 'providers', label: 'Fournisseurs', icon: 'la-truck-loading', list: url( '/dashboard/fournisseurs' ),
                    tips: [ 'Un fournisseur avec le même nom est mis à jour.' ],
                },
            ],
        };
    },
    computed: {
        current(): any {
            return this.types.find( item => item.value === this.type );
        },
        visibleRows(): any[] {
            const rows = this.analysis?.rows || [];
            return this.onlyErrors ? rows.filter( row => row.errors.length ) : rows;
        },
    },
    methods: {
        url,
        setType( value: string ) {
            this.type = value;
            this.restart();
            history.replaceState( null, '', `?type=${value}` );
        },
        restart() {
            this.file = null;
            this.images = null;
            this.analysis = null;
            this.result = null;
            this.onlyErrors = false;
        },
        pick( event: Event, key: 'file' | 'images' ) {
            const input = event.target as HTMLInputElement;
            this[ key ] = input.files?.[ 0 ] || null;
            this.analysis = null;
            this.result = null;
            input.value = '';
        },
        size( bytes: number ): string {
            return bytes > 1024 * 1024 ? `${( bytes / 1024 / 1024 ).toFixed( 1 ).replace( '.', ',' )} Mo` : `${Math.max( 1, Math.round( bytes / 1024 ) )} Ko`;
        },
        async analyze() {
            if ( ! this.file ) {
                return;
            }
            this.analyzing = true;
            this.analysis = null;
            try {
                const body = new FormData();
                body.append( 'file', this.file );
                if ( this.images && this.type === 'products' ) {
                    body.append( 'images', this.images );
                }
                this.analysis = await api( 'post', url( `/api/hdental/import/${this.type}/analyze` ), body );
                this.onlyErrors = this.analysis.counts.errors > 0 && this.analysis.counts.errors < this.analysis.counts.total;
            } catch ( error ) {
                notifyError( { message: errorMessage( error ) } );
            } finally {
                this.analyzing = false;
            }
        },
        async run() {
            if ( ! this.analysis?.can_import ) {
                return;
            }
            const counts = this.analysis.counts;
            if ( ! await confirmAction( 'Importer', `${counts.create} élément(s) seront créés et ${counts.update} mis à jour. Continuer ?`, { confirmLabel: 'Importer' } ) ) {
                return;
            }
            this.importing = true;
            try {
                const response = await api( 'post', url( `/api/hdental/import/${this.type}/run` ), { token: this.analysis.token } );
                this.result = response.data;
                notifySuccess( response.message );
            } catch ( error ) {
                notifyError( { message: errorMessage( error ) } );
            } finally {
                this.importing = false;
            }
        },
    },
};
</script>
<style scoped>
.hd-step { display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 999px; background: #eaf2ff; color: #0b6bff; font-size: 12px; font-weight: 700; }
.hd-dropzone { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px; padding: 22px 14px; border: 2px dashed #c9d8fb; border-radius: 14px; background: #f7f9ff; cursor: pointer; text-align: center; transition: border-color .15s, background .15s; }
.hd-dropzone:hover { border-color: #0b6bff; background: #f0f5ff; }
.hd-dropzone.filled { border-style: solid; border-color: #9fd8bf; background: #f2fbf6; }
</style>
