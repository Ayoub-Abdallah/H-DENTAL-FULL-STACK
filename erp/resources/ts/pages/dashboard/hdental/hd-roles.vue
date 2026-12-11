<template>
    <div>
        <hd-page-header title="Rôles & permissions" subtitle="Pour chaque rôle, cochez ce qu'il peut voir, créer, modifier ou supprimer. Les utilisateurs du rôle ont les nouveaux droits immédiatement." :breadcrumb="[ { label: 'Paramètres', url: url( '/dashboard/parametres' ) }, { label: 'Rôles & permissions' } ]">
            <template #actions>
                <a :href="url( '/dashboard/parametres/utilisateurs' )" class="hd-btn"><i class="las la-users"></i> Utilisateurs</a>
                <button v-if="can.create" type="button" class="hd-btn primary" @click="openRoleForm( null )"><i class="las la-plus"></i> Nouveau rôle</button>
            </template>
        </hd-page-header>

        <div v-if="loading" class="py-24"><hd-spinner :size="34" label="Chargement des rôles…"></hd-spinner></div>

        <div v-else class="grid grid-cols-1 2xl:grid-cols-12 gap-5">
            <aside class="2xl:col-span-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-1 gap-2 content-start">
                <button v-for="role of roles" :key="role.id" type="button" @click="select( role )"
                    class="hd-card !p-4 text-left transition flex items-start gap-3"
                    :class="selected && selected.id === role.id ? 'ring-2 ring-[#0f5ffd]/40 border-[#0f5ffd]' : 'hover:bg-[#f7f9ff]'">
                    <span class="hd-stat-icon shrink-0" :class="role.full_access ? 'hd-tone-indigo' : 'hd-tone-blue'"><i class="las" :class="role.full_access ? 'la-user-shield' : 'la-user-cog'"></i></span>
                    <span class="min-w-0 flex-auto">
                        <span class="block font-semibold hd-navy truncate">{{ role.name }}</span>
                        <span class="block text-[12.5px] hd-muted">{{ role.full_access ? 'Accès complet' : role.permissions.length + ' droit(s)' }} · {{ role.users }} utilisateur(s)</span>
                    </span>
                    <span v-if="dirty && selected && selected.id === role.id" class="hd-badge sm orange shrink-0">Modifié</span>
                </button>
            </aside>

            <section v-if="selected" class="2xl:col-span-9 flex flex-col gap-5 min-w-0">
                <div class="hd-card p-5 flex flex-wrap items-center gap-3">
                    <div class="min-w-0 flex-auto">
                        <h2 class="text-[18px] font-bold hd-navy">{{ selected.name }}</h2>
                        <p class="text-[13px] hd-muted">{{ selected.description || ( selected.full_access ? 'Accès complet à la plateforme.' : 'Aucune description.' ) }}</p>
                    </div>
                    <template v-if="! selected.full_access && can.update">
                        <input v-model="filter" class="hd-input sm w-56" placeholder="Filtrer (ex. facture, stock…)" aria-label="Filtrer les droits" />
                        <button type="button" class="hd-btn sm" @click="setAll( true )"><i class="las la-check-double"></i> Tout cocher</button>
                        <button type="button" class="hd-btn sm" @click="setAll( false )"><i class="las la-times"></i> Tout décocher</button>
                    </template>
                    <hd-action-menu :items="[
                        { label: 'Renommer', icon: 'la-pen', hidden: ! can.update, action: () => openRoleForm( selected ) },
                        { label: 'Dupliquer ce rôle', icon: 'la-copy', hidden: ! can.create, action: () => openRoleForm( null, selected ) },
                        { label: 'Supprimer le rôle', icon: 'la-trash', tone: 'danger', hidden: ! can.delete || selected.locked, action: () => removeRole( selected ) },
                    ]"></hd-action-menu>
                </div>

                <div v-if="selected.full_access" class="hd-card p-6 text-[14px] text-[#36406e]">
                    <i class="las la-user-shield text-[#0b6bff] text-xl"></i> Le rôle <strong>{{ selected.name }}</strong> a tous les droits et ne peut pas être limité, pour que la plateforme garde toujours un compte capable de tout gérer. Pour donner des accès limités, créez un autre rôle (ou dupliquez celui-ci) puis décochez ce qui ne doit pas être autorisé.
                </div>

                <template v-else>
                    <div v-for="group of visibleGroups" :key="group.label" class="hd-card overflow-hidden">
                        <div class="px-5 py-3 flex items-center justify-between gap-3 bg-[#f7f9ff] border-b border-[#eef2fb]">
                            <h3 class="font-bold hd-navy text-[14.5px]">{{ group.label }}</h3>
                            <label v-if="can.update" class="flex items-center gap-2 text-[13px] cursor-pointer">
                                <input type="checkbox" :checked="groupState( group ) === 'all'" :indeterminate.prop="groupState( group ) === 'some'" @change="setGroup( group, $event.target.checked )" />
                                Tout le groupe
                            </label>
                        </div>
                        <div class="hd-table-wrap">
                            <table class="hd-table hd-perm-table">
                                <thead>
                                    <tr>
                                        <th class="min-w-[220px]">Zone</th>
                                        <th v-for="( label, action ) of standard" :key="action" class="text-center w-[92px]">{{ label }}</th>
                                        <th class="min-w-[340px]">Autres actions</th>
                                        <th class="text-center w-[70px]">Tout</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row of group.rows" :key="row.resource">
                                        <td class="font-semibold text-[13.5px]">{{ row.label }}</td>
                                        <td v-for="( label, action ) of standard" :key="action" class="text-center">
                                            <input v-if="row.standard[ action ]" type="checkbox" class="hd-perm-check" :disabled="! can.update" :checked="has( row.standard[ action ] )" @change="toggle( row.standard[ action ], $event.target.checked )" :aria-label="label + ' — ' + row.label" :title="label + ' — ' + row.label" />
                                            <span v-else class="hd-muted">—</span>
                                        </td>
                                        <td>
                                            <div class="flex flex-wrap gap-1.5">
                                                <label v-for="other of row.others" :key="other.namespace" class="hd-perm-chip" :class="{ on: has( other.namespace ) }" :title="other.description || other.label">
                                                    <input type="checkbox" class="sr-only" :disabled="! can.update" :checked="has( other.namespace )" @change="toggle( other.namespace, $event.target.checked )" />
                                                    <i class="las" :class="has( other.namespace ) ? 'la-check' : 'la-plus'"></i>{{ other.label }}
                                                </label>
                                                <span v-if="! row.others.length" class="hd-muted">—</span>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <input v-if="can.update" type="checkbox" class="hd-perm-check" :checked="rowState( row ) === 'all'" :indeterminate.prop="rowState( row ) === 'some'" @change="setRow( row, $event.target.checked )" :aria-label="'Tous les droits — ' + row.label" />
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div v-if="can.update" class="hd-card p-4 flex items-center justify-between gap-3 sticky bottom-3 z-10 shadow-lg">
                        <span class="text-[13.5px]" :class="dirty ? 'text-[#e0590a] font-semibold' : 'hd-muted'">{{ dirty ? 'Modifications non enregistrées' : granted.size + ' droit(s) accordé(s)' }}</span>
                        <div class="flex gap-2">
                            <button type="button" class="hd-btn" :disabled="! dirty || saving" @click="reset">Annuler</button>
                            <button type="button" class="hd-btn primary" :disabled="! dirty || saving" @click="save"><i class="las la-save"></i> Enregistrer les droits</button>
                        </div>
                    </div>
                </template>
            </section>
        </div>

        <hd-modal v-model="roleForm.open" :title="roleForm.id ? 'Renommer le rôle' : 'Nouveau rôle'" icon="la-user-cog" size="sm">
            <div class="flex flex-col gap-3">
                <div><label class="hd-label" for="role_name">Nom du rôle <span class="hd-required">*</span></label><input id="role_name" class="hd-input" v-model="roleForm.name" placeholder="Ex. Magasinier, Comptable, Commercial" /></div>
                <div><label class="hd-label" for="role_description">Description</label><input id="role_description" class="hd-input" v-model="roleForm.description" placeholder="À quoi sert ce rôle" /></div>
                <div v-if="! roleForm.id">
                    <label class="hd-label">Partir des droits de</label>
                    <hd-select v-model="roleForm.copy_from" :options="[ { value: null, label: 'Aucun droit (tout décoché)' }, ...roles.map( role => ({ value: role.id, label: role.name }) ) ]"></hd-select>
                </div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="roleForm.open = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="saving || roleForm.name.trim().length < 2" @click="saveRole"><i class="las la-check"></i> Enregistrer</button>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdModal from './components/HdModal.vue';
