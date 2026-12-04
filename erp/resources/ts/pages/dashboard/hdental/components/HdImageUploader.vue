<template>
    <div class="flex flex-col gap-3" @paste="onPaste">
        <div v-if="images.length" class="grid grid-cols-3 sm:grid-cols-4 gap-3">
            <div v-for="( image, index ) of images" :key="image.url + index" class="group relative aspect-square rounded-2xl overflow-hidden border bg-[#f6f9ff]" :class="image.featured ? 'border-[#0f5ffd] ring-2 ring-[#0f5ffd]/20' : 'border-[#e3eaf8]'">
                <img :src="image.url" alt="" class="h-full w-full object-cover" />
                <span v-if="image.featured" class="absolute left-1.5 top-1.5 h-6 w-6 rounded-full bg-white/95 text-[#0f5ffd] shadow-sm flex items-center justify-center text-[13px]" title="Image principale"><i class="las la-star"></i></span>
                <div class="absolute inset-x-0 bottom-0 p-2 flex justify-end gap-1 bg-gradient-to-t from-black/45 to-transparent opacity-100 sm:opacity-0 group-hover:opacity-100 focus-within:opacity-100 transition">
                    <button v-if="! image.featured" type="button" class="hd-btn icon xs !bg-white/95" title="Définir comme image principale" @click="feature( index )"><i class="las la-star"></i></button>
                    <button type="button" class="hd-btn icon xs danger !bg-white/95" title="Retirer l'image" @click="remove( index )"><i class="las la-trash-alt"></i></button>
                </div>
            </div>
            <div v-for="item of uploading" :key="item.id" class="aspect-square rounded-2xl border border-[#e3eaf8] bg-[#f6f9ff] flex flex-col items-center justify-center gap-2 overflow-hidden relative">
                <img v-if="item.preview" :src="item.preview" alt="" class="absolute inset-0 h-full w-full object-cover opacity-40" />
                <hd-spinner :size="24" class="relative"></hd-spinner>
                <span class="relative text-[11.5px] font-semibold hd-navy">Envoi…</span>
            </div>
        </div>
        <div
            v-if="images.length + uploading.length < max"
            class="hd-dropzone"
            :class="{ 'is-over': dragging }"
            role="button"
            tabindex="0"
            @click="browse"
            @keydown.enter.prevent="browse"
            @keydown.space.prevent="browse"
            @dragenter.prevent="dragging = true"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop">
            <span class="hd-stat-icon hd-tone-blue !w-11 !h-11 !text-[22px]"><i class="las la-cloud-upload-alt"></i></span>
            <span class="text-[14px] font-semibold hd-navy">Glissez vos photos ici ou <span class="text-[#0f5ffd]">parcourez</span></span>
            <span class="text-[12px] hd-muted">JPG, PNG ou WebP · 5 Mo max · vous pouvez aussi coller une image (Ctrl+V)</span>
            <input ref="file" type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple class="hidden" @change="onSelect" />
        </div>
    </div>
</template>
<script lang="ts">
import HdSpinner from './HdSpinner.vue';
import { api, url, notifyError } from '../shared';

let uid = 0;

export default {
    name: 'hd-image-uploader',
    components: { HdSpinner },
    props: {
        modelValue: { type: Array as () => any[], default: () => [] },
        max: { type: Number, default: 8 },
        endpoint: { type: String, default: '/api/hdental/products/upload' },
    },
    emits: [ 'update:modelValue' ],
    data() {
        return { dragging: false, uploading: [] as any[] };
    },
    computed: {
        images() {
            return this.modelValue || [];
        },
    },
    methods: {
        browse() {
            ( this.$refs.file as HTMLInputElement )?.click();
        },
        onSelect( event: Event ) {
            const input = event.target as HTMLInputElement;
            this.handle( Array.from( input.files || [] ) );
            input.value = '';
        },
        onDrop( event: DragEvent ) {
            this.dragging = false;
            this.handle( Array.from( event.dataTransfer?.files || [] ) );
        },
        onPaste( event: ClipboardEvent ) {
            const files = Array.from( event.clipboardData?.files || [] ).filter( file => file.type.startsWith( 'image/' ) );
            if ( files.length ) {
                event.preventDefault();
                this.handle( files );
            }
        },
        emit( images: any[] ) {
            if ( images.length && ! images.some( image => image.featured ) ) {
                images[ 0 ] = { ...images[ 0 ], featured: true };
            }
            this.$emit( 'update:modelValue', images );
        },
        feature( index: number ) {
            this.emit( this.images.map( ( image, i ) => ({ ...image, featured: i === index }) ) );
        },
        remove( index: number ) {
            this.emit( this.images.filter( ( _, i ) => i !== index ) );
        },
        async handle( files: File[] ) {
            const room = this.max - this.images.length - this.uploading.length;
            const accepted = files.filter( file => /^image\/(jpeg|png|webp|gif)$/.test( file.type ) );
            if ( accepted.length < files.length ) {
                notifyError( { message: 'Certains fichiers ont été ignorés : seules les images JPG, PNG, WebP ou GIF sont acceptées.' } );
            }
            for ( const file of accepted.slice( 0, Math.max( 0, room ) ) ) {
                if ( file.size > 5 * 1024 * 1024 ) {
                    notifyError( { message: `« ${file.name} » dépasse 5 Mo.` } );
                    continue;
                }
                const item = { id: ++uid, preview: URL.createObjectURL( file ) };
                this.uploading.push( item );
                try {
                    const form = new FormData();
                    form.append( 'file', file );
                    const result = await api( 'post', url( this.endpoint ), form );
                    this.emit( [ ...this.images, { url: result.data.url, featured: false } ] );
                } catch ( error ) {
                    notifyError( error, `Impossible d'envoyer « ${file.name} ».` );
                } finally {
                    URL.revokeObjectURL( item.preview );
                    this.uploading = this.uploading.filter( entry => entry.id !== item.id );
                }
            }
        },
    },
};
</script>
