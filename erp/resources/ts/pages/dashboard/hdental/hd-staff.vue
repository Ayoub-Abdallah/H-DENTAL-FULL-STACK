<template>
    <div>
        <hd-page-header title="Utilisateurs" subtitle="Comptes de connexion de l'équipe : administrateurs et vendeurs." :breadcrumb="[ { label: 'Paramètres', url: url( '/dashboard/parametres' ) }, { label: 'Utilisateurs' } ]">
            <template #actions>
                <a :href="url( '/dashboard/parametres/roles' )" class="hd-btn"><i class="las la-key"></i> Rôles & permissions</a>
                <button type="button" class="hd-btn primary" @click="edit( null )"><i class="las la-user-plus"></i> Nouvel utilisateur</button>
            </template>
        </hd-page-header>

        <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4"><div v-for="n in 3" :key="n" class="hd-card p-5"><div class="hd-skeleton h-10 w-2/3"></div><div class="hd-skeleton h-4 w-1/2 mt-4"></div></div></div>
        <div v-else class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4">
            <div v-for="user of users" :key="user.id" class="hd-card p-5 flex flex-col gap-4" :class="{ 'opacity-60': ! user.active }">
                <div class="flex items-start gap-3">
                    <span class="h-12 w-12 rounded-full flex items-center justify-center text-[15px] font-bold shrink-0" :class="user.role_namespace === 'admin' ? 'bg-gradient-to-br from-[#1a6dff] to-[#0b4de1] text-white' : 'bg-[#eaf2ff] text-[#0b6bff]'">{{ initials( user.name ) }}</span>
                    <div class="min-w-0 flex-auto">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-semibold hd-navy truncate">{{ user.name }}</span>
                            <span v-if="user.is_me" class="hd-badge sm sky">Vous</span>
                        </div>
                        <div class="text-[12.5px] hd-muted truncate">@{{ user.username }} · {{ user.email }}</div>
                    </div>
                    <hd-action-menu :items="[
                        { label: 'Modifier', icon: 'la-pen', action: () => edit( user ) },
                        { label: user.active ? 'Désactiver le compte' : 'Réactiver le compte', icon: user.active ? 'la-user-slash' : 'la-user-check', tone: user.active ? 'danger' : '', hidden: user.is_me, action: () => toggle( user ) },
                    ]"></hd-action-menu>
                </div>
                <div class="flex items-center justify-between gap-3 pt-3 border-t border-[#eef2fb]">
                    <span class="hd-badge" :class="user.role_namespace === 'admin' ? 'navy' : 'blue'"><i class="las" :class="user.role_namespace === 'admin' ? 'la-user-shield' : 'la-cash-register'"></i>{{ user.role }}</span>
                    <span class="text-[12.5px]" :class="user.active ? 'text-[#0e9f6e]' : 'text-[#dc2626]'"><span class="hd-dot mr-1.5" :class="user.active ? 'bg-[#0bba5e]' : 'bg-[#dc2626]'"></span>{{ user.active ? 'Actif' : 'Désactivé' }}</span>
                    <span class="text-[12.5px] hd-muted">{{ user.sales_today }} vente(s) aujourd'hui</span>
                </div>
            </div>
        </div>

        <hd-modal v-model="open" :title="form.id ? 'Modifier l\'utilisateur' : 'Nouvel utilisateur'" subtitle="L'utilisateur se connecte avec son nom d'utilisateur et son mot de passe." icon="la-user-shield" size="md">
            <div class="hd-form-grid cols-2">
                <div><label class="hd-label" for="st_first">Prénom</label><input id="st_first" class="hd-input" v-model="form.first_name" /></div>
                <div><label class="hd-label" for="st_last">Nom</label><input id="st_last" class="hd-input" v-model="form.last_name" /></div>
                <div><label class="hd-label" for="st_user">Nom d'utilisateur <span class="hd-required">*</span></label><input id="st_user" class="hd-input" :class="{ invalid: errors.username }" v-model="form.username" autocomplete="off" /><p v-if="errors.username" class="hd-error">{{ errors.username }}</p></div>
                <div><label class="hd-label" for="st_email">E-mail <span class="hd-required">*</span></label><input id="st_email" type="email" class="hd-input" :class="{ invalid: errors.email }" v-model="form.email" autocomplete="off" /><p v-if="errors.email" class="hd-error">{{ errors.email }}</p></div>
                <div class="span-full">
                    <span class="hd-label">Rôle <span class="hd-required">*</span></span>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <button v-for="role of roles" :key="role.id" type="button" @click="form.role_id = role.id"
                            class="rounded-xl border px-3 py-2.5 text-left transition flex items-center gap-2.5"
                            :class="form.role_id === role.id ? 'border-[#0f5ffd] bg-[#eef4ff] ring-2 ring-[#0f5ffd]/15' : 'border-[#dfe7fa] bg-white hover:bg-[#f7f9ff]'">
                            <i class="las text-[20px]" :class="[ role.namespace === 'admin' ? 'la-user-shield' : ( role.namespace === 'nexopos.store.cashier' ? 'la-cash-register' : 'la-user-cog' ), form.role_id === role.id ? 'text-[#0b56f0]' : 'text-[#5a6690]' ]"></i>
                            <span class="text-[13.5px] font-semibold hd-navy">{{ role.name }}</span>
                        </button>
                    </div>
                    <p v-if="errors.role_id" class="hd-error">{{ errors.role_id }}</p>
                </div>
                <div><label class="hd-label" for="st_pass">{{ form.id ? 'Nouveau mot de passe' : 'Mot de passe' }} <span v-if="! form.id" class="hd-required">*</span></label><hd-password-input id="st_pass" :class="{ invalid: errors.password }" v-model="form.password" autocomplete="new-password" :placeholder="form.id ? 'Laisser vide pour ne pas changer' : '8 caractères minimum'"></hd-password-input><p v-if="errors.password" class="hd-error">{{ errors.password }}</p></div>
                <div><label class="hd-label" for="st_pass2">Confirmation</label><hd-password-input id="st_pass2" v-model="form.password_confirmation" autocomplete="new-password"></hd-password-input></div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="open = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="saving" @click="save"><i class="las la-check"></i> Enregistrer</button>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPasswordInput from './components/HdPasswordInput.vue';
