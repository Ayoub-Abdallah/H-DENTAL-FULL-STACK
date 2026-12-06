<template>
    <div>
        <hd-page-header title="Conversations" subtitle="Échanges de l'assistant avec les clients du site et de WhatsApp. Reprenez la main à tout moment.">
            <template #actions>
                <a :href="url( '/dashboard/assistant/statistiques' )" class="hd-btn"><i class="las la-chart-bar"></i> Demandes clients</a>
                <a v-if="props.canConfigure" :href="url( '/dashboard/assistant/reglages' )" class="hd-btn"><i class="las la-sliders-h"></i> Réglages</a>
            </template>
        </hd-page-header>

        <div class="hd-card overflow-hidden grid grid-cols-1 lg:grid-cols-[360px_minmax(0,1fr)] min-h-[620px] lg:h-[calc(100vh-210px)]">
            <!-- List -->
            <div class="flex flex-col min-h-0 border-r border-[#eef2fb]" :class="{ 'hidden lg:flex': current }">
                <div class="p-4 flex flex-col gap-3 border-b border-[#eef2fb]">
                    <div class="hd-segment w-full">
                        <button v-for="tab of tabs" :key="tab.value" type="button" class="flex-auto justify-center !px-2 !text-[12.5px]" :class="{ active: filter === tab.value }" @click="setFilter( tab.value )">{{ tab.label }}<span v-if="tab.count" class="hd-count">{{ tab.count }}</span></button>
                    </div>
                    <div class="flex gap-2">
                        <div class="hd-input-group flex-auto">
                            <i class="las la-search"></i>
                            <input v-model="search" class="hd-input sm w-full" type="search" placeholder="Nom, téléphone, message…" aria-label="Rechercher" @input="debouncedLoad" />
                        </div>
                        <hd-select v-model="channel" :options="channelOptions" size="sm" :block="false" min-width="120px" aria-label="Canal" @change="loadList"></hd-select>
                        <button v-if="props.canConfigure" type="button" class="hd-btn icon sm" :class="{ primary: selecting }" title="Sélectionner pour supprimer" aria-label="Sélectionner pour supprimer" @click="toggleSelecting"><i class="las la-tasks"></i></button>
                    </div>
                    <div v-if="selecting" class="flex items-center gap-2 rounded-xl bg-[#fff4f2] px-3 py-2">
                        <span class="text-[12.5px] font-semibold hd-navy flex-auto">{{ selected.length }} sélectionnée(s)</span>
                        <button type="button" class="hd-btn xs ghost" @click="selected = selected.length === conversations.length ? [] : conversations.map( c => c.id )">{{ selected.length === conversations.length ? 'Aucune' : 'Toutes' }}</button>
                        <button type="button" class="hd-btn xs danger" :disabled="! selected.length || busy" @click="deleteSelected"><i class="las la-trash"></i> Supprimer</button>
                    </div>
                </div>
                <div class="flex-auto overflow-y-auto hd-scroll min-h-0">
                    <div v-if="! listLoaded" class="p-4 flex flex-col gap-3"><div v-for="n in 6" :key="n" class="hd-skeleton h-14"></div></div>
                    <div v-else-if="conversations.length === 0" class="hd-empty !py-16">
                        <i class="las la-comments"></i>
                        <span class="hd-empty-title">Aucune conversation</span>
                        <span>Les échanges du site et de WhatsApp apparaîtront ici.</span>
                    </div>
                    <button v-for="item of conversations" :key="item.id" type="button" class="w-full text-left px-4 py-3 flex gap-3 border-b border-[#f1f4fb] hover:bg-[#f8faff] transition" :class="{ '!bg-[#eef4ff]': ( current && current.id === item.id ) || selected.includes( item.id ) }" @click="selecting ? toggleSelected( item.id ) : open( item.id )">
                        <span v-if="selecting" class="flex items-center shrink-0"><input type="checkbox" class="w-4 h-4 accent-[#0f5ffd] pointer-events-none" :checked="selected.includes( item.id )" :aria-label="'Sélectionner ' + ( item.contact_name || 'Visiteur' )" /></span>
                        <span class="relative h-10 w-10 rounded-full flex items-center justify-center text-[12px] font-bold shrink-0" :class="item.channel === 'whatsapp' ? 'bg-[#e7f8ee] text-[#1faa59]' : 'bg-[#eaf2ff] text-[#0b6bff]'">
                            {{ initials( item.contact_name || 'Visiteur' ) }}
                            <i class="absolute -bottom-0.5 -right-0.5 h-4.5 w-4.5 rounded-full bg-white flex items-center justify-center text-[12px]" :class="channelIcon( item.channel )"></i>
                        </span>
                        <span class="min-w-0 flex-auto">
                            <span class="flex items-center gap-2">
                                <span class="text-[13.5px] font-semibold hd-navy truncate flex-auto">{{ item.contact_name || 'Visiteur du site' }}</span>
                                <span class="text-[11.5px] hd-muted shrink-0">{{ relativeTime( item.last_message_at ) }}</span>
                            </span>
                            <span class="block text-[12.5px] hd-muted truncate mt-0.5">{{ item.last_message || '…' }}</span>
                            <span class="flex items-center gap-1.5 mt-1.5">
                                <span v-if="item.needs_attention" class="hd-badge sm orange"><i class="las la-bell"></i>À traiter</span>
                                <hd-badge type="conversation" :value="item.status"></hd-badge>
                            </span>
                        </span>
                    </button>
                    <div v-if="meta && meta.last_page > page" class="p-3"><button type="button" class="hd-btn sm w-full justify-center" @click="more">Afficher plus</button></div>
                </div>
            </div>

            <!-- Conversation -->
            <div class="flex flex-col min-h-0" :class="{ 'hidden lg:flex': ! current }">
                <div v-if="! current" class="flex-auto flex items-center justify-center">
                    <div class="hd-empty">
                        <i class="las la-comment-dots"></i>
                        <span class="hd-empty-title">Sélectionnez une conversation</span>
                        <span>Les conversations « À traiter » attendent une réponse d'un conseiller.</span>
                    </div>
                </div>
                <template v-else>
                    <div class="px-5 py-3.5 border-b border-[#eef2fb] flex items-center gap-3 flex-wrap">
                        <button type="button" class="hd-btn icon sm ghost lg:hidden" aria-label="Retour" @click="current = null"><i class="las la-arrow-left"></i></button>
                        <div class="min-w-0 flex-auto">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-[16px] font-bold hd-navy truncate">{{ current.contact_name || 'Visiteur du site' }}</h3>
                                <span class="hd-badge sm" :class="channelOf( current.channel ).color"><i :class="channelIcon( current.channel )"></i>{{ channelOf( current.channel ).label }}</span>
                                <hd-badge type="conversation" :value="current.status"></hd-badge>
                            </div>
                            <div class="text-[12.5px] hd-muted mt-0.5 truncate">
                                <template v-if="current.contact_phone">{{ current.contact_phone }} · </template>{{ current.messages_count }} messages · depuis le {{ date( current.created_at, true ) }}
                                <template v-if="current.page_url"> · <a :href="current.page_url" target="_blank" rel="noopener" class="hd-link">page d'origine</a></template>
                            </div>
                        </div>
                        <div v-if="props.canReply" class="flex items-center gap-2 flex-wrap">
                            <button v-if="current.status !== 'human'" type="button" class="hd-btn sm" :disabled="busy" @click="setStatus( 'human' )"><i class="las la-hand-paper"></i> Reprendre la main</button>
                            <button v-else type="button" class="hd-btn sm" :disabled="busy" @click="setStatus( 'bot' )"><i class="las la-robot"></i> Rendre à l'assistant</button>
                            <button v-if="current.status !== 'closed'" type="button" class="hd-btn sm ghost" :disabled="busy" @click="setStatus( 'closed' )"><i class="las la-check"></i> Clôturer</button>
                        </div>
                        <button v-if="props.canConfigure" type="button" class="hd-btn icon sm ghost danger" :disabled="busy" title="Supprimer la conversation" aria-label="Supprimer la conversation" @click="deleteCurrent"><i class="las la-trash"></i></button>
                    </div>

                    <div v-if="current.meta && current.meta.handoff_reason" class="mx-5 mt-4 rounded-xl border border-[#fde2c4] bg-[#fff8f0] px-4 py-2.5 text-[13px] text-[#9a4a00]">
                        <i class="las la-hand-paper"></i> <b>Transfert demandé :</b> {{ current.meta.handoff_reason }}
                    </div>
                    <div v-if="current.orders && current.orders.length" class="mx-5 mt-3 flex flex-wrap gap-2">
                        <a v-for="order of current.orders" :key="order.id" :href="url( '/dashboard/boutique/commandes?commande=' + order.id )" class="hd-badge purple !py-1.5 !px-3"><i class="las la-shopping-bag"></i>Commande {{ order.number }} · {{ money( order.total ) }}</a>
                    </div>

                    <div ref="thread" class="flex-auto overflow-y-auto hd-scroll px-5 py-5 flex flex-col gap-4 min-h-0 bg-[#fcfdff]">
                        <hd-chat-message v-for="message of current.messages" :key="message.id" :message="message" :contact-name="current.contact_name || ''"></hd-chat-message>
                    </div>

                    <div v-if="props.canReply" class="border-t border-[#eef2fb] p-4">
                        <div v-if="! current.can_reply" class="text-[13px] text-[#9a4a00] bg-[#fff8f0] border border-[#fde2c4] rounded-xl px-3.5 py-2.5">
                            Plus de 24 h depuis le dernier message du client : WhatsApp n'autorise plus de réponse libre. Contactez-le par téléphone.
                        </div>
                        <template v-else>
                            <div class="flex items-end gap-2">
                                <textarea ref="composer" v-model="draft" rows="2" class="hd-textarea flex-auto !min-h-[48px] max-h-40" :placeholder="current.status === 'human' ? 'Votre réponse au client…' : 'Répondre prend la main : l\'assistant cessera de répondre.'" @keydown.enter.exact.prevent="send" aria-label="Réponse"></textarea>
                                <button type="button" class="hd-btn primary h-12" :disabled="sending || ! draft.trim()" @click="send"><i class="las la-paper-plane"></i><span class="hidden sm:inline">Envoyer</span></button>
                            </div>
                            <p class="hd-help mt-1.5">Entrée pour envoyer · Maj + Entrée pour aller à la ligne<template v-if="current.channel === 'whatsapp'"> · envoyé sur WhatsApp</template></p>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdBadge from './components/HdBadge.vue';
