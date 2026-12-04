<template>
    <div>
        <hd-page-header title="Rapports" subtitle="Ventes et marges, encaissements, créances clients et mouvements de stock."></hd-page-header>
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <a v-for="report of reports" :key="report.url" :href="report.url" class="hd-card hd-action-card !items-start !p-6">
                <div class="hd-kpi-icon !w-12 !h-12 !text-[24px] !rounded-2xl" :class="report.tone"><i class="las" :class="report.icon"></i></div>
                <div class="flex-auto min-w-0">
                    <div class="font-bold hd-navy text-[16px]">{{ report.title }}</div>
                    <div class="text-[13px] hd-soft mt-1 leading-relaxed">{{ report.description }}</div>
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
    name: 'hd-reports-hub',
    components: { HdPageHeader },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            reports: [
                { title: 'Ventes & marges', description: 'Chiffre d\'affaires, marge brute, évolution par jour, meilleurs produits, catégories et clients.', icon: 'la-chart-line', tone: 'blue', url: url( '/dashboard/rapports/ventes' ) },
                { title: 'Ventes du jour', description: 'Suivi des ventes au comptoir, encaissements, retours et annulations.', icon: 'la-cash-register', tone: 'indigo', url: url( '/dashboard/ventes' ) },
                { title: 'Créances clients', description: 'Soldes dus par client, retards et ancienneté des créances.', icon: 'la-hand-holding-usd', tone: 'red', url: url( '/dashboard/rapports/creances' ) },
                { title: 'Journal des paiements', description: 'Tous les reçus de paiement avec leurs références.', icon: 'la-receipt', tone: 'green', url: url( '/dashboard/paiements' ) },
                { title: 'Mouvements de stock', description: 'Entrées, sorties, ventes, retours et inventaires par produit.', icon: 'la-exchange-alt', tone: 'purple', url: url( '/dashboard/stock/mouvements' ) },
                { title: 'État du stock', description: 'Valeur du stock, seuils, lots et alertes de réapprovisionnement.', icon: 'la-boxes', tone: 'orange', url: url( '/dashboard/stock' ) },
            ],
        };
    },
};
</script>
