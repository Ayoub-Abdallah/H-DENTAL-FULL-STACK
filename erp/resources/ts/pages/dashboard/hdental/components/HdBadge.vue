<template>
    <span class="hd-badge" :class="descriptor.color">
        <span v-if="dot" class="hd-dot bg-current !w-1.5 !h-1.5"></span>
        {{ descriptor.label }}
    </span>
</template>
<script lang="ts">
import { quoteStatuses, deliveryStatuses, invoiceStatuses, purchaseStatuses, stockStatuses, saleStatuses, webOrderStatuses, conversationStatuses, status } from '../shared';

const maps = {
    quote: quoteStatuses,
    delivery: deliveryStatuses,
    invoice: invoiceStatuses,
    purchase: purchaseStatuses,
    stock: stockStatuses,
    sale: saleStatuses,
    webOrder: webOrderStatuses,
    conversation: conversationStatuses,
};

export default {
    name: 'hd-badge',
    props: {
        type: { type: String, default: 'invoice' },
        value: { type: String, default: '' },
        dot: { type: Boolean, default: false },
    },
    computed: {
        descriptor() {
            return status( maps[ this.type ] || {}, this.value );
        },
    },
};
</script>