import HdSelect from './components/HdSelect.vue';
import HdActionMenu from './components/HdActionMenu.vue';
import { api, url, notifyError, notifySuccess, confirmAction } from './shared';

export default {
    name: 'hd-roles',
    components: { HdPageHeader, HdSpinner, HdModal, HdSelect, HdActionMenu },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            loading: true,
            saving: false,
            roles: [] as any[],
            groups: [] as any[],
            can: { create: false, update: false, delete: false },
            selected: null as any,
            granted: new Set<string>(),
            filter: '',
            standard: { read: 'Voir', create: 'Créer', update: 'Modifier', delete: 'Supprimer' } as Record<string, string>,
            roleForm: { open: false, id: null as number | null, name: '', description: '', copy_from: null as number | null },
        };
    },
    computed: {
        dirty(): boolean {
            if ( ! this.selected ) {
                return false;
            }
            const original = new Set<string>( this.selected.permissions );
            return original.size !== this.granted.size || [ ...this.granted ].some( namespace => ! original.has( namespace ) );
        },
        visibleGroups() {
            const term = this.filter.trim().toLowerCase();
            if ( ! term ) {
                return this.groups;
            }
            return this.groups.map( group => ({
                ...group,
                rows: group.label.toLowerCase().includes( term ) ? group.rows : group.rows.filter( row => row.label.toLowerCase().includes( term ) || row.others.some( other => other.label.toLowerCase().includes( term ) ) ),
            }) ).filter( group => group.rows.length );
        },
    },
    async mounted() {
        await this.load();
        window.addEventListener( 'beforeunload', this.warnUnsaved );
    },
    beforeUnmount() {
        window.removeEventListener( 'beforeunload', this.warnUnsaved );
    },
    methods: {
        url,
        warnUnsaved( event: BeforeUnloadEvent ) {
            if ( this.dirty ) {
                event.preventDefault();
            }
        },
        async load( keepId: number | null = null ) {
            try {
                const result = await api( 'get', url( '/api/hdental/roles' ) );
                this.roles = result.roles;
                this.groups = result.groups;
                this.can = result.can;
                const target = this.roles.find( role => role.id === ( keepId ?? this.selected?.id ) )
                    || this.roles.find( role => role.namespace === 'nexopos.store.cashier' )
                    || this.roles[ 0 ];
                if ( target ) {
                    this.selected = target;
                    this.granted = new Set( target.permissions );
                }
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        async select( role ) {
            if ( this.dirty && ! await confirmAction( 'Modifications non enregistrées', `Les changements du rôle « ${this.selected.name} » seront perdus.`, { confirmLabel: 'Continuer sans enregistrer' } ) ) {
                return;
            }
            this.selected = role;
            this.granted = new Set( role.permissions );
            this.filter = '';
        },
        has( namespace: string ): boolean {
            return this.granted.has( namespace );
        },
        toggle( namespace: string, on: boolean ) {
            const next = new Set( this.granted );
            on ? next.add( namespace ) : next.delete( namespace );
            this.granted = next;
        },
        rowNamespaces( row ): string[] {
            return [ ...Object.values( row.standard ), ...row.others.map( other => other.namespace ) ] as string[];
        },
        state( namespaces: string[] ): string {
            const count = namespaces.filter( namespace => this.granted.has( namespace ) ).length;
            return count === 0 ? 'none' : ( count === namespaces.length ? 'all' : 'some' );
        },
        rowState( row ): string {
            return this.state( this.rowNamespaces( row ) );
        },
        groupState( group ): string {
            return this.state( group.rows.flatMap( row => this.rowNamespaces( row ) ) );
        },
        setMany( namespaces: string[], on: boolean ) {
            const next = new Set( this.granted );
            namespaces.forEach( namespace => on ? next.add( namespace ) : next.delete( namespace ) );
            this.granted = next;
        },
        setRow( row, on: boolean ) {
            this.setMany( this.rowNamespaces( row ), on );
        },
        setGroup( group, on: boolean ) {
            this.setMany( group.rows.flatMap( row => this.rowNamespaces( row ) ), on );
        },
        setAll( on: boolean ) {
            this.setMany( this.visibleGroups.flatMap( group => group.rows.flatMap( row => this.rowNamespaces( row ) ) ), on );
        },
        reset() {
            this.granted = new Set( this.selected.permissions );
        },
        async save() {
            this.saving = true;
            try {
                const result = await api( 'put', url( `/api/hdental/roles/${this.selected.id}/permissions` ), { permissions: [ ...this.granted ] } );
                notifySuccess( result.message );
                await this.load( this.selected.id );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        openRoleForm( role = null, copyFrom = null ) {
            this.roleForm = {
                open: true,
                id: role?.id ?? null,
                name: role ? role.name : ( copyFrom ? `${copyFrom.name} (copie)` : '' ),
                description: role?.description ?? '',
                copy_from: copyFrom?.id ?? null,
            };
        },
        async saveRole() {
            this.saving = true;
            try {
                const payload = { name: this.roleForm.name.trim(), description: this.roleForm.description, copy_from: this.roleForm.copy_from };
                const result = this.roleForm.id
                    ? await api( 'put', url( `/api/hdental/roles/${this.roleForm.id}` ), payload )
                    : await api( 'post', url( '/api/hdental/roles' ), payload );
                notifySuccess( result.message );
                this.roleForm.open = false;
                await this.load( this.roleForm.id ?? result.data.id );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async removeRole( role ) {
            if ( ! await confirmAction( 'Supprimer le rôle', `Supprimer le rôle « ${role.name} » ? Il ne doit plus être attribué à aucun utilisateur.`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'delete', url( `/api/hdental/roles/${role.id}` ) );
                notifySuccess( result.message );
                this.selected = null;
                await this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
