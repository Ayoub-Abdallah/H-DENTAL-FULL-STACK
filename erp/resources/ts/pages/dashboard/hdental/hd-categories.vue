<template>
    <div>
        <hd-page-header title="Catégories" subtitle="Familles de produits utilisées dans le catalogue, le POS et les rapports." :breadcrumb="[ { label: 'Produits', url: url( '/dashboard/produits' ) }, { label: 'Catégories' } ]">
            <template #actions>
                <a :href="importUrl" class="hd-btn"><i class="las la-file-excel"></i> Importer (Excel)</a>
                <button type="button" class="hd-btn primary" @click="edit( null )"><i class="las la-plus"></i> Nouvelle catégorie</button>
            </template>
        </hd-page-header>

        <div v-if="loading" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4">
            <div v-for="n in 8" :key="n" class="hd-card p-5"><div class="hd-skeleton h-5 w-2/3"></div><div class="hd-skeleton h-4 w-1/3 mt-3"></div></div>
        </div>
        <template v-else>
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <span class="text-[13px] hd-muted">{{ categories.length }} catégorie{{ categories.length > 1 ? 's' : '' }} · {{ totalProducts }} produits</span>
                <div class="hd-input-group w-full sm:w-64"><i class="las la-search"></i><input v-model="search" class="hd-input sm" placeholder="Rechercher…" aria-label="Rechercher une catégorie" type="search" /></div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4">
                <div v-for="category of filtered" :key="category.id" class="hd-card p-5 flex flex-col gap-3 group">
                    <div class="flex items-start gap-3">
                        <span class="hd-stat-icon hd-tone-blue shrink-0"><i class="las" :class="icon( category.name )"></i></span>
                        <div class="min-w-0 flex-auto">
                            <div class="font-semibold hd-navy leading-snug">{{ category.name }}</div>
                            <div class="text-[12px] hd-muted mt-0.5">{{ category.parent ? 'Sous-catégorie de ' + category.parent : 'Catégorie principale' }}</div>
                        </div>
                        <div class="flex gap-0.5 shrink-0">
                            <button type="button" class="hd-btn icon xs ghost" @click="edit( category )" aria-label="Modifier"><i class="las la-pen"></i></button>
                            <button type="button" class="hd-btn icon xs ghost danger" @click="remove( category )" aria-label="Supprimer"><i class="las la-trash-alt"></i></button>
                        </div>
                    </div>
                    <p v-if="category.description" class="text-[12.5px] hd-soft line-clamp-2">{{ category.description }}</p>
                    <div class="flex items-center justify-between mt-auto pt-2 border-t border-[#eef2fb]">
                        <a :href="url( '/dashboard/produits' )" class="text-[13px] font-semibold hd-navy">{{ category.products_count }} produit{{ category.products_count > 1 ? 's' : '' }}</a>
                        <span class="hd-badge sm" :class="category.displays_on_pos ? 'green' : 'gray'">{{ category.displays_on_pos ? 'Visible au POS' : 'Masquée au POS' }}</span>
                    </div>
                </div>
            </div>
            <div v-if="filtered.length === 0" class="hd-card hd-empty"><i class="las la-sitemap"></i><span class="hd-empty-title">Aucune catégorie</span></div>
        </template>

        <hd-modal v-model="open" :title="form.id ? 'Modifier la catégorie' : 'Nouvelle catégorie'" size="sm" icon="la-sitemap">
            <div class="flex flex-col gap-4">
                <div><label class="hd-label" for="c_name">Nom <span class="hd-required">*</span></label><input id="c_name" class="hd-input" v-model="form.name" placeholder="Ex. Endodontie" @keydown.enter.prevent="save" /></div>
                <div>
                    <label class="hd-label">Catégorie parente</label>
                    <hd-select v-model="form.parent_id" :options="parentOptions" placeholder="Aucune (catégorie principale)" clearable clear-label="Aucune"></hd-select>
                </div>
                <div><label class="hd-label" for="c_desc">Description</label><textarea id="c_desc" rows="2" class="hd-textarea" v-model="form.description"></textarea></div>
                <label class="flex items-center justify-between gap-4 cursor-pointer select-none">
                    <span><span class="block text-[13.5px] font-semibold hd-navy">Afficher au point de vente</span><span class="block text-[12px] hd-muted">Apparaît dans les filtres de la caisse.</span></span>
                    <span class="hd-switch" :class="{ on: form.displays_on_pos }" role="switch" :aria-checked="form.displays_on_pos" tabindex="0" @click.prevent="form.displays_on_pos = ! form.displays_on_pos"></span>
                </label>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="open = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="saving" @click="save"><i class="las la-check"></i> Enregistrer</button>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdModal from './components/HdModal.vue';
import HdSelect from './components/HdSelect.vue';
import { api, url, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-categories',
    components: { HdPageHeader, HdModal, HdSelect },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return { categories: [] as any[], loading: true, saving: false, search: '', open: false, form: { id: null, name: '', description: '', parent_id: null, displays_on_pos: true } as any };
    },
    computed: {
        importUrl(): string {
            return url( '/dashboard/parametres/import?type=categories' );
        },
        filtered() {
            const term = this.search.toLowerCase().trim();
            return this.categories.filter( category => ! term || category.name.toLowerCase().includes( term ) );
        },
        totalProducts() {
            return this.categories.reduce( ( sum, category ) => sum + category.products_count, 0 );
        },
        parentOptions() {
            return this.categories.filter( category => category.id !== this.form.id ).map( category => ({ value: category.id, label: category.name }) );
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        url,
        icon( name: string ) {
            const key = ( name || '' ).toLowerCase();
            if ( key.includes( 'instrument' ) ) return 'la-tools';
            if ( key.includes( 'hygi' ) ) return 'la-prescription-bottle';
            if ( key.includes( 'endo' ) ) return 'la-vial';
            if ( key.includes( 'empreinte' ) || key.includes( 'prothèse' ) ) return 'la-teeth';
            if ( key.includes( 'ortho' ) ) return 'la-teeth-open';
            if ( key.includes( 'prophy' ) ) return 'la-first-aid';
            if ( key.includes( 'anesth' ) ) return 'la-syringe';
            if ( key.includes( 'équipement' ) || key.includes( 'equipement' ) ) return 'la-lightbulb';
            if ( key.includes( 'consommable' ) ) return 'la-box-open';
            return 'la-tooth';
        },
        async load() {
            this.loading = true;
            try {
                this.categories = await api( 'get', url( '/api/hdental/categories' ) );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        edit( category ) {
            this.form = category ? { ...category } : { id: null, name: '', description: '', parent_id: null, displays_on_pos: true };
            this.open = true;
        },
        async save() {
            if ( ! this.form.name.trim() ) {
                notifyError( { message: 'Le nom de la catégorie est obligatoire.' } );
                return;
            }
            this.saving = true;
            try {
                const payload = { name: this.form.name, description: this.form.description, parent_id: this.form.parent_id, displays_on_pos: this.form.displays_on_pos };
                const result = this.form.id
                    ? await api( 'put', url( `/api/hdental/categories/${this.form.id}` ), payload )
                    : await api( 'post', url( '/api/hdental/categories' ), payload );
                notifySuccess( result.message );
                this.open = false;
                this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async remove( category ) {
            if ( ! await confirmAction( 'Supprimer la catégorie', `Supprimer « ${category.name} » ?`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'delete', url( `/api/hdental/categories/${category.id}` ) );
                notifySuccess( result.message );
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
