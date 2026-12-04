<template>
    <div v-if="meta && meta.total > 0" class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-3.5 hd-divider text-[13px]">
        <span class="hd-muted">
            <b class="hd-navy font-semibold">{{ from }}–{{ to }}</b> sur {{ meta.total }} résultat{{ meta.total > 1 ? 's' : '' }}
        </span>
        <div v-if="meta.last_page > 1" class="flex items-center gap-1">
            <button type="button" class="hd-btn icon sm ghost" :disabled="meta.current_page <= 1" @click="$emit( 'change', meta.current_page - 1 )" aria-label="Page précédente">
                <i class="las la-angle-left"></i>
            </button>
            <template v-for="( page, index ) of pages" :key="index">
                <span v-if="page === '…'" class="px-1.5 hd-muted">…</span>
                <button v-else type="button" class="hd-btn icon sm" :class="page === meta.current_page ? 'primary' : 'ghost'" :aria-current="page === meta.current_page ? 'page' : undefined" @click="$emit( 'change', page )">{{ page }}</button>
            </template>
            <button type="button" class="hd-btn icon sm ghost" :disabled="meta.current_page >= meta.last_page" @click="$emit( 'change', meta.current_page + 1 )" aria-label="Page suivante">
                <i class="las la-angle-right"></i>
            </button>
        </div>
    </div>
</template>
<script lang="ts">
export default {
    name: 'hd-pagination',
    props: { meta: { type: Object, default: null } },
    emits: [ 'change' ],
    computed: {
        from() {
            return ( this.meta.current_page - 1 ) * this.meta.per_page + 1;
        },
        to() {
            return Math.min( this.meta.total, this.meta.current_page * this.meta.per_page );
        },
        pages() {
            const last = this.meta.last_page;
            const current = this.meta.current_page;
            const pages: any[] = [];
            for ( let page = 1; page <= last; page++ ) {
                if ( page === 1 || page === last || Math.abs( page - current ) <= 1 ) {
                    pages.push( page );
                } else if ( pages[ pages.length - 1 ] !== '…' ) {
                    pages.push( '…' );
                }
            }
            return pages;
        },
    },
};
</script>
