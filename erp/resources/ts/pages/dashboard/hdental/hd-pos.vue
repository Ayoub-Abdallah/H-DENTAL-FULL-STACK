<template>
    <div class="hd-pos">
        <!-- Catalogue -->
        <section class="hd-pos-catalog" aria-label="Catalogue">
            <div class="hd-card p-3 flex flex-col gap-3">
                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                    <div class="hd-input-group flex-auto basis-full sm:basis-auto">
                        <i class="las la-barcode !text-[22px] !text-[#0b6bff] !left-4"></i>
                        <input ref="search" v-model="search" @input="debouncedLoad" @keydown.enter.prevent="scan" class="hd-input lg !pl-12 !pr-20" placeholder="Rechercher ou scanner un code-barres…" aria-label="Rechercher un produit" autocomplete="off" />
                        <kbd class="hd-kbd absolute right-3">F2</kbd>
                    </div>
                    <button type="button" class="hd-btn lg shrink-0" @click="heldOpen = true; loadHeld()" title="Paniers en attente (F8 pour mettre en attente)">
                        <i class="las la-pause-circle"></i><span class="hidden md:inline">En attente</span>
                        <span v-if="heldCount > 0" class="hd-badge sm orange">{{ heldCount }}</span>
                    </button>
                    <a v-if="canReadSales" :href="url( '/dashboard/ventes' )" class="hd-btn lg icon shrink-0" title="Ventes du jour"><i class="las la-receipt"></i></a>
                    <button type="button" class="hd-btn lg icon shrink-0 hidden md:inline-flex" @click="toggleFullscreen" :title="fullscreen ? 'Quitter le plein écran' : 'Plein écran'"><i class="las" :class="fullscreen ? 'la-compress' : 'la-expand'"></i></button>
                </div>
                <div class="hd-chips">
                    <button type="button" class="hd-chip" :class="{ active: category === null }" @click="setCategory( null )">Tous les produits</button>
                    <button v-for="cat of categories" :key="cat.id" type="button" class="hd-chip" :class="{ active: category === cat.id }" @click="setCategory( cat.id )">
                        {{ cat.name }} <span class="hd-count">{{ cat.products_count }}</span>
                    </button>
                </div>
            </div>

            <div class="hd-pos-grid-wrap hd-scroll">
                <div v-if="loading && products.length === 0" class="hd-pos-grid">
                    <div v-for="n in 12" :key="n" class="hd-card p-3 flex flex-col gap-3"><div class="hd-skeleton h-20 !rounded-xl"></div><div class="hd-skeleton h-4 w-3/4"></div><div class="hd-skeleton h-4 w-1/2"></div></div>
                </div>
                <div v-else-if="products.length === 0" class="hd-card hd-empty">
                    <i class="las la-search"></i>
                    <span class="hd-empty-title">Aucun produit trouvé</span>
                    <span>Vérifiez la référence ou le code-barres{{ category ? ', ou choisissez « Tous les produits »' : '' }}.</span>
                </div>
                <div v-else class="hd-pos-grid" :class="{ 'opacity-60 pointer-events-none': loading }">
                    <button v-for="product of products" :key="product.product_id" type="button" @click="add( product )"
                        class="hd-pos-product" :class="{ 'is-in-cart': cartQuantity( product ) > 0, 'is-out': product.stock_management && product.stock <= 0 }"
                        :aria-label="'Ajouter ' + product.name">
                        <span v-if="cartQuantity( product ) > 0" class="hd-pos-product-qty">{{ number( cartQuantity( product ), 2 ) }}</span>
                        <div class="hd-pos-product-media">
                            <img v-if="product.thumbnail" :src="product.thumbnail" alt="" loading="lazy" />
                            <i v-else class="las" :class="icon( product )"></i>
                        </div>
                        <div class="min-w-0 flex-auto flex flex-col">
                            <span class="hd-pos-product-name">{{ product.name }}</span>
                            <span class="hd-pos-product-meta">{{ product.sku || '—' }}<template v-if="product.brand"> · {{ product.brand }}</template></span>
                        </div>
                        <div class="flex items-center justify-between gap-2 w-full">
                            <span class="hd-pos-product-price">{{ money( product.sale_price ) }}</span>
                            <span class="hd-badge sm" :class="stockTone( product )">{{ stockLabel( product ) }}</span>
                        </div>
                    </button>
                </div>
            </div>
        </section>

        <!-- Cart -->
        <section ref="cartPanel" class="hd-pos-cart hd-card" aria-label="Panier">
            <div class="hd-pos-cart-head">
                <div class="min-w-0">
                    <h2 class="hd-card-title"><i class="las la-shopping-cart"></i> Vente en cours</h2>
                    <p class="text-[12px] hd-muted mt-0.5 truncate">{{ heldId ? 'Panier repris · ' + heldLabel : now }}</p>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                    <button type="button" class="hd-btn sm ghost" :disabled="cart.length === 0" @click="hold" title="Mettre en attente (F8)"><i class="las la-pause"></i> Attente</button>
                    <button type="button" class="hd-btn sm icon ghost danger" :disabled="cart.length === 0" @click="clear" title="Vider le panier" aria-label="Vider le panier"><i class="las la-trash-alt"></i></button>
                </div>
            </div>

            <div class="px-4 pb-3 flex items-start gap-2">
                <div class="flex-auto min-w-0">
                    <hd-customer-picker ref="customerPicker" compact :key="pickerKey" v-model="customerId" :initial="customer" @selected="onCustomer" placeholder="Client comptoir — rechercher (F4)"></hd-customer-picker>
                </div>
                <button type="button" class="hd-btn icon shrink-0" @click="customerOpen = true" title="Nouveau client" aria-label="Nouveau client"><i class="las la-user-plus"></i></button>
            </div>

            <div class="hd-pos-lines hd-scroll">
                <div v-if="cart.length === 0" class="hd-empty !py-12">
                    <i class="las la-shopping-basket"></i>
                    <span class="hd-empty-title">Panier vide</span>
                    <span>Cliquez sur un produit ou scannez son code-barres.</span>
                </div>
                <div v-for="( line, index ) of cart" :key="lineKey( line )" class="hd-pos-line" :class="{ 'is-warning': stockShort( line ) }">
                    <div class="flex items-start gap-3">
                        <div class="min-w-0 flex-auto">
                            <div class="font-semibold text-[13.5px] hd-navy leading-snug">{{ line.name }}</div>
                            <div class="flex items-center flex-wrap gap-x-2 gap-y-1 mt-1 text-[12px] hd-muted">
                                <template v-if="line.units && line.units.length > 1">
                                    <select class="hd-pos-unit" :value="line.unit_quantity_id" @change="changeUnit( line, $event )" aria-label="Unité de vente">
                                        <option v-for="unit of line.units" :key="unit.unit_quantity_id" :value="unit.unit_quantity_id">{{ unit.unit_name }}</option>
                                    </select>
                                </template>
                                <span v-else>{{ line.unit_name }}</span>
                                <span>·</span>
                                <template v-if="canEditPrice && line.editingPrice">
                                    <input type="number" min="0" step="any" v-model.number="line.unit_price" class="hd-input sm !h-7 !w-24 text-right" @blur="line.editingPrice = false" @keydown.enter="line.editingPrice = false" aria-label="Prix unitaire" />
                                </template>
                                <button v-else type="button" class="hd-num" :class="canEditPrice ? 'hover:text-[#0f5ffd] underline decoration-dotted underline-offset-2' : 'cursor-default'" @click="canEditPrice && ( line.editingPrice = true )" :title="canEditPrice ? 'Modifier le prix' : ''">{{ money( line.unit_price ) }}</button>
                                <span v-if="line.unit_price !== line.catalog_price" class="hd-badge sm blue">prix modifié</span>
                                <span v-if="line.discount_percentage > 0" class="text-[#dc2626] font-semibold">−{{ number( line.discount_percentage, 2 ) }} %</span>
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="font-bold text-[14px] hd-navy hd-num">{{ money( lineTotal( line ) ) }}</div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 mt-2">
                        <div class="hd-stepper">
                            <button type="button" @click="step( line, -1 )" aria-label="Diminuer"><i class="las la-minus"></i></button>
                            <input type="number" min="0" step="any" v-model.number="line.quantity" @blur="normalize( line )" aria-label="Quantité" />
                            <button type="button" @click="step( line, 1 )" aria-label="Augmenter"><i class="las la-plus"></i></button>
                        </div>
                        <button type="button" class="hd-btn xs ghost" :class="{ '!text-[#0f5ffd]': line.showOptions }" @click="line.showOptions = ! line.showOptions"><i class="las la-percent"></i> Remise</button>
                        <span v-if="stockShort( line )" class="text-[11.5px] text-[#dc2626] font-semibold">Stock : {{ number( availableStock( line ), 2 ) }}</span>
                        <button type="button" class="ml-auto hd-btn icon xs ghost danger" @click="cart.splice( index, 1 )" aria-label="Retirer l'article"><i class="las la-times"></i></button>
                    </div>
                    <div v-if="line.showOptions" class="flex items-center gap-2 mt-2 text-[12.5px]">
                        <span class="hd-muted">Remise ligne</span>
                        <div class="hd-input-group w-28">
                            <input type="number" min="0" :max="maxDiscount" step="any" v-model.number="line.discount_percentage" class="hd-input sm text-right" aria-label="Remise ligne en pourcentage" />
                            <span class="hd-input-suffix">%</span>
                        </div>
                        <span class="hd-muted">max {{ maxDiscount }} %</span>
                    </div>
                </div>
            </div>

            <div class="hd-pos-cart-foot">
                <button v-if="! noteOpen && ! note" type="button" class="hd-link !text-[12.5px] mb-2" @click="noteOpen = true"><i class="las la-sticky-note"></i> Ajouter une note</button>
                <div v-else class="mb-3">
                    <input class="hd-input sm" v-model="note" placeholder="Note sur la vente (visible sur la fiche)" aria-label="Note" />
                </div>
                <div class="flex flex-col gap-1.5 text-[13.5px]">
                    <div class="flex justify-between"><span class="hd-muted">Sous-total · {{ itemsCount }} article{{ itemsCount > 1 ? 's' : '' }}</span><span class="font-semibold hd-num">{{ money( totals.subtotal ) }}</span></div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="hd-muted">Remise globale</span>
                        <div class="flex items-center gap-1.5">
                            <input type="number" min="0" step="any" v-model.number="discount.value" class="hd-input sm !w-20 text-right" aria-label="Remise globale" />
                            <div class="hd-segment !p-0.5">
                                <button type="button" class="!h-7 !px-2.5" :class="{ active: discount.type === 'percentage' }" @click="discount.type = 'percentage'">%</button>
                                <button type="button" class="!h-7 !px-2.5" :class="{ active: discount.type === 'flat' }" @click="discount.type = 'flat'">DA</button>
                            </div>
                        </div>
                    </div>
                    <div v-if="totals.discount > 0" class="flex justify-between text-[#dc2626]"><span>Remise appliquée</span><span class="hd-num">− {{ money( totals.discount ) }}</span></div>
                    <p v-if="discountExceeded" class="hd-error !mt-0">Remise supérieure au maximum autorisé ({{ maxDiscount }} %).</p>
                    <div v-if="tvaRate > 0" class="flex items-center justify-between gap-2">
                        <span class="hd-muted">TVA {{ tvaRate }} % en plus</span>
                        <div class="hd-segment !p-0.5">
                            <button type="button" class="!h-7 !px-2.5" :class="{ active: ! applyTva }" @click="applyTva = false">Sans</button>
                            <button type="button" class="!h-7 !px-2.5" :class="{ active: applyTva }" @click="applyTva = true">Avec</button>
                        </div>
                    </div>
                    <template v-if="applyTva && tvaRate > 0">
                        <div class="flex justify-between"><span class="hd-navy font-semibold">Total HT</span><span class="font-semibold hd-num">{{ money( totals.withoutTax ) }}</span></div>
                        <div class="flex justify-between"><span class="hd-muted">TVA {{ tvaRate }} %</span><span class="hd-num">+ {{ money( totals.tax ) }}</span></div>
                    </template>
                </div>
                <div class="flex items-end justify-between gap-3 mt-3 pt-3 hd-divider">
                    <span class="font-semibold hd-navy text-[15px]">{{ applyTva && tvaRate > 0 ? 'Total TTC à payer' : 'Total à payer' }}</span>
                    <span class="text-[28px] leading-none font-bold text-[#0b56f0] hd-num">{{ money( totals.total ) }}</span>
                </div>
                <button type="button" class="hd-btn primary xl w-full mt-3" :disabled="cart.length === 0 || discountExceeded" @click="openPayment">
                    <i class="las la-cash-register"></i> Encaisser <kbd class="hd-kbd !bg-white/20 !border-white/30 !text-white ml-1">F9</kbd>
                </button>
            </div>
        </section>

        <!-- Mobile summary bar -->
        <div v-if="cart.length" class="hd-pos-mobile-bar">
            <button type="button" class="hd-btn primary lg w-full" @click="scrollToCart"><i class="las la-shopping-cart"></i> Panier · {{ itemsCount }} · {{ money( totals.total ) }}</button>
        </div>

        <!-- Payment -->
        <hd-modal v-model="paymentOpen" title="Encaissement" :subtitle="customer ? 'Client : ' + customer.name : ''" size="lg" icon="la-cash-register" tone="blue">
            <div class="grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_260px] gap-5">
                <div class="flex flex-col gap-4">
                    <div>
                        <span class="hd-label">Ajouter un paiement</span>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <button v-for="type of paymentTypes" :key="type.identifier" type="button" @click="addPayment( type.identifier )"
                                class="rounded-xl border px-2 py-3 flex flex-col items-center gap-1 text-[12.5px] font-semibold transition border-[#dfe7fa] bg-white hd-navy hover:bg-[#f4f7ff] hover:border-[#c9d8fb] disabled:opacity-40"
                                :disabled="type.identifier === 'account-payment' && isWalkIn">
                                <i class="las text-[24px] text-[#0b6bff]" :class="paymentIcon( type.identifier )"></i>{{ shortLabel( type ) }}
                            </button>
                        </div>
                    </div>
                    <div class="flex flex-col gap-2">
                        <div v-for="( payment, index ) of payments" :key="index" class="rounded-xl border border-[#dfe7fa] bg-white p-3">
                            <div class="flex items-center gap-3">
                                <span class="hd-stat-icon hd-tone-blue !w-9 !h-9 !text-[18px] shrink-0"><i class="las" :class="paymentIcon( payment.identifier )"></i></span>
                                <span class="font-semibold text-[14px] min-w-0 flex-auto truncate">{{ labelOf( payment.identifier ) }}</span>
                                <div class="hd-input-group w-40">
                                    <input type="number" min="0" step="any" v-model.number="payment.value" class="hd-input text-right font-semibold" :ref="'pay' + index" aria-label="Montant" @keydown.enter.prevent="confirmSale" />
                                    <span class="hd-input-suffix">DA</span>
                                </div>
                                <button type="button" class="hd-btn icon sm ghost danger" @click="payments.splice( index, 1 )" aria-label="Retirer ce paiement"><i class="las la-times"></i></button>
                            </div>
                            <div v-if="payment.identifier === 'cash-payment'" class="flex flex-wrap gap-1.5 mt-2.5">
                                <button v-for="amount of quickAmounts( payment )" :key="amount.label" type="button" class="hd-btn xs soft" @click="payment.value = amount.value">{{ amount.label }}</button>
                            </div>
                            <div v-else-if="payment.identifier !== 'account-payment'" class="grid grid-cols-2 gap-2 mt-2.5">
                                <input class="hd-input sm" v-model="payment.reference" :placeholder="payment.identifier === 'cheque-payment' ? 'N° de chèque' : 'Référence du virement'" />
                                <input class="hd-input sm" v-model="payment.bank" placeholder="Banque" />
                            </div>
                        </div>
                        <p v-if="payments.length === 0" class="text-[13px] hd-muted">Aucun paiement : la vente sera enregistrée à crédit sur le compte du client.</p>
                    </div>
                    <label class="hd-check-row"><input type="checkbox" class="hd-check" v-model="withInvoice" /> Générer aussi une facture numérotée</label>
                    <label class="hd-check-row"><input type="checkbox" class="hd-check" v-model="autoPrint" /> Ouvrir le ticket après validation</label>
                </div>
                <div class="hd-panel flex flex-col gap-1 self-start">
                    <div class="text-[12px] hd-muted">Total à payer</div>
                    <div class="text-[30px] leading-tight font-bold hd-navy hd-num">{{ money( totals.total ) }}</div>
                    <div class="mt-3 flex flex-col">
                        <div class="hd-kv"><span>Reçu</span><span>{{ money( paidTotal ) }}</span></div>
                        <div v-if="changeDue > 0" class="hd-kv"><span>Monnaie à rendre</span><span class="!text-[#0e9f6e] !text-[17px]">{{ money( changeDue ) }}</span></div>
                        <div v-if="remaining > 0" class="hd-kv"><span>Reste (crédit)</span><span class="!text-[#e0590a]">{{ money( remaining ) }}</span></div>
                    </div>
                    <p v-if="remaining > 0 && isWalkIn" class="hd-error">Choisissez un client identifié pour une vente à crédit.</p>
                    <p v-if="excessNotCash" class="hd-error">Seules les espèces peuvent dépasser le total (monnaie rendue).</p>
                </div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="paymentOpen = false">Retour au panier</button>
                <button type="button" class="hd-btn primary lg" :disabled="saving || ! canConfirm" @click="confirmSale">
                    <hd-spinner v-if="saving" :size="18"></hd-spinner><i v-else class="las la-check-circle"></i> Valider la vente
                </button>
            </template>
        </hd-modal>

        <!-- Done -->
        <hd-modal v-model="doneOpen" title="Vente enregistrée" :subtitle="done ? 'Ticket ' + done.code + ( done.invoice_number ? ' · Facture ' + done.invoice_number : '' ) : ''" size="sm" @close="focusSearch">
            <div v-if="done" class="flex flex-col items-center text-center gap-2 py-3">
                <div class="h-16 w-16 rounded-full bg-[#e3f9ef] text-[#0e9f6e] flex items-center justify-center text-4xl"><i class="las la-check"></i></div>
                <div class="text-[28px] font-bold hd-navy hd-num">{{ money( done.total ) }}</div>
                <div class="text-[13.5px] hd-muted">Encaissé {{ money( done.paid ) }}</div>
                <div v-if="done.change > 0" class="rounded-2xl bg-[#e3f9ef] text-[#0b7a52] px-5 py-3 mt-1">
                    <div class="text-[12px] font-semibold uppercase tracking-wide">Monnaie à rendre</div>
                    <div class="text-[24px] font-bold hd-num">{{ money( done.change ) }}</div>
                </div>
                <div v-if="done.total - done.paid > 0.01" class="hd-badge orange mt-1">Reste dû {{ money( done.total - done.paid ) }}</div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/ticket/' + done.order_id )"><i class="las la-receipt"></i> Ticket</button>
                <button v-if="done && done.invoice_number" type="button" class="hd-btn" @click="openPdf( '/dashboard/documents/facture/' + done.order_id )"><i class="las la-file-pdf"></i> Facture</button>
                <button type="button" class="hd-btn primary" @click="doneOpen = false; focusSearch()"><i class="las la-plus"></i> Nouvelle vente</button>
            </template>
        </hd-modal>

        <!-- Quick customer -->
        <hd-modal v-model="customerOpen" title="Nouveau client" subtitle="Création rapide depuis le point de vente." size="sm" icon="la-user-plus">
            <div class="flex flex-col gap-3">
                <div><label class="hd-label" for="nc_name">Nom / raison sociale <span class="text-[#dc2626]">*</span></label><input id="nc_name" class="hd-input" v-model="newCustomer.name" placeholder="Dr. … / Cabinet … / Clinique …" @keydown.enter.prevent="createCustomer" /></div>
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="hd-label" for="nc_phone">Téléphone</label><input id="nc_phone" class="hd-input" v-model="newCustomer.phone" /></div>
                    <div><label class="hd-label" for="nc_city">Ville / wilaya</label><input id="nc_city" class="hd-input" v-model="newCustomer.city" /></div>
                </div>
                <div>
                    <label class="hd-label">Type de client</label>
                    <hd-select v-model="newCustomer.group_id" :options="groupOptions" placeholder="Choisir un type"></hd-select>
                </div>
            </div>
            <template #footer>
                <button type="button" class="hd-btn" @click="customerOpen = false">Annuler</button>
                <button type="button" class="hd-btn primary" @click="createCustomer"><i class="las la-user-plus"></i> Créer et sélectionner</button>
            </template>
        </hd-modal>

        <!-- Held carts -->
        <hd-drawer v-model="heldOpen" title="Paniers en attente" subtitle="Reprenez une vente mise de côté. Aucun stock n'est réservé.">
            <div v-if="heldLoading" class="flex justify-center py-10"><hd-spinner :size="26"></hd-spinner></div>
            <div v-else-if="held.length === 0" class="hd-empty"><i class="las la-pause-circle"></i><span class="hd-empty-title">Aucun panier en attente</span><span>Utilisez « Attente » (F8) pour mettre une vente de côté.</span></div>
            <div v-else class="flex flex-col gap-3">
                <div v-for="item of held" :key="item.id" class="rounded-2xl border border-[#e3eaf8] p-4 flex items-center gap-4 hover:border-[#c9d8fb] transition">
                    <span class="hd-stat-icon hd-tone-orange shrink-0"><i class="las la-shopping-basket"></i></span>
                    <div class="min-w-0 flex-auto">
                        <div class="font-semibold hd-navy truncate">{{ item.label }}</div>
                        <div class="text-[12.5px] hd-muted truncate">{{ item.customer_name || 'Client comptoir' }} · {{ item.items_count }} article{{ item.items_count > 1 ? 's' : '' }} · {{ item.author }} · {{ relativeTime( item.updated_at ) }}</div>
                    </div>
                    <span class="font-bold hd-num">{{ money( item.total ) }}</span>
                    <div class="flex gap-1">
                        <button type="button" class="hd-btn sm primary" @click="resume( item )">Reprendre</button>
                        <button type="button" class="hd-btn sm icon ghost danger" @click="removeHeld( item )" aria-label="Supprimer"><i class="las la-trash-alt"></i></button>
                    </div>
                </div>
            </div>
        </hd-drawer>
    </div>