import HdPageHeader from './components/HdPageHeader.vue';
import HdModal from './components/HdModal.vue';
import HdActionMenu from './components/HdActionMenu.vue';
import { api, url, initials, notifyError, notifySuccess, confirmAction, errorMessage } from './shared';

const blank = () => ({ id: null, username: '', email: '', first_name: '', last_name: '', role_id: null, active: true, password: '', password_confirmation: '' });

export default {
    name: 'hd-staff',
    components: { HdPageHeader, HdModal, HdActionMenu, HdPasswordInput },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return { users: [] as any[], roles: [] as any[], loading: true, open: false, saving: false, form: blank() as any, errors: {} as Record<string, string> };
    },
    mounted() {
        this.load();
    },
    methods: {
        url, initials,
        async load() {
            this.loading = true;
            try {
                const data = await api( 'get', url( '/api/hdental/staff' ) );
                this.users = data.users;
                this.roles = data.roles;
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        edit( user ) {
            this.errors = {};
            this.form = user ? { ...blank(), id: user.id, username: user.username, email: user.email, first_name: user.first_name, last_name: user.last_name, role_id: user.role_id, active: user.active } : { ...blank(), role_id: this.roles.find( r => r.namespace === 'nexopos.store.cashier' )?.id ?? null };
            this.open = true;
        },
        async save() {
            this.saving = true;
            this.errors = {};
            try {
                const result = this.form.id
                    ? await api( 'put', url( `/api/hdental/staff/${this.form.id}` ), this.form )
                    : await api( 'post', url( '/api/hdental/staff' ), this.form );
                notifySuccess( result.message );
                this.open = false;
                this.load();
            } catch ( error: any ) {
                const fieldErrors = error?.errors || error?.data?.errors;
                if ( fieldErrors ) {
                    this.errors = Object.fromEntries( Object.entries( fieldErrors ).map( ( [ key, value ]: any ) => [ key, Array.isArray( value ) ? value[ 0 ] : value ] ) );
                }
                notifyError( { message: errorMessage( error ) } );
            } finally {
                this.saving = false;
            }
        },
        async toggle( user ) {
            if ( user.active && ! await confirmAction( 'Désactiver le compte', `${user.name} ne pourra plus se connecter. Son historique est conservé.`, { confirmLabel: 'Désactiver', tone: 'danger' } ) ) {
                return;
            }
            try {
                notifySuccess( ( await api( 'post', url( `/api/hdental/staff/${user.id}/toggle` ) ) ).message );
                this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
