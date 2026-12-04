<template>
    <div>
        <hd-page-header title="Ventes" :subtitle="periodLabel">
            <template #actions>
                <div class="hd-segment">
                    <button v-for="option of periods" :key="option.value" type="button" :class="{ active: period === option.value }" @click="setPeriod( option.value )">{{ option.label }}</button>
                </div>
                <div v-if="period === 'custom'" class="flex items-center gap-2">
                    <input type="date" class="hd-input sm !w-[150px]" v-model="range.from" :max="range.to" aria-label="Du" @change="reloadAll" />
                    <span class="hd-muted text-sm">au</span>
                    <input type="date" class="hd-input sm !w-[150px]" v-model="range.to" :min="range.from" aria-label="Au" @change="reloadAll" />
                </div>
                <a v-if="props.can && props.can.pos" :href="url( '/dashboard/point-de-vente' )" class="hd-btn primary"><i class="las la-cash-register"></i> Nouvelle vente</a>
            </template>
        </hd-page-header>

        <div class="hd-stat-grid mb-5">
            <hd-stat-tile label="Chiffre d'affaires" :value="money( summary.revenue )" :hint="plural( summary.count, 'vente' ) + ( summary.void_count ? ' · ' + plural( summary.void_count, 'annulée' ) : '' )" icon="la-chart-line" tone="blue"></hd-stat-tile>
            <hd-stat-tile label="Encaissé" :value="money( summary.collected )" :hint="summary.refunded > 0 ? 'Après ' + money( summary.refunded ) + ' remboursés' : 'Paiements reçus sur la période'" icon="la-wallet" tone="green"></hd-stat-tile>
            <hd-stat-tile label="Reste à encaisser" :value="money( summary.due )" hint="Ventes à crédit ou partiellement payées" icon="la-hourglass-half" :tone="summary.due > 0 ? 'orange' : 'gray'"></hd-stat-tile>
            <hd-stat-tile label="Panier moyen" :value="money( summary.average )" hint="Par vente validée" icon="la-shopping-basket" tone="indigo"></hd-stat-tile>
            <hd-stat-tile label="Retours" :value="money( summary.returns_value )" :hint="plural( summary.returns_count, 'retour' )" icon="la-undo-alt" :tone="summary.returns_count ? 'purple' : 'gray'"></hd-stat-tile>
        </div>

        <div class="grid grid-cols-1 2xl:grid-cols-[minmax(0,1fr)_340px] gap-5 items-start">
            <hd-data-list
                ref="list"
                endpoint="/api/hdental/sales"
                :columns="columns"
                :tabs="tabs"
                :initial-tab="status"
                tab-param="status"
                :query="query"
                :per-page="20"
                clickable
                search-placeholder="N° de vente, client, téléphone…"
                empty-text="Aucune vente sur cette période."
                empty-icon="la-receipt"
                @row-click="openSale"
                @loaded="onLoaded">
                <template #filters>
                    <hd-select v-model="payment" :options="paymentOptions" size="sm" placeholder="Tous les paiements" :block="false" min-width="170px" icon="la-wallet"></hd-select>
                    <hd-select v-if="props.can_read_all && sellerOptions.length > 2" v-model="author" :options="sellerOptions" size="sm" placeholder="Tous les vendeurs" :block="false" min-width="160px" icon="la-user"></hd-select>
                </template>
                <template #cell-code="{ row }">
                    <div class="hd-cell-main">{{ row.code }}</div>
                    <div class="hd-cell-sub">{{ isSingleDay ? time( row.created_at ) : date( row.created_at, true ) }}<template v-if="row.invoice_number"> · {{ row.invoice_number }}</template></div>
                </template>
                <template #cell-customer="{ row }">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="h-8 w-8 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0" :class="row.customer.walk_in ? 'bg-[#eef1f8] text-[#56618a]' : 'bg-[#eaf2ff] text-[#0b6bff]'">{{ row.customer.walk_in ? 'CC' : initials( row.customer.name ) }}</span>
                        <div class="min-w-0">
                            <div class="hd-cell-main truncate max-w-[220px]">{{ row.customer.name }}</div>
                            <div class="hd-cell-sub">{{ row.customer.phone || row.author }}</div>
                        </div>
                    </div>
                </template>
                <template #cell-items_count="{ row }">
                    <span class="hd-num">{{ row.items_count }}</span>
                    <span v-if="row.returns_count" class="hd-badge sm purple ml-1.5" title="Retour enregistré"><i class="las la-undo-alt"></i>{{ row.returns_count }}</span>
                </template>
                <template #cell-payment_methods="{ row }">
                    <div class="flex flex-wrap gap-1">
                        <span v-for="label of row.payment_methods" :key="label" class="hd-badge sm gray">{{ label.replace( ' bancaire', '' ) }}</span>
                        <span v-if="row.payment_methods.length === 0" class="hd-muted text-[12.5px]">—</span>
                    </div>
                </template>
                <template #cell-total="{ row }"><span class="font-semibold">{{ money( row.total ) }}</span></template>
                <template #cell-due="{ row }"><span :class="row.due > 0 ? 'text-[#e0590a] font-semibold' : 'hd-muted'">{{ row.due > 0 ? money( row.due ) : '—' }}</span></template>
                <template #cell-status="{ row }"><hd-badge type="sale" :value="row.status"></hd-badge></template>
                <template #cell-open>
                    <i class="las la-angle-right text-[18px] hd-muted"></i>
                </template>
            </hd-data-list>

            <div class="flex flex-col gap-5">
                <div class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-wallet"></i> Encaissements</h2></div>
                    <div class="hd-card-body !pt-0">
                        <div v-if="summary.payments.length === 0" class="text-[13px] hd-muted py-3">Aucun paiement sur la période.</div>
                        <div v-for="item of summary.payments" :key="item.identifier" class="py-2.5">
                            <div class="flex items-center justify-between gap-3 text-[13.5px]">
                                <span class="flex items-center gap-2 min-w-0"><i class="las text-[18px] text-[#0b6bff]" :class="paymentIcon( item.identifier )"></i><span class="truncate">{{ item.label }}</span><span class="hd-muted text-[12px]">· {{ item.count }}</span></span>
                                <span class="font-semibold hd-num">{{ money( item.amount ) }}</span>
                            </div>
                            <div class="hd-progress mt-2"><span class="ok" :style="{ width: share( item.amount ) + '%' }"></span></div>
                        </div>
                        <div v-if="summary.refunded > 0" class="flex items-center justify-between text-[13px] pt-3 mt-1 hd-divider">
                            <span class="hd-muted">Remboursé sur retours</span>
                            <span class="font-semibold text-[#dc2626]">− {{ money( summary.refunded ) }}</span>
                        </div>
                    </div>
                </div>

                <div v-if="isSingleDay && summary.hourly.length" class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-clock"></i> Activité de la journée</h2></div>
                    <div class="hd-card-body !pt-0">
                        <div class="flex items-end gap-1 h-28">
                            <div v-for="slot of summary.hourly" :key="slot.hour" class="flex-1 flex flex-col items-center gap-1 h-full justify-end" :title="slot.hour + 'h : ' + money( slot.total )">
                                <div class="w-full rounded-md transition-all" :class="slot.total > 0 ? 'bg-gradient-to-t from-[#0b56f0] to-[#5b97ff]' : 'bg-[#eef2fb]'" :style="{ height: Math.max( 4, hourShare( slot.total ) ) + '%' }"></div>
                            </div>
                        </div>
                        <div class="flex justify-between text-[11px] hd-muted mt-1.5"><span>{{ summary.hourly[ 0 ].hour }}h</span><span>{{ summary.hourly[ Math.floor( summary.hourly.length / 2 ) ].hour }}h</span><span>{{ summary.hourly[ summary.hourly.length - 1 ].hour }}h</span></div>
                    </div>
                </div>

                <div v-if="props.can_read_all && summary.sellers.length" class="hd-card">
                    <div class="hd-card-head"><h2 class="hd-card-title"><i class="las la-user-tie"></i> Par vendeur</h2></div>
                    <div class="hd-card-body !pt-0 flex flex-col gap-1">
                        <div v-for="seller of summary.sellers" :key="seller.id" class="flex items-center gap-3 py-2">
                            <span class="h-8 w-8 rounded-full bg-[#eaf2ff] text-[#0b6bff] flex items-center justify-center text-[11px] font-bold shrink-0">{{ initials( seller.name ) }}</span>
                            <div class="min-w-0 flex-auto">
                                <div class="text-[13.5px] font-semibold truncate">{{ seller.name }}</div>
                                <div class="text-[12px] hd-muted">{{ plural( seller.count, 'vente' ) }}</div>
                            </div>
                            <span class="text-[13.5px] font-semibold hd-num">{{ money( seller.total ) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sale detail -->
        <hd-drawer v-model="drawerOpen" size="lg" @close="sale = null">
            <template #title>
                <div v-if="sale" class="flex items-center gap-3 flex-wrap">
                    <h3 class="text-[19px] font-bold hd-navy">Vente {{ sale.code }}</h3>
                    <hd-badge type="sale" :value="sale.status"></hd-badge>
                </div>
                <p v-if="sale" class="text-[13px] hd-muted mt-1">{{ date( sale.created_at, true ) }} · par {{ sale.author }}</p>
                <div v-else class="hd-skeleton h-6 w-48"></div>
            </template>
            <div v-if="saleLoading && ! sale" class="flex justify-center py-16"><hd-spinner :size="30"></hd-spinner></div>
            <div v-else-if="sale" class="flex flex-col gap-5">
                <div v-if="sale.status === 'void'" class="rounded-xl border border-[#f9d4d4] bg-[#fff5f5] px-4 py-3 text-[13.5px] text-[#b42318]">
                    <b>Vente annulée.</b> Le stock a été réintégré.<template v-if="sale.voidance_reason"> Motif : {{ sale.voidance_reason }}</template>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div class="hd-panel flex items-center gap-3">
                        <span class="h-10 w-10 rounded-full flex items-center justify-center text-[13px] font-bold shrink-0" :class="sale.customer.walk_in ? 'bg-[#e8edf8] text-[#56618a]' : 'bg-[#e3edff] text-[#0b6bff]'">{{ sale.customer.walk_in ? 'CC' : initials( sale.customer.name ) }}</span>
                        <div class="min-w-0 flex-auto">
                            <div class="text-[12px] hd-muted">Client</div>
                            <a v-if="! sale.customer.walk_in" :href="url( '/dashboard/clients/' + sale.customer.id )" class="font-semibold hd-navy hover:text-[#0f5ffd] truncate block">{{ sale.customer.name }}</a>
                            <div v-else class="font-semibold hd-navy">{{ sale.customer.name }}</div>
                            <div v-if="sale.customer.phone" class="text-[12px] hd-muted">{{ sale.customer.phone }}</div>
                        </div>
                    </div>
                    <div class="hd-panel">
                        <div class="text-[12px] hd-muted">Document</div>
                        <template v-if="sale.invoice_number">
                            <a :href="url( '/dashboard/factures/' + sale.id )" class="font-semibold hd-navy hover:text-[#0f5ffd]">Facture {{ sale.invoice_number }}</a>
                            <div class="text-[12px] hd-muted">Numérotation légale</div>
                        </template>
                        <template v-else>
                            <div class="font-semibold hd-navy">Ticket {{ sale.code }}</div>
                            <div class="text-[12px] hd-muted">Pas de facture émise</div>
                        </template>
                    </div>
                </div>

                <div class="hd-card !shadow-none border !border-[#e6ecfa] overflow-hidden">
                    <div class="hd-table-wrap">
                        <table class="hd-table compact">
                            <thead><tr><th>Article</th><th class="num">Qté</th><th class="num">P.U.</th><th class="num">Total</th></tr></thead>
                            <tbody>
                                <tr v-for="line of sale.lines" :key="line.id">
                                    <td>
                                        <div class="hd-cell-main">{{ line.name }}</div>
                                        <div class="hd-cell-sub">{{ line.unit }}<template v-if="line.discount > 0"> · remise {{ money( line.discount ) }}</template></div>
                                    </td>
                                    <td class="num">
                                        <span>{{ number( line.quantity, 2 ) }}</span>
                                        <div v-if="line.returned_quantity > 0" class="text-[11.5px] text-[#6d4cff] font-semibold">{{ number( line.returned_quantity, 2 ) }} retourné{{ line.returned_quantity > 1 ? 's' : '' }}</div>
                                    </td>
                                    <td class="num">{{ money( line.unit_price ) }}</td>
                                    <td class="num font-semibold">{{ money( line.total ) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="px-5 py-3 border-t border-[#eef2fb] bg-[#fafbff]">
                        <div class="max-w-[320px] ml-auto">
                            <div class="hd-kv"><span>Sous-total</span><span>{{ money( sale.subtotal ) }}</span></div>
                            <div v-if="sale.discount > 0" class="hd-kv"><span>Remise</span><span class="!text-[#dc2626]">− {{ money( sale.discount ) }}</span></div>
                            <div class="hd-kv !text-[15px]"><span class="!text-[#0a0e45] font-semibold">Total</span><span class="!text-[17px]">{{ money( sale.total ) }}</span></div>
                            <div class="hd-kv"><span>Payé</span><span class="!text-[#0e9f6e]">{{ money( sale.paid ) }}</span></div>
                            <div v-if="sale.due > 0" class="hd-kv"><span>Reste à payer</span><span class="!text-[#e0590a]">{{ money( sale.due ) }}</span></div>
                            <div v-if="sale.change > 0" class="hd-kv"><span>Monnaie rendue</span><span>{{ money( sale.change ) }}</span></div>
                        </div>
                    </div>
                </div>

                <div>
                    <h4 class="text-[13px] font-bold uppercase tracking-wider hd-muted mb-2">Paiements</h4>
                    <div v-if="sale.payments.length === 0" class="text-[13.5px] hd-muted">Aucun paiement enregistré.</div>
                    <div v-for="payment of sale.payments" :key="payment.id" class="flex items-center gap-3 py-2.5 border-b border-[#eef2fb] last:border-0">
                        <span class="hd-stat-icon hd-tone-green !w-9 !h-9 !text-[17px]"><i class="las" :class="paymentIcon( payment.identifier )"></i></span>
                        <div class="min-w-0 flex-auto">
                            <div class="text-[13.5px] font-semibold">{{ payment.label }}<span v-if="payment.reference" class="hd-muted font-normal"> · {{ payment.reference }}</span></div>
                            <div class="text-[12px] hd-muted">{{ date( payment.date, true ) }}<template v-if="payment.receipt_number"> · {{ payment.receipt_number }}</template></div>
                        </div>
                        <span class="font-semibold hd-num text-[13.5px]">{{ money( payment.value ) }}</span>
                        <button v-if="payment.receipt_number" type="button" class="hd-btn icon xs ghost" title="Reçu PDF" @click="openPdf( '/dashboard/documents/recu/' + payment.id )"><i class="las la-file-pdf"></i></button>
                    </div>
                </div>

                <div v-if="sale.returns.length">
                    <h4 class="text-[13px] font-bold uppercase tracking-wider hd-muted mb-2">Retours</h4>
                    <div v-for="item of sale.returns" :key="item.id" class="flex items-start gap-3 py-2.5 border-b border-[#eef2fb] last:border-0">
                        <span class="hd-stat-icon hd-tone-purple !w-9 !h-9 !text-[17px]"><i class="las la-undo-alt"></i></span>
                        <div class="min-w-0 flex-auto">
                            <div class="text-[13.5px] font-semibold">{{ item.number }} · {{ money( item.returned_value ) }}</div>
                            <div class="text-[12px] hd-muted">{{ date( item.date, true ) }} · {{ item.lines.map( line => number( line.quantity, 2 ) + ' × ' + line.name ).join( ', ' ) }}</div>
                            <div class="text-[12px] mt-0.5" :class="item.refunded_amount > 0 ? 'text-[#dc2626]' : 'hd-muted'">{{ item.refunded_amount > 0 ? 'Remboursé ' + money( item.refunded_amount ) + ( item.refund_method ? ' (' + item.refund_method + ')' : '' ) : 'Déduit du montant restant dû' }}</div>
                        </div>
                        <button type="button" class="hd-btn icon xs ghost" title="Bon de retour PDF" @click="openPdf( '/dashboard/documents/retour/' + item.id )"><i class="las la-file-pdf"></i></button>
                    </div>
                </div>

                <div>
                    <label class="hd-label" for="sale_note">Note interne</label>
                    <div class="flex gap-2">
                        <input id="sale_note" class="hd-input" v-model="noteDraft" placeholder="Ajouter une note sur la vente…" @keydown.enter.prevent="saveNote" />
                        <button v-if="noteDraft !== ( sale.note || '' )" type="button" class="hd-btn soft" @click="saveNote">Enregistrer</button>
                    </div>
                </div>
            </div>
            <template v-if="sale" #footer>
                <button v-if="sale.can.void" type="button" class="hd-btn ghost danger mr-auto" @click="voidSale"><i class="las la-ban"></i> Annuler la vente</button>
                <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/ticket/' + sale.id )"><i class="las la-receipt"></i> Ticket</button>
                <button v-if="sale.invoice_number" type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/facture/' + sale.id )"><i class="las la-file-invoice"></i> Facture</button>
                <button v-else-if="sale.can.invoice" type="button" class="hd-btn" @click="registerInvoice"><i class="las la-file-invoice"></i> Facturer</button>
                <button v-if="props.can && props.can.pos && sale.status !== 'void'" type="button" class="hd-btn" title="Recharger les articles dans le point de vente" @click="reuse"><i class="las la-redo-alt"></i> Reprendre au POS</button>
                <button v-if="sale.can.return" type="button" class="hd-btn" @click="openReturn"><i class="las la-undo-alt"></i> Retour</button>
                <button v-if="sale.can.pay" type="button" class="hd-btn primary" @click="paymentOpen = true"><i class="las la-hand-holding-usd"></i> Encaisser</button>
            </template>
        </hd-drawer>

        <!-- Return -->
        <hd-modal v-model="returnOpen" :title="'Retour sur la vente ' + ( sale ? sale.code : '' )" subtitle="Les articles remis en stock sont réintégrés automatiquement." size="lg" icon="la-undo-alt" tone="purple">
            <div v-if="sale" class="flex flex-col gap-4">
                <div class="rounded-xl border border-[#e6ecfa] overflow-hidden">
                    <table class="hd-table compact">
                        <thead><tr><th>Article</th><th class="num">Vendu</th><th class="center" style="width: 150px">À retourner</th><th style="width: 170px">État</th><th class="num">Valeur</th></tr></thead>
                        <tbody>
                            <tr v-for="line of returnLines" :key="line.order_product_id" :class="{ 'opacity-50': line.max <= 0 }">
                                <td><div class="hd-cell-main">{{ line.name }}</div><div class="hd-cell-sub">{{ money( line.unit_value ) }} / {{ line.unit || 'unité' }}</div></td>
                                <td class="num">{{ number( line.max, 2 ) }}</td>
                                <td>
                                    <div class="flex items-center justify-center rounded-[10px] border border-[#dbe3f6] bg-white overflow-hidden w-[128px] mx-auto">
                                        <button type="button" class="w-9 h-9 hover:bg-[#f1f5ff] disabled:opacity-40" :disabled="line.quantity <= 0" @click="line.quantity = Math.max( 0, line.quantity - 1 )" aria-label="Diminuer"><i class="las la-minus"></i></button>
                                        <input type="number" min="0" :max="line.max" step="any" v-model.number="line.quantity" class="w-12 h-9 text-center text-[13.5px] font-semibold outline-none" :disabled="line.max <= 0" aria-label="Quantité retournée" @blur="clampReturn( line )" />
                                        <button type="button" class="w-9 h-9 hover:bg-[#f1f5ff] disabled:opacity-40" :disabled="line.quantity >= line.max" @click="line.quantity = Math.min( line.max, line.quantity + 1 )" aria-label="Augmenter"><i class="las la-plus"></i></button>
                                    </div>
                                </td>
                                <td><hd-select v-model="line.condition" :options="conditionOptions" size="sm" :disabled="line.max <= 0" aria-label="État de l'article"></hd-select></td>
                                <td class="num font-semibold">{{ money( line.quantity * line.unit_value ) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="hd-btn sm soft" @click="returnAll"><i class="las la-check-double"></i> Tout retourner</button>
                    <button type="button" class="hd-btn sm ghost" @click="returnLines.forEach( line => line.quantity = 0 )">Réinitialiser</button>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="flex flex-col gap-3">
                        <div>
                            <label class="hd-label">Mode de remboursement</label>
                            <hd-select v-model="returnForm.refund_method" :options="refundOptions"></hd-select>
                            <p class="hd-help">Utilisé seulement si le client a payé plus que le nouveau total.</p>
                        </div>
                        <div>
                            <label class="hd-label" for="return_reason">Motif</label>
                            <input id="return_reason" class="hd-input" v-model="returnForm.reason" placeholder="Ex. produit non adapté, erreur de référence…" />
                        </div>
                    </div>
                    <div class="hd-panel">
                        <div class="hd-kv"><span>Valeur retournée</span><span>{{ money( returnValue ) }}</span></div>
                        <div class="hd-kv"><span>Nouveau total estimé</span><span>{{ money( estimatedTotal ) }}</span></div>
                        <div class="hd-kv"><span>Déjà payé</span><span>{{ money( sale.paid ) }}</span></div>
                        <div class="hd-kv pt-2 mt-1 border-t border-[#e6ecfa] !text-[15px]"><span class="!text-[#0a0e45] font-semibold">À rembourser</span><span class="!text-[18px]" :class="refundEstimate > 0 ? '!text-[#dc2626]' : ''">{{ money( refundEstimate ) }}</span></div>
                        <p v-if="refundEstimate <= 0 && returnValue > 0" class="hd-help">Le retour réduit le montant restant dû, aucun remboursement.</p>
                    </div>
                </div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="returnOpen = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="returnValue <= 0 || saving" @click="submitReturn"><i class="las la-check"></i> Valider le retour</button>
            </template>
        </hd-modal>

        <hd-payment-modal v-if="sale" v-model="paymentOpen" :order-id="sale.id" :due="sale.due" :payment-types="props.payment_types || []" @saved="refreshSale"></hd-payment-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdStatTile from './components/HdStatTile.vue';
import HdDataList from './components/HdDataList.vue';
import HdBadge from './components/HdBadge.vue';
import HdDrawer from './components/HdDrawer.vue';
import HdModal from './components/HdModal.vue';
import HdSelect from './components/HdSelect.vue';
import HdSpinner from './components/HdSpinner.vue';
import HdPaymentModal from './components/HdPaymentModal.vue';
import { api, url, money, number, date, time, initials, paymentIcon, periodRange, openPdf, notifyError, notifySuccess, confirmAction, promptAction } from './shared';

const emptySummary = () => ({ count: 0, void_count: 0, revenue: 0, collected: 0, due: 0, average: 0, returns_count: 0, returns_value: 0, refunded: 0, payments: [] as any[], sellers: [] as any[], hourly: [] as any[] });

export default {
    name: 'hd-sales',
    components: { HdPageHeader, HdStatTile, HdDataList, HdBadge, HdDrawer, HdModal, HdSelect, HdSpinner, HdPaymentModal },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        const initialPeriod = this.props.from ? 'custom' : 'today';
        const range = this.props.from ? { from: this.props.from, to: this.props.to || this.props.from } : periodRange( 'today' );
        return {
            period: initialPeriod,
            range,
            status: this.props.status || '',
            payment: null as string | null,
            author: null as number | null,
            summary: emptySummary(),
            tabCounts: {} as Record<string, number>,
            drawerOpen: false,
            sale: null as any,
            saleLoading: false,
            noteDraft: '',
            returnOpen: false,
            returnLines: [] as any[],
            returnForm: { refund_method: 'cash-payment', reason: '' },
            paymentOpen: false,
            saving: false,
            periods: [
                { value: 'today', label: "Aujourd'hui" },
                { value: 'yesterday', label: 'Hier' },
                { value: 'week', label: '7 jours' },
                { value: 'month', label: 'Ce mois' },
                { value: 'custom', label: 'Période' },
            ],
            conditionOptions: [
                { value: 'unspoiled', label: 'Remis en stock', icon: 'la-box' },
                { value: 'damaged', label: 'Endommagé (hors stock)', icon: 'la-heart-broken' },
            ],
        };
    },
    computed: {
        columns() {
            return [
                { key: 'code', label: this.isSingleDay ? 'Heure · N°' : 'Date · N°' },
                { key: 'customer', label: 'Client' },
                { key: 'items_count', label: 'Articles' },
                { key: 'payment_methods', label: 'Paiement' },
                { key: 'total', label: 'Total', align: 'right' },
                { key: 'due', label: 'Reste', align: 'right' },
                { key: 'status', label: 'Statut' },
                { key: 'open', label: '', width: '36px' },
            ];
        },
        tabs() {
            return [
                { value: '', label: 'Toutes' },
                { value: 'paid', label: 'Payées' },
                { value: 'due', label: 'À encaisser' },
                { value: 'returns', label: 'Retours' },
                { value: 'void', label: 'Annulées' },
            ];
        },
        query() {
            return { from: this.range.from, to: this.range.to, payment: this.payment, author_id: this.author };
        },
        isSingleDay() {
            return this.range.from === this.range.to;
        },
        periodLabel() {
            const today = periodRange( 'today' ).from;
            if ( this.isSingleDay ) {
                return this.range.from === today ? `Ventes d'aujourd'hui · ${date( this.range.from )}` : `Ventes du ${date( this.range.from )}`;
            }
            return `Ventes du ${date( this.range.from )} au ${date( this.range.to )}`;
        },
        paymentOptions() {
            return [ { value: null, label: 'Tous les paiements' }, ...( this.props.payment_types || [] ).map( type => ({ value: type.identifier, label: type.label, icon: paymentIcon( type.identifier ) }) ) ];
        },
        sellerOptions() {
            return [ { value: null, label: 'Tous les vendeurs' }, ...( this.props.sellers || [] ).map( seller => ({ value: seller.id, label: seller.name }) ) ];
        },
        refundOptions() {
            return ( this.props.payment_types || [] )
                .filter( type => type.identifier !== 'account-payment' || ( this.sale && ! this.sale.customer.walk_in ) )
                .map( type => ({ value: type.identifier, label: type.identifier === 'account-payment' ? 'Avoir sur le compte client' : type.label, icon: paymentIcon( type.identifier ) }) );
        },
        returnValue() {
            return Math.round( this.returnLines.reduce( ( sum, line ) => sum + Number( line.quantity || 0 ) * line.unit_value, 0 ) * 100 ) / 100;
        },
        estimatedTotal() {
            if ( ! this.sale ) {
                return 0;
            }
            const linesTotal = this.sale.lines.reduce( ( sum, line ) => sum + Number( line.total ), 0 );
            const ratio = linesTotal > 0 ? this.sale.total / linesTotal : 1;
            return Math.max( 0, Math.round( ( this.sale.total - this.returnValue * ratio ) * 100 ) / 100 );
        },
        refundEstimate() {
            return this.sale ? Math.max( 0, Math.round( ( this.sale.paid - this.estimatedTotal ) * 100 ) / 100 ) : 0;
        },
    },
    watch: {
        query: { deep: true, handler() { this.loadSummary(); } },
    },
    mounted() {
        this.loadSummary();
        if ( this.props.sale ) {
            this.openSale( { id: this.props.sale } );
        }
    },
    methods: {
        url, money, number, date, time, initials, paymentIcon, openPdf,
        plural( count: number, word: string ) {
            return `${count} ${word}${count > 1 ? 's' : ''}`;
        },
        share( amount: number ) {
            const max = Math.max( ...this.summary.payments.map( item => item.amount ), 1 );
            return Math.round( ( amount / max ) * 100 );
        },
        hourShare( total: number ) {
            const max = Math.max( ...this.summary.hourly.map( slot => slot.total ), 1 );
            return Math.round( ( total / max ) * 100 );
        },
        setPeriod( value: string ) {
            this.period = value;
            if ( value !== 'custom' ) {
                this.range = periodRange( value );
            }
        },
        reloadAll() {
            this.range = { ...this.range };
        },
        onLoaded() {},
        async loadSummary() {
            try {
                const params = new URLSearchParams();
                Object.entries( this.query ).forEach( ( [ key, value ] ) => {
                    if ( value !== null && value !== undefined && value !== '' ) {
                        params.set( key, String( value ) );
                    }
                });
                this.summary = { ...emptySummary(), ...await api( 'get', url( `/api/hdental/sales/summary?${params}` ) ) };
            } catch ( error ) {
                notifyError( error );
            }
        },
        async openSale( row: any ) {
            this.drawerOpen = true;
            this.saleLoading = true;
            this.sale = null;
            try {
                this.sale = await api( 'get', url( `/api/hdental/sales/${row.id}` ) );
                this.noteDraft = this.sale.note || '';
            } catch ( error ) {
                notifyError( error );
                this.drawerOpen = false;
            } finally {
                this.saleLoading = false;
            }
        },
        async refreshSale() {
            if ( this.sale ) {
                const id = this.sale.id;
                this.sale = await api( 'get', url( `/api/hdental/sales/${id}` ) );
                this.noteDraft = this.sale.note || '';
            }
            ( this.$refs.list as any )?.load();
            this.loadSummary();
        },
        async saveNote() {
            try {
                const result = await api( 'put', url( `/api/hdental/sales/${this.sale.id}/note` ), { note: this.noteDraft } );
                this.sale.note = this.noteDraft;
                notifySuccess( result.message );
            } catch ( error ) {
                notifyError( error );
            }
        },
        openReturn() {
            this.returnLines = this.sale.lines.map( line => ({
                order_product_id: line.id,
                name: line.name,
                unit: line.unit,
                unit_value: line.unit_value,
                max: Number( line.quantity ),
                quantity: 0,
                condition: 'unspoiled',
            }) );
            this.returnForm = { refund_method: 'cash-payment', reason: '' };
            this.returnOpen = true;
        },
        clampReturn( line ) {
            line.quantity = Math.min( line.max, Math.max( 0, Number( line.quantity ) || 0 ) );
        },
        returnAll() {
            this.returnLines.forEach( line => line.quantity = line.max );
        },
        async submitReturn() {
            const lines = this.returnLines.filter( line => line.quantity > 0 ).map( line => ({ order_product_id: line.order_product_id, quantity: line.quantity, condition: line.condition }) );
            if ( lines.length === 0 ) {
                return;
            }
            this.saving = true;
            try {
                const result = await api( 'post', url( `/api/hdental/sales/${this.sale.id}/returns` ), { lines, ...this.returnForm } );
                notifySuccess( result.message + ( result.data.refunded_amount > 0 ? ` À rembourser : ${money( result.data.refunded_amount )}.` : '' ) );
                this.returnOpen = false;
                await this.refreshSale();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async voidSale() {
            const reason = await promptAction( `Annuler la vente ${this.sale.code}`, 'Les articles seront réintégrés au stock. La vente reste visible avec le statut « Annulée ».', { label: 'Motif de l\'annulation', required: true, placeholder: 'Ex. erreur de saisie, client a renoncé…', requiredMessage: 'Indiquez le motif de l\'annulation.' }, { confirmLabel: 'Annuler la vente', tone: 'danger' } );
            if ( reason === null ) {
                return;
            }
            try {
                const result = await api( 'post', url( `/api/hdental/sales/${this.sale.id}/void` ), { reason } );
                notifySuccess( result.message );
                await this.refreshSale();
            } catch ( error ) {
                notifyError( error );
            }
        },
        async registerInvoice() {
            if ( ! await confirmAction( 'Générer une facture', `Attribuer un numéro de facture légal à la vente ${this.sale.code} ?` ) ) {
                return;
            }
            try {
                const result = await api( 'post', url( `/api/hdental/invoices/${this.sale.id}/register` ) );
                notifySuccess( result.message );
                await this.refreshSale();
            } catch ( error ) {
                notifyError( error );
            }
        },
        reuse() {
            window.location.href = url( `/dashboard/point-de-vente?reprendre=${this.sale.id}` );
        },
    },
};
</script>
