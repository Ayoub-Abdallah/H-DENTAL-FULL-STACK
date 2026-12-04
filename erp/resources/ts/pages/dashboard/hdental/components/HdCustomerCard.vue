<template>
    <div class="hd-card p-6">
        <div class="text-[12px] uppercase tracking-wider font-semibold hd-muted mb-3">{{ label }}</div>
        <div class="flex items-center gap-3">
            <span class="h-12 w-12 rounded-full flex items-center justify-center font-semibold text-white bg-gradient-to-br from-[#1a6dff] to-[#0b4de1] shrink-0">{{ initials }}</span>
            <div class="min-w-0">
                <a v-if="customer && customer.id" :href="profileUrl" class="font-bold hd-navy text-[16px] hover:underline truncate block">{{ customer.name }}</a>
                <div v-if="customer && customer.phone" class="text-sm hd-muted"><i class="las la-phone"></i> {{ customer.phone }}</div>
                <div v-if="customer && customer.email" class="text-sm hd-muted truncate"><i class="las la-envelope"></i> {{ customer.email }}</div>
            </div>
        </div>
        <slot></slot>
    </div>
</template>
<script lang="ts">
import { url } from '../shared';

export default {
    name: 'hd-customer-card',
    props: {
        customer: { type: Object, default: null },
        label: { type: String, default: 'Client' },
    },
    computed: {
        initials() {
            return ( this.customer?.name || '?' ).split( ' ' ).filter( Boolean ).slice( 0, 2 ).map( p => p[ 0 ] ).join( '' ).toUpperCase();
        },
        profileUrl() {
            return url( `/dashboard/clients/${this.customer.id}` );
        },
    },
};
</script>
