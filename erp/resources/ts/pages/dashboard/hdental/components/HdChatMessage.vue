<template>
    <div class="flex gap-2.5" :class="isCustomer ? 'justify-start' : 'justify-end'">
        <span v-if="isCustomer" class="h-8 w-8 rounded-full bg-[#eef1f8] text-[#56618a] flex items-center justify-center text-[11px] font-bold shrink-0 mt-0.5">{{ customerInitials }}</span>
        <div class="min-w-0 max-w-[82%] flex flex-col" :class="isCustomer ? 'items-start' : 'items-end'">
            <div class="rounded-2xl px-3.5 py-2.5 text-[13.5px] leading-relaxed break-words"
                :class="bubbleClass" v-html="html"></div>
            <div v-if="message.products && message.products.length" class="flex gap-2 mt-2 max-w-full overflow-x-auto hd-scroll pb-1">
                <component :is="product.url ? 'a' : 'div'" v-for="product of message.products" :key="product.id || product.reference" :href="product.url || undefined" target="_blank" rel="noopener"
                    class="w-[168px] shrink-0 rounded-xl border border-[#e6ecfa] bg-white p-2.5 flex flex-col gap-1.5" :class="{ 'hover:border-[#bcd0ff]': product.url }">
                    <span class="h-20 rounded-lg bg-[#f5f7fd] flex items-center justify-center overflow-hidden">
                        <img v-if="product.image" :src="product.image" alt="" class="max-h-full max-w-full object-contain" />
                        <i v-else class="las la-tooth text-[26px] text-[#b6c2dd]"></i>
                    </span>
                    <span class="text-[12.5px] font-semibold hd-navy leading-snug line-clamp-2">{{ product.name }}</span>
                    <span class="flex items-center justify-between gap-2 text-[12px]">
                        <span v-if="product.price !== null && product.price !== undefined" class="font-semibold">{{ money( product.price ) }}</span>
                        <span :class="availabilityClass( product.status )">{{ product.availability }}</span>
                    </span>
                </component>
            </div>
            <div class="flex items-center gap-1.5 mt-1 text-[11.5px] hd-muted flex-wrap" :class="isCustomer ? '' : 'justify-end'">
                <span v-if="message.role === 'agent'"><i class="las la-user-tie"></i> {{ message.author || 'Conseiller' }}</span>
                <span v-else-if="message.role === 'assistant'"><i class="las la-robot"></i> Assistant</span>
                <span>{{ time( message.created_at ) }}</span>
                <span v-if="message.offline" class="hd-badge sm gray" title="Réponse sans IA (clé API absente)">Mode simplifié</span>
                <span v-if="message.tools && message.tools.length && showMeta" class="hd-badge sm sky" :title="message.tools.join( ', ' )"><i class="las la-tools"></i>{{ message.tools.length }}</span>
                <span v-if="showMeta && message.latency_ms" :title="message.tokens + ' jetons'">{{ ( message.latency_ms / 1000 ).toFixed( 1 ) }} s</span>
                <span v-if="message.delivery_status === 'read'" class="text-[#0b6bff]" title="Lu"><i class="las la-check-double"></i></span>
                <span v-else-if="message.delivery_status === 'delivered'" title="Distribué"><i class="las la-check-double"></i></span>
                <span v-else-if="message.delivery_status === 'sent'" title="Envoyé"><i class="las la-check"></i></span>
                <span v-else-if="message.delivery_status === 'failed'" class="text-[#dc2626]" :title="message.error || ''"><i class="las la-exclamation-circle"></i> Non envoyé</span>
            </div>
            <div v-if="message.error && showMeta" class="text-[11.5px] text-[#b42318] mt-0.5 max-w-full">{{ message.error }}</div>
        </div>
        <span v-if="! isCustomer" class="h-8 w-8 rounded-full flex items-center justify-center text-[15px] shrink-0 mt-0.5" :class="message.role === 'agent' ? 'bg-[#f1ecff] text-[#6d4cff]' : 'bg-[#eaf2ff] text-[#0b6bff]'"><i class="las" :class="message.role === 'agent' ? 'la-user-tie' : 'la-robot'"></i></span>
    </div>
</template>
<script lang="ts">
import { money, time, initials, renderChat } from '../shared';

export default {
    name: 'hd-chat-message',
    props: {
        message: { type: Object, required: true },
        contactName: { type: String, default: '' },
        showMeta: { type: Boolean, default: true },
    },
    computed: {
        isCustomer() {
            return this.message.role === 'user';
        },
        customerInitials() {
            return this.contactName ? initials( this.contactName ) : 'CL';
        },
        bubbleClass() {
            if ( this.isCustomer ) {
                return 'bg-[#f1f4fb] text-[#1d2554] rounded-tl-md';
            }
            return this.message.role === 'agent'
                ? 'bg-[#6d4cff] text-white rounded-tr-md [&_a]:text-white [&_a]:underline'
                : 'bg-[#0f5ffd] text-white rounded-tr-md [&_a]:text-white [&_a]:underline';
        },
        html() {
            return renderChat( this.message.content );
        },
    },
    methods: {
        money, time,
        availabilityClass( status: string ) {
            return status === 'out' ? 'text-[#dc2626]' : ( status === 'ok' ? 'text-[#0e9f6e]' : 'text-[#e0590a]' );
        },
    },
};
</script>
