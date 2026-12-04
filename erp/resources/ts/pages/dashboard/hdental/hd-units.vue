<template>
    <div>
        <hd-page-header title="Unités de vente" subtitle="Conditionnements utilisés pour vendre et acheter (boîte, flacon, seringue…)." :breadcrumb="[ { label: 'Produits', url: url( '/dashboard/produits' ) }, { label: 'Unités' } ]">
            <template #actions>
                <button type="button" class="hd-btn" @click="editGroup( null )"><i class="las la-layer-group"></i> Nouveau groupe</button>
                <button type="button" class="hd-btn primary" :disabled="groups.length === 0" @click="editUnit( null, groups[ 0 ] )"><i class="las la-plus"></i> Nouvelle unité</button>
            </template>
        </hd-page-header>

        <div v-if="loading" class="grid grid-cols-1 xl:grid-cols-2 gap-5"><div v-for="n in 2" :key="n" class="hd-card p-6"><div class="hd-skeleton h-6 w-1/3"></div><div class="hd-skeleton h-28 mt-4"></div></div></div>
        <div v-else class="grid grid-cols-1 xl:grid-cols-2 gap-5 items-start">
            <section v-for="group of groups" :key="group.id" class="hd-card overflow-hidden">
                <div class="hd-card-head">
                    <div class="min-w-0">
                        <h2 class="hd-card-title"><i class="las la-layer-group"></i> {{ group.name }}</h2>
                        <p class="hd-card-subtitle">{{ group.units.length }} unité{{ group.units.length > 1 ? 's' : '' }} · utilisé par {{ group.products_count }} produit{{ group.products_count > 1 ? 's' : '' }}</p>
                    </div>
                    <div class="flex gap-1">
                        <button type="button" class="hd-btn sm soft" @click="editUnit( null, group )"><i class="las la-plus"></i> Unité</button>
                        <hd-action-menu :items="[ { label: 'Renommer le groupe', icon: 'la-pen', action: () => editGroup( group ) }, { label: 'Supprimer le groupe', icon: 'la-trash-alt', tone: 'danger', action: () => removeGroup( group ) } ]"></hd-action-menu>
                    </div>
                </div>
                <div class="hd-table-wrap">
                    <table class="hd-table compact">
                        <thead><tr><th>Unité</th><th class="num">Contient</th><th class="num">Produits</th><th class="shrink"></th></tr></thead>
                        <tbody>
                            <tr v-for="unit of group.units" :key="unit.id" class="clickable" @click="editUnit( unit, group )">
                                <td>
                                    <span class="hd-cell-main">{{ unit.name }}</span>
                                    <span v-if="unit.base_unit" class="hd-badge sm blue ml-2">Unité de base</span>
                                </td>
                                <td class="num hd-num">{{ unit.base_unit ? '1' : '× ' + number( unit.value, 2 ) }}</td>
                                <td class="num"><span class="hd-badge sm gray">{{ unit.products_count }}</span></td>
                                <td class="shrink">
                                    <div class="flex justify-end gap-1">
                                        <button type="button" class="hd-btn icon xs ghost" @click.stop="editUnit( unit, group )" aria-label="Modifier"><i class="las la-pen"></i></button>
                                        <button type="button" class="hd-btn icon xs ghost danger" :disabled="unit.products_count > 0" :title="unit.products_count > 0 ? 'Utilisée par des produits' : 'Supprimer'" @click.stop="removeUnit( unit )" aria-label="Supprimer"><i class="las la-trash-alt"></i></button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="group.units.length === 0" class="hd-empty !py-8"><i class="las la-ruler"></i><span>Aucune unité dans ce groupe.</span></div>
            </section>
        </div>

        <hd-modal v-model="unitOpen" :title="unitForm.id ? 'Modifier l\'unité' : 'Nouvelle unité'" size="sm" icon="la-ruler">
            <div class="flex flex-col gap-4">
                <div><label class="hd-label" for="u_name">Nom <span class="hd-required">*</span></label><input id="u_name" class="hd-input" v-model="unitForm.name" placeholder="Ex. Boîte de 100" /></div>
                <div><label class="hd-label">Groupe</label><hd-select v-model="unitForm.group_id" :options="groups.map( g => ({ value: g.id, label: g.name }) )"></hd-select></div>
                <label class="hd-check-row"><input type="checkbox" class="hd-check" v-model="unitForm.base_unit" /> Unité de base du groupe (la plus petite)</label>
                <div v-if="! unitForm.base_unit">
                    <label class="hd-label" for="u_value">Équivaut à combien d'unités de base ?</label>
                    <input id="u_value" type="number" min="0.0001" step="any" class="hd-input" v-model.number="unitForm.value" />
                    <p class="hd-help">Ex. une boîte de 100 gants = 100.</p>
                </div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="unitOpen = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="saving" @click="saveUnit"><i class="las la-check"></i> Enregistrer</button>
            </template>
        </hd-modal>

        <hd-modal v-model="groupOpen" :title="groupForm.id ? 'Renommer le groupe' : 'Nouveau groupe d\'unités'" size="sm" icon="la-layer-group">
            <div class="flex flex-col gap-4">
                <div><label class="hd-label" for="g_name">Nom <span class="hd-required">*</span></label><input id="g_name" class="hd-input" v-model="groupForm.name" placeholder="Ex. Conditionnements" @keydown.enter.prevent="saveGroup" /></div>
                <div><label class="hd-label" for="g_desc">Description</label><input id="g_desc" class="hd-input" v-model="groupForm.description" /></div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="groupOpen = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="saving" @click="saveGroup"><i class="las la-check"></i> Enregistrer</button>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdModal from './components/HdModal.vue';
