<template>
    <div>
        <hd-page-header title="Base de connaissances" subtitle="Ce que l'assistant sait de vos conditions : livraison, paiement, retours, factures, conseils… Il s'appuie dessus en plus du catalogue en temps réel." :breadcrumb="[ { label: 'Assistant IA', url: url( '/dashboard/assistant' ) }, { label: 'Base de connaissances' } ]">
            <template #actions>
                <button type="button" class="hd-btn" :disabled="importing" @click="importStarter"><i class="las la-magic"></i> Articles modèles</button>
                <button type="button" class="hd-btn primary" @click="edit( null )"><i class="las la-plus"></i> Nouvel article</button>
            </template>
        </hd-page-header>

        <div class="flex flex-wrap items-center gap-3 mb-5">
            <div class="hd-input-group w-full sm:w-80">
                <i class="las la-search"></i>
                <input v-model="search" class="hd-input w-full" type="search" placeholder="Rechercher dans les articles…" aria-label="Rechercher" />
            </div>
            <div class="hd-chips">
                <button type="button" class="hd-chip" :class="{ active: category === '' }" @click="category = ''">Tous <span class="hd-count">{{ articles.length }}</span></button>
                <button v-for="item of categories" :key="item" type="button" class="hd-chip" :class="{ active: category === item }" @click="category = item">{{ item }}</button>
            </div>
        </div>

        <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4"><div v-for="n in 6" :key="n" class="hd-skeleton h-40 rounded-2xl"></div></div>
        <div v-else-if="! articles.length" class="hd-card p-10 text-center">
            <span class="hd-stat-icon hd-tone-blue mx-auto !w-14 !h-14 !text-[26px]"><i class="las la-book-open"></i></span>
            <p class="font-semibold hd-navy text-[16px] mt-4">La base de connaissances est vide</p>
            <p class="text-[13.5px] hd-muted mt-1 max-w-lg mx-auto">Commencez avec les articles modèles (livraison, paiement, retours…) puis adaptez-les à vos conditions réelles.</p>
            <div class="flex justify-center gap-2 mt-5">
                <button type="button" class="hd-btn primary" :disabled="importing" @click="importStarter"><i class="las la-magic"></i> Ajouter les articles modèles</button>
                <button type="button" class="hd-btn" @click="edit( null )"><i class="las la-plus"></i> Écrire un article</button>
            </div>
        </div>
        <div v-else class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4">
            <button v-for="article of visible" :key="article.id" type="button" class="hd-card p-5 text-left flex flex-col gap-2 transition hover:-translate-y-0.5 hover:shadow-md" :class="{ 'opacity-60': ! article.is_active }" @click="edit( article )">
                <div class="flex items-center gap-2 flex-wrap">
                    <span v-if="article.category" class="hd-badge sm blue">{{ article.category }}</span>
                    <span v-if="! article.is_active" class="hd-badge sm gray">Désactivé</span>
                    <span class="ml-auto text-[12px] hd-muted" :title="'Utilisé ' + article.usage_count + ' fois par l\'assistant'"><i class="las la-robot"></i> {{ article.usage_count }}</span>
                </div>
                <h3 class="text-[15px] font-bold hd-navy leading-snug">{{ article.title }}</h3>
                <p class="text-[13px] hd-muted line-clamp-4 leading-relaxed">{{ article.content }}</p>
                <div v-if="article.tags" class="flex flex-wrap gap-1 mt-auto pt-1">
                    <span v-for="tag of article.tags.split( ',' ).slice( 0, 5 )" :key="tag" class="text-[11.5px] rounded-md bg-[#f1f4fb] px-1.5 py-0.5 text-[#56618a]">{{ tag.trim() }}</span>
                </div>
            </button>
            <div v-if="! visible.length" class="hd-empty md:col-span-2 2xl:col-span-3"><i class="las la-search"></i><span class="hd-empty-title">Aucun article ne correspond.</span></div>
        </div>

        <hd-modal v-model="editorOpen" :title="form.id ? 'Modifier l\'article' : 'Nouvel article'" subtitle="Rédigez la réponse telle que l'assistant doit la donner." icon="la-book" size="lg" persistent>
            <div class="flex flex-col gap-4">
                <div>
                    <label class="hd-label" for="kb-title">Question ou sujet <span class="hd-required">*</span></label>
                    <input id="kb-title" class="hd-input" v-model="form.title" placeholder="Ex. Quels sont les délais de livraison ?" maxlength="190" />
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="hd-label" for="kb-category">Catégorie</label>
                        <input id="kb-category" class="hd-input" v-model="form.category" list="kb-categories" placeholder="Livraison, Paiement…" maxlength="60" />
                        <datalist id="kb-categories"><option v-for="item of categories" :key="item" :value="item"></option></datalist>
                    </div>
                    <div>
                        <label class="hd-label" for="kb-tags">Mots-clés</label>
                        <input id="kb-tags" class="hd-input" v-model="form.tags" placeholder="délai, wilaya, frais de port" maxlength="250" />
                        <p class="hd-help">Séparés par des virgules : synonymes que les clients utilisent.</p>
                    </div>
                </div>
                <div>
                    <label class="hd-label" for="kb-content">Réponse <span class="hd-required">*</span></label>
                    <textarea id="kb-content" class="hd-textarea" rows="8" v-model="form.content" maxlength="8000" placeholder="Réponse précise et factuelle : conditions, délais, montants, exceptions…"></textarea>
                    <p class="hd-help flex justify-between"><span>L'assistant reformule la réponse dans la langue du client.</span><span>{{ ( form.content || '' ).length }} / 8000</span></p>
                </div>
                <hd-switch v-model="form.is_active" label="Article actif" help="Un article désactivé n'est plus utilisé par l'assistant."></hd-switch>
            </div>
            <template #footer>
                <button v-if="form.id" type="button" class="hd-btn ghost danger mr-auto" @click="remove"><i class="las la-trash"></i> Supprimer</button>
                <button type="button" class="hd-btn ghost" @click="editorOpen = false">Annuler</button>
                <button type="button" class="hd-btn primary" :disabled="saving" @click="save"><i class="las la-save"></i> Enregistrer</button>
            </template>
        </hd-modal>
    </div>
