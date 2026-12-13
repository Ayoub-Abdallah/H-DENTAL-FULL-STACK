<template>
    <div>
        <hd-page-header title="Paramètres" subtitle="Société, utilisateurs et rôles, modes de paiement et configuration de la plateforme."></hd-page-header>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <a v-for="item of items" :key="item.url" :href="item.url" class="hd-card hd-action-card !items-start !p-6">
                <div class="hd-kpi-icon !w-14 !h-14" :class="item.tone"><i class="las" :class="item.icon"></i></div>
                <div class="flex-auto min-w-0">
                    <div class="font-bold hd-navy text-[16px]">{{ item.title }}</div>
                    <div class="text-[13.5px] text-[#5b6788] mt-1">{{ item.description }}</div>
                </div>
                <div class="hd-action-chevron"><i class="las la-angle-right"></i></div>
            </a>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import { url } from './shared';

export default {
    name: 'hd-settings-hub',
    components: { HdPageHeader },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            items: [
                { title: 'Société & documents', description: 'Raison sociale, coordonnées, RC/NIF/NIS/AI, RIB, TVA, numérotation et mentions des PDF.', icon: 'la-building', tone: 'blue', url: url( '/dashboard/parametres/societe' ) },
                { title: 'Utilisateurs', description: 'Comptes de connexion des administrateurs et vendeurs.', icon: 'la-user-shield', tone: 'indigo', url: url( '/dashboard/parametres/utilisateurs' ) },
                { title: 'Rôles & permissions', description: 'Créez des rôles et cochez, pour chacun, ce qu\'il peut voir, créer, modifier ou supprimer.', icon: 'la-key', tone: 'purple', url: url( '/dashboard/parametres/roles' ) },
                { title: 'Connexion & réseau', description: 'Rester connecté ou déconnexion automatique, et ouverture du POS depuis les autres postes du réseau (adresses, QR code, étapes).', icon: 'la-network-wired', tone: 'green', url: url( '/dashboard/parametres/acces' ) },
                { title: 'Modes de paiement', description: 'Espèces, virement bancaire, chèque, compte client.', icon: 'la-money-check-alt', tone: 'green', url: url( '/dashboard/orders/payments-types' ) },
                { title: 'Types de clients', description: 'Dentistes, cabinets, cliniques, laboratoires.', icon: 'la-user-tag', tone: 'orange', url: url( '/dashboard/customers/groups' ) },
                { title: 'Historique des opérations', description: 'Journal de toutes les actions effectuées sur la plateforme.', icon: 'la-history', tone: 'red', url: url( '/dashboard/parametres/historique' ) },
                { title: 'TVA', description: 'Taux de TVA et documents où elle s\'ajoute aux prix HT (factures, devis, BL, caisse).', icon: 'la-percent', tone: 'blue', url: url( '/dashboard/parametres/societe' ) },
                { title: 'Point de vente', description: 'Remise maximale des vendeurs, ticket et options de la caisse.', icon: 'la-cash-register', tone: 'indigo', url: url( '/dashboard/parametres/societe' ) },
                { title: 'Réglages généraux', description: 'Langue, devise, fuseau horaire, thème et logo.', icon: 'la-cog', tone: 'purple', url: url( '/dashboard/settings/general' ) },
                { title: 'Import Excel', description: 'Produits (avec photos), catégories, clients et fournisseurs depuis un fichier Excel vérifié avant l\'enregistrement.', icon: 'la-file-excel', tone: 'green', url: url( '/dashboard/parametres/import' ) },
                { title: 'Réinitialisation', description: 'Effacer en une fois les ventes de test, le stock, les produits, les clients… en gardant les comptes, réglages et clés API.', icon: 'la-eraser', tone: 'red', url: url( '/dashboard/parametres/reinitialisation' ) },
                { title: 'Changer de PC', description: 'Transférer toutes les données vers un nouvel ordinateur : clic droit sur l\'icône H près de l\'horloge › Changer de PC (export sur l\'ancien, import sur le nouveau).', icon: 'la-exchange-alt', tone: 'blue', url: url( '/dashboard/parametres/acces' ) },
                { title: 'Édition virtuelle (application rouge)', description: 'BL et factures virtuels pour le personnel, sans effet sur le stock. Donnez le rôle « Personnel (édition virtuelle) » aux comptes concernés.', icon: 'la-clone', tone: 'red', url: url( '/dashboard/parametres/utilisateurs' ) },
            ],
        };
    },
};
</script>