</template>
<script lang="ts">
import HdSpinner from './components/HdSpinner.vue';
import HdModal from './components/HdModal.vue';
import HdDrawer from './components/HdDrawer.vue';
import HdSelect from './components/HdSelect.vue';
import HdCustomerPicker from './components/HdCustomerPicker.vue';
import { api, url, money, number, debounce, openPdf, notifyError, notifySuccess, confirmAction, promptAction, paymentIcon, relativeTime } from './shared';

const STORAGE_KEY = 'hd.pos.cart';

function storage( action: 'get' | 'set' | 'remove', value?: any ) {
    try {
        if ( action === 'get' ) {
            return JSON.parse( window.localStorage.getItem( STORAGE_KEY ) || 'null' );
        }
        if ( action === 'set' ) {
            window.localStorage.setItem( STORAGE_KEY, JSON.stringify( value ) );
        } else {
            window.localStorage.removeItem( STORAGE_KEY );
        }
    } catch ( e ) {
        return null;
    }
    return null;
}

export default {
    name: 'hd-pos',
    components: { HdSpinner, HdModal, HdDrawer, HdSelect, HdCustomerPicker },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            search: '',
            category: null as number | null,
            categories: [] as any[],
            products: [] as any[],
            paymentTypes: [] as any[],
            groups: [] as any[],
            loading: false,
            saving: false,
            cart: [] as any[],
            walkIn: null as any,
            customer: null as any,
            customerId: null as number | null,
            pickerKey: 0,
            maxDiscount: 100,
            canEditPrice: false,
            canReadSales: false,
            discount: { type: 'percentage', value: 0 },
            tvaRate: 0,
            tvaDefault: false,
            applyTva: false,
            note: '',
            noteOpen: false,
            payments: [] as any[],
            withInvoice: false,
            autoPrint: false,
            paymentOpen: false,
            customerOpen: false,
            newCustomer: { name: '', phone: '', group_id: null, city: '' },
            doneOpen: false,
            done: null as any,
            heldOpen: false,
            heldLoading: false,
            held: [] as any[],
            heldCount: 0,
            heldId: null as number | null,
            heldLabel: '',
            now: '',
            clock: null as any,
            fullscreen: false,
            restored: false,
        };
    },
    computed: {
        groupOptions() {
            return [ { value: null, label: '—' }, ...this.groups.map( group => ({ value: group.id, label: group.name }) ) ];
        },
        isWalkIn() {
            return ! this.customer || ( this.walkIn && this.customer.id === this.walkIn.id );
        },
        itemsCount() {
            return this.cart.reduce( ( sum, line ) => sum + Number( line.quantity || 0 ), 0 );
        },
        totals() {
            const subtotal = this.round( this.cart.reduce( ( sum, line ) => sum + this.lineTotal( line ), 0 ) );
            const value = Math.max( 0, Number( this.discount.value || 0 ) );
            const discountAmount = this.discount.type === 'flat' ? Math.min( subtotal, value ) : this.round( subtotal * Math.min( 100, value ) / 100 );
            const withoutTax = this.round( subtotal - discountAmount );
            const tax = this.applyTva && this.tvaRate > 0 ? this.round( withoutTax * this.tvaRate / 100 ) : 0;
            return { subtotal, discount: discountAmount, withoutTax, tax, total: this.round( withoutTax + tax ) };
        },
        gross() {
            return this.cart.reduce( ( sum, line ) => sum + Number( line.quantity || 0 ) * Number( line.catalog_price ?? line.unit_price ?? 0 ), 0 );
        },
        discountExceeded() {
            if ( this.gross <= 0 ) {
                return false;
            }
            const charged = this.cart.reduce( ( sum, line ) => sum + Number( line.quantity || 0 ) * Number( line.unit_price || 0 ), 0 );
            const effective = ( ( charged - this.totals.withoutTax ) / charged ) * 100;
            return charged > 0 && effective > this.maxDiscount + 0.01;
        },
        paidTotal() {
            return this.round( this.payments.reduce( ( sum, payment ) => sum + Math.max( 0, Number( payment.value || 0 ) ), 0 ) );
        },
        cashTotal() {
            return this.round( this.payments.filter( p => p.identifier === 'cash-payment' ).reduce( ( sum, payment ) => sum + Math.max( 0, Number( payment.value || 0 ) ), 0 ) );
        },
        changeDue() {
            return Math.max( 0, Math.min( this.cashTotal, this.round( this.paidTotal - this.totals.total ) ) );
        },
        remaining() {
            return Math.max( 0, this.round( this.totals.total - this.paidTotal ) );
        },
        excessNotCash() {
            return this.round( this.paidTotal - this.totals.total ) > this.cashTotal + 0.009;
        },
        canConfirm() {
            if ( this.cart.length === 0 || this.discountExceeded || this.excessNotCash ) {
                return false;
            }
            return ! ( this.remaining > 0 && this.isWalkIn );
        },
    },
    watch: {
        cart: { deep: true, handler() { this.persist(); } },
        discount: { deep: true, handler() { this.persist(); } },
        note() { this.persist(); },
        customerId() { this.persist(); },
    },
    created() {
        this.debouncedLoad = debounce( () => this.load(), 220 );
        try {
            this.autoPrint = window.localStorage.getItem( 'hd.pos.autoprint' ) === '1';
        } catch ( e ) {}
    },
    async mounted() {
        this.tick();
        this.clock = setInterval( this.tick, 30000 );
        document.addEventListener( 'keydown', this.shortcuts );
        document.addEventListener( 'fullscreenchange', this.onFullscreen );
        try {
            const boot = await api( 'get', url( '/api/hdental/pos/bootstrap' ) );
            this.categories = boot.categories;
            this.paymentTypes = boot.payment_types;
            this.groups = boot.customer_groups;
            this.walkIn = boot.walk_in;
            this.customer = boot.walk_in;
            this.maxDiscount = Number( boot.max_discount );
            this.canEditPrice = !! boot.can_edit_price;
            this.canReadSales = !! boot.can_read_sales;
            this.heldCount = Number( boot.held_count || 0 );
            this.tvaRate = Number( boot.tva_rate || 0 );
            this.tvaDefault = !! boot.tva_default;
            this.applyTva = this.tvaDefault;
        } catch ( error ) {
            notifyError( error );
        }
        if ( this.props.reorder ) {
            await this.loadSale( this.props.reorder );
        } else {
            this.restore();
        }
        this.restored = true;
        this.load();
        this.focusSearch();
    },
    unmounted() {
        clearInterval( this.clock );
        document.removeEventListener( 'keydown', this.shortcuts );
        document.removeEventListener( 'fullscreenchange', this.onFullscreen );
    },
    methods: {
        url, money, number, openPdf, paymentIcon, relativeTime,
        debouncedLoad() {},
        tick() {
            this.now = new Date().toLocaleString( 'fr-FR', { weekday: 'long', day: '2-digit', month: 'long', hour: '2-digit', minute: '2-digit' });
        },
        round( value: number ) {
            return Math.round( ( Number( value ) || 0 ) * 100 ) / 100;
        },
        lineKey( line ) {
            return `${line.product_id}-${line.unit_quantity_id}`;
        },
        lineTotal( line ) {
            const gross = Number( line.quantity || 0 ) * Number( line.unit_price || 0 );
            return this.round( gross - gross * Math.min( 100, Math.max( 0, Number( line.discount_percentage || 0 ) ) ) / 100 );
        },
        shortLabel( type ) {
            return type.identifier === 'account-payment' ? 'Compte client' : type.label.replace( ' bancaire', '' );
        },
        labelOf( identifier: string ) {
            const type = this.paymentTypes.find( t => t.identifier === identifier );
            return type ? this.shortLabel( type ) : identifier;
        },
        focusSearch() {
            this.$nextTick( () => ( this.$refs.search as HTMLInputElement )?.focus() );
        },
        shortcuts( event: KeyboardEvent ) {
            if ( document.querySelector( '.hd-modal-host' ) && ! [ 'F9' ].includes( event.key ) ) {
                return;
            }
            if ( event.key === 'F2' ) {
                event.preventDefault();
                this.focusSearch();
            } else if ( event.key === 'F4' ) {
                event.preventDefault();
                ( this.$refs.customerPicker as any )?.focus();
            } else if ( event.key === 'F8' ) {
                event.preventDefault();
                this.hold();
            } else if ( event.key === 'F9' ) {
                event.preventDefault();
                this.paymentOpen ? this.confirmSale() : this.openPayment();
            }
        },
        toggleFullscreen() {
            if ( document.fullscreenElement ) {
                document.exitFullscreen?.();
            } else {
                document.documentElement.requestFullscreen?.().catch( () => {} );
            }
        },
        onFullscreen() {
            this.fullscreen = !! document.fullscreenElement;
        },
        scrollToCart() {
            ( this.$refs.cartPanel as HTMLElement )?.scrollIntoView( { behavior: 'smooth', block: 'start' } );
        },
        persist() {
            if ( ! this.restored ) {
                return;
            }
            if ( this.cart.length === 0 ) {
                storage( 'remove' );
                return;
            }
            storage( 'set', { cart: this.cart, discount: this.discount, note: this.note, customer: this.isWalkIn ? null : this.customer, heldId: this.heldId, heldLabel: this.heldLabel } );
        },
        restore() {
            const saved = storage( 'get' );
            if ( saved && Array.isArray( saved.cart ) && saved.cart.length ) {
                this.applyState( saved );
                notifySuccess( 'Panier en cours restauré.' );
            }
        },
        applyState( state: any ) {
            this.cart = ( state.cart || [] ).map( line => ({ ...line, editingPrice: false, showOptions: Number( line.discount_percentage ) > 0 }) );
            this.discount = state.discount || { type: 'percentage', value: 0 };
            this.note = state.note || '';
            this.noteOpen = !! this.note;
            this.heldId = state.heldId || null;
            this.heldLabel = state.heldLabel || '';
            if ( state.customer ) {
                this.customer = state.customer;
                this.customerId = state.customer.id;
            } else {
                this.customer = this.walkIn;
                this.customerId = null;
            }
            this.pickerKey++;
        },
        async loadSale( id: number ) {
            try {
                const sale = await api( 'get', url( `/api/hdental/sales/${id}` ) );
                const lines = sale.lines.filter( line => line.product_id && line.quantity > 0 );
                const products = await Promise.all( lines.map( line => api( 'get', url( `/api/hdental/pos/products?search=${encodeURIComponent( line.name )}&limit=20` ) ).catch( () => [] ) ) );
                this.cart = lines.map( ( line, index ) => {
                    const product = ( products[ index ] as any[] ).find( p => p.product_id === line.product_id );
                    const unit = product?.units?.find( u => u.unit_quantity_id === line.unit_quantity_id ) || product?.units?.[ 0 ];
                    return {
                        ...( product || {} ),
                        product_id: line.product_id,
                        unit_quantity_id: unit?.unit_quantity_id ?? line.unit_quantity_id,
                        unit_id: unit?.unit_id ?? line.unit_id,
                        unit_name: unit?.unit_name ?? line.unit,
                        name: line.name,
                        stock: unit?.stock ?? 0,
                        units: product?.units || [],
                        quantity: line.quantity,
                        catalog_price: unit?.sale_price ?? line.unit_price,
                        unit_price: this.canEditPrice ? line.unit_price : ( unit?.sale_price ?? line.unit_price ),
                        discount_percentage: 0,
                        editingPrice: false,
                        showOptions: false,
                    };
                });
                if ( ! sale.customer.walk_in ) {
                    this.customer = { id: sale.customer.id, name: sale.customer.name, phone: sale.customer.phone };
                    this.customerId = sale.customer.id;
                    this.pickerKey++;
                }
                notifySuccess( `Articles de la vente ${sale.code} chargés dans le panier.` );
                window.history.replaceState( {}, '', url( '/dashboard/point-de-vente' ) );
            } catch ( error ) {
                notifyError( error );
            }
        },
        async load() {
            this.loading = true;
            try {
                const params = new URLSearchParams( { search: this.search, limit: '80' } );
                if ( this.category ) {
                    params.set( 'category_id', String( this.category ) );
                }
                this.products = await api( 'get', url( `/api/hdental/pos/products?${params}` ) );
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        setCategory( id: number | null ) {
            this.category = id;
            this.load();
        },
        async scan() {
            const term = this.search.trim();
            if ( ! term ) {
                return;
            }
            await this.load();
            const exact = this.products.find( p => p.barcode === term || p.sku === term );
            const target = exact || ( this.products.length === 1 ? this.products[ 0 ] : null );
            if ( target ) {
                this.add( target );
                this.search = '';
                this.load();
            } else if ( this.products.length === 0 ) {
                notifyError( { message: `Aucun produit pour « ${term} ».` } );
            }
        },
        cartQuantity( product ) {
            return this.cart.filter( line => line.product_id === product.product_id ).reduce( ( sum, line ) => sum + Number( line.quantity || 0 ), 0 );
        },
        availableStock( line ) {
            const unit = ( line.units || [] ).find( u => u.unit_quantity_id === line.unit_quantity_id );
            return unit ? unit.stock : line.stock;
        },
        stockShort( line ) {
            return line.stock_management && Number( line.quantity ) > this.availableStock( line );
        },
        add( product ) {
            const unit = product.units?.[ 0 ] || product;
            const line = this.cart.find( item => item.product_id === product.product_id && item.unit_quantity_id === unit.unit_quantity_id );
            const current = line ? Number( line.quantity ) : 0;
            if ( product.stock_management && unit.stock <= current ) {
                notifyError( { message: `Stock insuffisant pour « ${product.name} » (${number( unit.stock, 2 )} disponible).` } );
                return;
            }
            if ( line ) {
                line.quantity = current + 1;
                return;
            }
            this.cart.push( {
                ...product,
                unit_quantity_id: unit.unit_quantity_id,
                unit_id: unit.unit_id,
                unit_name: unit.unit_name,
                stock: unit.stock,
                quantity: 1,
                catalog_price: unit.sale_price,
                unit_price: unit.sale_price,
                discount_percentage: 0,
                editingPrice: false,
                showOptions: false,
            } );
        },
        changeUnit( line, event: Event ) {
            const id = Number( ( event.target as HTMLSelectElement ).value );
            const unit = line.units.find( u => u.unit_quantity_id === id );
            if ( ! unit ) {
                return;
            }
            if ( this.cart.some( item => item !== line && item.product_id === line.product_id && item.unit_quantity_id === id ) ) {
                notifyError( { message: 'Cette unité est déjà dans le panier.' } );
                ( event.target as HTMLSelectElement ).value = String( line.unit_quantity_id );
                return;
            }
            Object.assign( line, { unit_quantity_id: unit.unit_quantity_id, unit_id: unit.unit_id, unit_name: unit.unit_name, stock: unit.stock, catalog_price: unit.sale_price, unit_price: unit.sale_price } );
        },
        step( line, delta: number ) {
            const next = this.round( Number( line.quantity || 0 ) + delta );
            if ( next <= 0 ) {
                this.cart.splice( this.cart.indexOf( line ), 1 );
                return;
            }
            if ( delta > 0 && line.stock_management && next > this.availableStock( line ) ) {
                notifyError( { message: `Stock insuffisant (${number( this.availableStock( line ), 2 )} disponible).` } );
                return;
            }
            line.quantity = next;
        },
        normalize( line ) {
            const quantity = this.round( Number( line.quantity ) );
            if ( ! ( quantity > 0 ) ) {
                this.cart.splice( this.cart.indexOf( line ), 1 );
                return;
            }
            line.quantity = quantity;
        },
        onCustomer( customer ) {
            this.customer = customer || this.walkIn;
            if ( ! customer ) {
                this.customerId = null;
            }
        },
        async clear() {
            if ( await confirmAction( 'Vider le panier', 'Retirer tous les articles du panier en cours ?', { confirmLabel: 'Vider', tone: 'danger' } ) ) {
                this.reset();
            }
        },
        reset() {
            this.cart = [];
            this.discount = { type: 'percentage', value: 0 };
            this.applyTva = this.tvaDefault;
            this.note = '';
            this.noteOpen = false;
            this.payments = [];
            this.withInvoice = false;
            this.customer = this.walkIn;
            this.customerId = null;
            this.heldId = null;
            this.heldLabel = '';
            this.pickerKey++;
            storage( 'remove' );
        },
        stockLabel( product ) {
            if ( ! product.stock_management ) return 'Service';
            if ( product.stock <= 0 ) return 'Rupture';
            if ( product.stock <= product.low_quantity ) return `Faible · ${number( product.stock )}`;
            return `${number( product.stock )} en stock`;
        },
        stockTone( product ) {
            if ( ! product.stock_management ) return 'gray';
            if ( product.stock <= 0 ) return 'red';
            if ( product.stock <= product.low_quantity ) return 'orange';
            return 'green';
        },
        icon( product ) {
            const name = ( product.category || '' ).toLowerCase();
            if ( name.includes( 'instrument' ) ) return 'la-tools';
            if ( name.includes( 'hygi' ) ) return 'la-prescription-bottle';
            if ( name.includes( 'endo' ) ) return 'la-vial';
            if ( name.includes( 'empreinte' ) || name.includes( 'prothèse' ) ) return 'la-teeth';
            if ( name.includes( 'ortho' ) ) return 'la-teeth-open';
            if ( name.includes( 'prophy' ) ) return 'la-first-aid';
            if ( name.includes( 'anesth' ) ) return 'la-syringe';
            if ( name.includes( 'équipement' ) || name.includes( 'equipement' ) ) return 'la-lightbulb';
            if ( name.includes( 'consommable' ) ) return 'la-box-open';
            return 'la-tooth';
        },
        quickAmounts( payment ) {
            const others = this.round( this.paidTotal - Number( payment.value || 0 ) );
            const due = Math.max( 0, this.round( this.totals.total - others ) );
            const amounts = [ { label: 'Montant exact', value: due } ];
            [ 500, 1000, 2000, 5000 ].forEach( step => {
                const rounded = Math.ceil( due / step ) * step;
                if ( rounded > due && ! amounts.some( a => a.value === rounded ) ) {
                    amounts.push( { label: money( rounded ), value: rounded } );
                }
            });
            return amounts.slice( 0, 5 );
        },
        openPayment() {
            if ( this.cart.length === 0 ) {
                notifyError( { message: 'Le panier est vide : ajoutez au moins un produit.' } );
                return;
            }
            if ( this.discountExceeded ) {
                notifyError( { message: `Remise non autorisée : maximum ${this.maxDiscount} %.` } );
                return;
            }
            if ( this.payments.length === 0 ) {
                this.payments = [ { identifier: 'cash-payment', value: this.totals.total, reference: '', bank: '' } ];
            }
            this.paymentOpen = true;
            this.$nextTick( () => {
                const input = ( this.$refs.pay0 as HTMLInputElement[] | HTMLInputElement | undefined );
                ( Array.isArray( input ) ? input[ 0 ] : input )?.select?.();
            });
        },
        addPayment( identifier: string ) {
            const existing = this.payments.find( p => p.identifier === identifier );
            if ( existing ) {
                existing.value = this.round( Number( existing.value || 0 ) + this.remaining );
                return;
            }
            this.payments.push( { identifier, value: this.remaining, reference: '', bank: '' } );
            this.$nextTick( () => {
                const input = this.$refs[ 'pay' + ( this.payments.length - 1 ) ] as any;
                ( Array.isArray( input ) ? input[ 0 ] : input )?.select?.();
            });
        },
        async confirmSale() {
            if ( ! this.canConfirm || this.saving ) {
                return;
            }
            try {
                window.localStorage.setItem( 'hd.pos.autoprint', this.autoPrint ? '1' : '0' );
            } catch ( e ) {}
            this.saving = true;
            /**
             * The ticket tab is opened during the click so popup blockers allow it.
             */
            const ticketWindow = this.autoPrint ? window.open( '', '_blank' ) : null;
            try {
                const result = await api( 'post', url( '/api/hdental/pos/sale' ), {
                    customer_id: this.customerId || this.walkIn?.id,
                    discount_type: this.discount.type,
                    discount_value: this.discount.value,
                    with_invoice: this.withInvoice,
                    apply_tva: this.applyTva && this.tvaRate > 0,
                    note: this.note || null,
                    payments: this.payments.filter( p => Number( p.value ) > 0 ).map( p => ({ identifier: p.identifier, value: Number( p.value ), reference: p.reference || null, bank: p.bank || null }) ),
                    items: this.cart.map( line => ({
                        product_id: line.product_id,
                        unit_quantity_id: line.unit_quantity_id,
                        unit_id: line.unit_id,
                        name: line.name,
                        quantity: line.quantity,
                        unit_price: line.unit_price,
                        discount_percentage: line.discount_percentage || 0,
                    }) ),
                });
                if ( this.heldId ) {
                    api( 'delete', url( `/api/hdental/pos/held/${this.heldId}` ) ).then( r => this.heldCount = r.data.count ).catch( () => {} );
                }
                this.done = result.data;
                this.paymentOpen = false;
                this.doneOpen = true;
                if ( ticketWindow ) {
                    ticketWindow.location.href = url( '/dashboard/documents/ticket/' + result.data.order_id );
                }
                this.reset();
                this.load();
            } catch ( error ) {
                ticketWindow?.close();
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async createCustomer() {
            if ( ! this.newCustomer.name.trim() ) {
                notifyError( { message: 'Le nom du client est obligatoire.' } );
                return;
            }
            try {
                const result = await api( 'post', url( '/api/hdental/pos/customers' ), this.newCustomer );
                notifySuccess( result.message );
                this.customer = { ...result.data, group: null };
                this.customerId = result.data.id;
                this.pickerKey++;
                this.customerOpen = false;
                this.newCustomer = { name: '', phone: '', group_id: null, city: '' };
            } catch ( error ) {
                notifyError( error );
            }
        },
        async hold() {
            if ( this.cart.length === 0 ) {
                return;
            }
            const label = await promptAction( 'Mettre en attente', 'Le panier est sauvegardé et pourra être repris depuis n\'importe quel poste.', { label: 'Nom du panier', placeholder: this.isWalkIn ? 'Ex. Client au comptoir, commande téléphone…' : this.customer.name, value: this.heldLabel || ( this.isWalkIn ? '' : this.customer.name ) }, { confirmLabel: 'Mettre en attente' } );
            if ( label === null ) {
                return;
            }
            try {
                const result = await api( 'post', url( '/api/hdental/pos/held' ), {
                    id: this.heldId,
                    label,
                    customer_id: this.isWalkIn ? null : this.customer.id,
                    customer_name: this.isWalkIn ? null : this.customer.name,
                    total: this.totals.total,
                    payload: { cart: this.cart, discount: this.discount, note: this.note, customer: this.isWalkIn ? null : this.customer },
                });
                this.heldCount = result.data.count;
                notifySuccess( result.message );
                this.reset();
                this.focusSearch();
            } catch ( error ) {
                notifyError( error );
            }
        },
        async loadHeld() {
            this.heldLoading = true;
            try {
                this.held = await api( 'get', url( '/api/hdental/pos/held' ) );
                this.heldCount = this.held.length;
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.heldLoading = false;
            }
        },
        async resume( item ) {
            if ( this.cart.length && ! await confirmAction( 'Remplacer le panier', 'Le panier en cours sera remplacé. Mettez-le d\'abord en attente si vous voulez le garder.', { confirmLabel: 'Remplacer' } ) ) {
                return;
            }
            this.applyState( { ...item.payload, heldId: item.id, heldLabel: item.label } );
            this.heldOpen = false;
            notifySuccess( `Panier « ${item.label} » repris.` );
            this.focusSearch();
        },
        async removeHeld( item ) {
            if ( ! await confirmAction( 'Supprimer le panier', `Supprimer définitivement « ${item.label} » ?`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'delete', url( `/api/hdental/pos/held/${item.id}` ) );
                this.heldCount = result.data.count;
                if ( this.heldId === item.id ) {
                    this.heldId = null;
                    this.heldLabel = '';
                }
                this.loadHeld();
            } catch ( error ) {
                notifyError( error );
            }
        },
    },
};
</script>