</template>
<script lang="ts">
import HdPageHeader from './components/HdPageHeader.vue';
import HdModal from './components/HdModal.vue';
import HdSwitch from './components/HdSwitch.vue';
import { api, url, notifyError, notifySuccess, confirmAction } from './shared';

const blank = () => ({ id: null as number | null, title: '', content: '', category: '', tags: '', is_active: true });

export default {
    name: 'hd-assistant-knowledge',
    components: { HdPageHeader, HdModal, HdSwitch },
    props: { props: { type: Object, default: () => ({}) } },
    data() {
        return { articles: [] as any[], categories: [] as string[], loading: true, importing: false, saving: false, search: '', category: '', editorOpen: false, form: blank() };
    },
    computed: {
        visible() {
            const term = this.search.trim().toLowerCase();
            return this.articles.filter( article => ( ! this.category || article.category === this.category )
                && ( ! term || [ article.title, article.content, article.tags ].some( value => String( value || '' ).toLowerCase().includes( term ) ) ) );
        },
    },
    async mounted() {
        await this.load();
        if ( this.props.question ) {
            this.edit( null );
            this.form.title = this.props.question;
        }
    },
    methods: {
        url,
        async load() {
            try {
                const response = await api( 'get', url( '/api/hdental/assistant/knowledge' ) );
                this.articles = response.data;
                this.categories = response.categories;
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.loading = false;
            }
        },
        edit( article: any ) {
            this.form = article ? { ...blank(), ...article, category: article.category || '', tags: article.tags || '' } : blank();
            this.editorOpen = true;
        },
        async save() {
            if ( ! this.form.title.trim() || ! this.form.content.trim() ) {
                notifyError( null, 'Le titre et la réponse sont obligatoires.' );
                return;
            }
            this.saving = true;
            try {
                const result = this.form.id
                    ? await api( 'put', url( `/api/hdental/assistant/knowledge/${this.form.id}` ), this.form )
                    : await api( 'post', url( '/api/hdental/assistant/knowledge' ), this.form );
                notifySuccess( result.message );
                this.editorOpen = false;
                await this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.saving = false;
            }
        },
        async remove() {
            if ( ! await confirmAction( 'Supprimer l\'article', `« ${this.form.title} » ne sera plus utilisé par l'assistant.`, { confirmLabel: 'Supprimer', tone: 'danger' } ) ) {
                return;
            }
            try {
                const result = await api( 'delete', url( `/api/hdental/assistant/knowledge/${this.form.id}` ) );
                notifySuccess( result.message );
                this.editorOpen = false;
                await this.load();
            } catch ( error ) {
                notifyError( error );
            }
        },
        async importStarter() {
            this.importing = true;
            try {
                const result = await api( 'post', url( '/api/hdental/assistant/knowledge/starter' ) );
                notifySuccess( result.message );
                await this.load();
            } catch ( error ) {
                notifyError( error );
            } finally {
                this.importing = false;
            }
        },
    },
};
</script>
