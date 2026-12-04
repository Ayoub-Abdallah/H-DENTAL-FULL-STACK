<template>
    <div>
        <hd-page-header title="Marques" subtitle="Fabricants des produits dentaires distribués." :breadcrumb="[ { label: 'Produits', url: url( '/dashboard/produits' ) }, { label: 'Marques' } ]">
            <template #actions><button type="button" class="hd-btn primary" @click="edit( null )"><i class="las la-plus"></i> Nouvelle marque</button></template>
        </hd-page-header>
        <div class="hd-card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <span class="text-[13px] hd-muted">{{ brands.length }} marque{{ brands.length > 1 ? 's' : '' }}</span>
                <div class="hd-input-group w-full sm:w-64"><i class="las la-search"></i><input v-model="search" class="hd-input sm" placeholder="Rechercher une marque…" aria-label="Rechercher une marque" type="search" /></div>
            </div>
            <div class="hd-table-wrap">
                <table class="hd-table">
                    <thead><tr><th>Marque</th><th>Pays</th><th class="num">Produits</th><th>Description</th><th class="shrink"></th></tr></thead>
                    <tbody v-if="loading"><tr v-for="n in 5" :key="n"><td v-for="c in 5" :key="c"><div class="hd-skeleton h-4 w-2/3"></div></td></tr></tbody>
                    <tbody v-else>
                        <tr v-for="brand of filtered" :key="brand.id" class="clickable" @click="edit( brand )">
                            <td>
                                <div class="flex items-center gap-3">
                                    <span class="hd-stat-icon hd-tone-indigo !w-9 !h-9 !text-[13px] font-bold">{{ brand.name.slice( 0, 2 ).toUpperCase() }}</span>
                                    <span class="hd-cell-main">{{ brand.name }}</span>
                                </div>
                            </td>
                            <td>{{ brand.country || '—' }}</td>
                            <td class="num"><span class="hd-badge gray">{{ brand.products_count }}</span></td>
                            <td class="hd-muted text-[13px] max-w-[360px] truncate">{{ brand.description || '—' }}</td>
                            <td class="shrink">
                                <div class="flex justify-end gap-1">
                                    <button type="button" class="hd-btn icon sm ghost" @click.stop="edit( brand )" aria-label="Modifier"><i class="las la-pen"></i></button>
                                    <button type="button" class="hd-btn icon sm ghost danger" @click.stop="remove( brand )" aria-label="Supprimer"><i class="las la-trash-alt"></i></button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="! loading && filtered.length === 0" class="hd-empty"><i class="las la-tags"></i><span class="hd-empty-title">Aucune marque</span></div>
        </div>
        <hd-modal v-model="open" :title="form.id ? 'Modifier la marque' : 'Nouvelle marque'" size="sm" icon="la-tag">
            <div class="flex flex-col gap-4">
                <div><label class="hd-label" for="b_name">Nom <span class="hd-required">*</span></label><input id="b_name" class="hd-input" v-model="form.name" placeholder="Ex. 3M ESPE" @keydown.enter.prevent="save" /></div>
                <div><label class="hd-label" for="b_country">Pays d'origine</label><input id="b_country" class="hd-input" v-model="form.country" placeholder="Ex. Allemagne" /></div>
                <div><label class="hd-label" for="b_desc">Description</label><textarea id="b_desc" rows="2" class="hd-textarea" v-model="form.description"></textarea></div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="open = false">Annuler</button>
                <button type="button" class="hd-btn primary" @click="save"><i class="las la-check"></i> Enregistrer</button>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdModal from './components/HdModal.vue';
import { api, url, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-brands',
    components: { HdPageHeader, HdSpinner, HdModal },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return { brands: [] as any[], loading: true, search: '', open: false, form: { id: null, name: '', country: '', description: '' } as any };
    },
    computed: {
        filtered() {
            const term = this.search.toLowerCase();
            return this.brands.filter( brand => ! term || brand.name.toLowerCase().includes( term ) );
        },
    },
    mounted() {
        this.load();
    },
    methods: {
        url,
        async load() {
            this.loading = true;
            try {
                this.brands = await api( 'get', url( '/api/hdental/brands' ) );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        edit( brand ) {
            this.form = brand ? { ...brand } : { id: null, name: '', country: '', description: '' };
            this.open = true;
        },
        async save() {
            try {
                const result = this.form.id
                    ? await api( 'put', url( `/api/hdental/brands/${this.form.id}` ), this.form )
                    : await api( 'post', url( '/api/hdental/brands' ), this.form );
                notifySuccess( result.message );
                this.open = false;
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
        async remove( brand ) {
            if ( ! await confirmAction( 'Supprimer la marque', `Supprimer « ${brand.name} » ?`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                await api( 'delete', url( `/api/hdental/brands/${brand.id}` ) );
                notifySuccess( 'Marque supprimée.' );
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