import HdSelect from './components/HdSelect.vue';
import HdActionMenu from './components/HdActionMenu.vue';
import { api, url, number, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-units',
    components: { HdPageHeader, HdModal, HdSelect, HdActionMenu },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            groups: [] as any[],
            loading: true,
            saving: false,
            unitOpen: false,
            groupOpen: false,
            unitForm: { id: null, name: '', group_id: null, value: 1, base_unit: false } as any,
            groupForm: { id: null, name: '', description: '' } as any,
        };
    },
    mounted() {
        this.load();
    },
    methods: {
        url, number,
        async load() {
            this.loading = true;
            try {
                this.groups = await api( 'get', url( '/api/hdental/units' ) );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        editUnit( unit, group ) {
            this.unitForm = unit ? { id: unit.id, name: unit.name, group_id: group.id, value: unit.value, base_unit: unit.base_unit } : { id: null, name: '', group_id: group?.id ?? null, value: 1, base_unit: false };
            this.unitOpen = true;
        },
        editGroup( group ) {
            this.groupForm = group ? { id: group.id, name: group.name, description: group.description || '' } : { id: null, name: '', description: '' };
            this.groupOpen = true;
        },
        async saveUnit() {
            this.saving = true;
            try {
                const payload = { ...this.unitForm, value: this.unitForm.base_unit ? 1 : this.unitForm.value };
                const result = this.unitForm.id
                    ? await api( 'put', url( `/api/hdental/units/${this.unitForm.id}` ), payload )
                    : await api( 'post', url( '/api/hdental/units' ), payload );
                notifySuccess( result.message );
                this.unitOpen = false;
                this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async saveGroup() {
            this.saving = true;
            try {
                const result = this.groupForm.id
                    ? await api( 'put', url( `/api/hdental/unit-groups/${this.groupForm.id}` ), this.groupForm )
                    : await api( 'post', url( '/api/hdental/unit-groups' ), this.groupForm );
                notifySuccess( result.message );
                this.groupOpen = false;
                this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async removeUnit( unit ) {
            if ( ! await confirmAction( 'Supprimer l\'unité', `Supprimer « ${unit.name} » ?`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                notifySuccess( ( await api( 'delete', url( `/api/hdental/units/${unit.id}` ) ) ).message );
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
        async removeGroup( group ) {
            if ( ! await confirmAction( 'Supprimer le groupe', `Supprimer le groupe « ${group.name} » ?`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                notifySuccess( ( await api( 'delete', url( `/api/hdental/unit-groups/${group.id}` ) ) ).message );
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