import HdSelect from './components/HdSelect.vue';
import HdChatMessage from './components/HdChatMessage.vue';
import { api, url, money, date, relativeTime, initials, debounce, notifyError, notifySuccess, confirmAction, chatChannels } from './shared';

export default {
    name: 'hd-assistant-inbox',
    components: { HdPageHeader, HdBadge, HdSelect, HdChatMessage },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return {
            conversations: [] as any[],
            counts: {} as Record<string, number>,
            meta: null as any,
            page: 1,
            listLoaded: false,
            filter: 'attention',
            channel: '',
            search: '',
            current: null as any,
            draft: '',
            sending: false,
            busy: false,
            selecting: false,
            selected: [] as number[],
            timer: 0 as any,
        };
    },
    computed: {
        tabs() {
            return [
                { value: 'attention', label: 'À traiter', count: this.counts.attention },
                { value: 'human', label: 'Équipe', count: this.counts.human },
                { value: 'bot', label: 'Assistant' },
                { value: '', label: 'Toutes' },
            ];
        },
        channelOptions() {
            return [ { value: '', label: 'Tous canaux' }, { value: 'web', label: 'Site web' }, { value: 'whatsapp', label: 'WhatsApp' } ];
        },
    },
    created() {
        this.debouncedLoad = debounce( () => this.loadList(), 300 );
    },
    async mounted() {
        await this.loadList();
        if ( this.counts.attention === 0 && this.filter === 'attention' && ! this.props.openId ) {
            this.filter = '';
            await this.loadList();
        }
        if ( this.props.openId ) {
            this.filter = '';
            await this.loadList();
            this.open( this.props.openId );
        }
        this.timer = setInterval( () => this.poll(), 8000 );
    },
    unmounted() {
        clearInterval( this.timer );
    },
    methods: {
        url, money, date, relativeTime, initials,
        debouncedLoad() {},
        channelOf( channel: string ) {
            return chatChannels[ channel ] || { label: channel, color: 'gray', icon: 'las la-comment' };
        },
        channelIcon( channel: string ) {
            return channel === 'whatsapp' ? 'lab la-whatsapp text-[#1faa59]' : 'las la-globe text-[#0b6bff]';
        },
        setFilter( value: string ) {
            this.filter = value;
            this.loadList();
        },
        query( page = 1 ) {
            const params = new URLSearchParams( { page: String( page ) } );
            if ( this.filter ) {
                params.set( 'status', this.filter );
            }
            if ( this.channel ) {
                params.set( 'channel', this.channel );
            }
            if ( this.search.trim() ) {
                params.set( 'search', this.search.trim() );
            }
            return params.toString();
        },
        async loadList() {
            try {
                const response = await api( 'get', url( `/api/hdental/assistant/conversations?${this.query( 1 )}` ) );
                this.conversations = response.data;
                this.meta = response.meta;
                this.counts = response.counts || {};
                this.page = 1;
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.listLoaded = true;
            }
        },
        async more() {
            const response = await api( 'get', url( `/api/hdental/assistant/conversations?${this.query( this.page + 1 )}` ) );
            this.conversations.push( ...response.data );
            this.meta = response.meta;
            this.page++;
        },
        async open( id: number ) {
            try {
                this.current = await api( 'get', url( `/api/hdental/assistant/conversations/${id}` ) );
                this.draft = '';
                this.scrollDown();
                if ( this.props.canReply && this.current.needs_attention && this.current.status !== 'human' ) {
                    await api( 'post', url( `/api/hdental/assistant/conversations/${id}` ), { needs_attention: false } );
                    this.current.needs_attention = false;
                    this.loadList();
                }
            } catch ( error ) {
                notifyError( error );
            }
        },
        scrollDown() {
            this.$nextTick( () => {
                const thread = this.$refs.thread as HTMLElement | undefined;
                if ( thread ) {
                    thread.scrollTop = thread.scrollHeight;
                }
            });
        },
        async poll() {
            if ( document.hidden ) {
                return;
            }
            await this.loadList();
            if ( this.current ) {
                const fresh = await api( 'get', url( `/api/hdental/assistant/conversations/${this.current.id}` ) );
                const grew = fresh.messages.length !== this.current.messages.length;
                this.current = { ...fresh };
                if ( grew ) {
                    this.scrollDown();
                }
            }
        },
        toggleSelecting() {
            this.selecting = ! this.selecting;
            this.selected = [];
        },
        toggleSelected( id: number ) {
            this.selected = this.selected.includes( id ) ? this.selected.filter( other => other !== id ) : [ ...this.selected, id ];
        },
        async deleteSelected() {
            if ( ! await confirmAction( 'Supprimer les conversations', `Supprimer ${this.selected.length} conversation(s) avec leurs messages, ici et sur la boutique ? Les commandes qu'elles ont créées restent. Action définitive.`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            this.busy = true;
            try {
                const result = await api( 'post', url( '/api/hdental/assistant/conversations/delete' ), { ids: this.selected } );
                notifySuccess( result.message );
                if ( this.current && this.selected.includes( this.current.id ) ) {
                    this.current = null;
                }
                this.selected = [];
                this.selecting = false;
                await this.loadList();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.busy = false;
            }
        },
        async deleteCurrent() {
            if ( ! await confirmAction( 'Supprimer la conversation', 'La conversation et ses messages sont supprimés ici et sur la boutique. Les commandes qu\'elle a créées restent. Action définitive.', { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            this.busy = true;
            try {
                const result = await api( 'delete', url( `/api/hdental/assistant/conversations/${this.current.id}` ) );
                notifySuccess( result.message );
                this.current = null;
                await this.loadList();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.busy = false;
            }
        },
        async setStatus( status: string ) {
            this.busy = true;
            try {
                const result = await api( 'post', url( `/api/hdental/assistant/conversations/${this.current.id}` ), { status } );
                notifySuccess( result.message );
                Object.assign( this.current, result.data );
                this.loadList();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.busy = false;
            }
        },
        async send() {
            const message = this.draft.trim();
            if ( ! message || this.sending ) {
                return;
            }
            this.sending = true;
            try {
                await api( 'post', url( `/api/hdental/assistant/conversations/${this.current.id}/reply` ), { message } );
                this.draft = '';
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.sending = false;
                await this.open( this.current.id );
                this.loadList();
            }
        },
    },
};
</script>
