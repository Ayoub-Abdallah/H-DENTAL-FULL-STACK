<?php

namespace App\Services\HDental\Assistant;

use App\Models\HDental\KbArticle;
use Illuminate\Support\Facades\Auth;

/**
 * Knowledge base of the assistant: what it may say about delivery,
 * payment, returns, invoices… on top of the live catalogue.
 */
class KnowledgeBase
{
    /**
     * @param array{title: string, content: string, category?: ?string, tags?: ?string, is_active?: bool} $data
     */
    public function save( array $data, ?KbArticle $article = null ): KbArticle
    {
        $article = $article ?? new KbArticle;
        $article->title = trim( $data[ 'title' ] );
        $article->content = trim( $data[ 'content' ] );
        $article->category = isset( $data[ 'category' ] ) ? trim( (string) $data[ 'category' ] ) ?: null : $article->category;
        $article->tags = isset( $data[ 'tags' ] ) ? $this->normalizeTags( (string) $data[ 'tags' ] ) : $article->tags;
        $article->is_active = (bool) ( $data[ 'is_active' ] ?? true );
        $article->author_id = $article->author_id ?: Auth::id();
        $article->save();

        return $article;
    }

    /**
     * Adds the starter articles that are not in the base yet (same title).
     */
    public function importStarter(): int
    {
        $existing = KbArticle::pluck( 'title' )->map( fn( $title ) => mb_strtolower( $title ) );
        $created = 0;

        foreach ( $this->starterArticles() as $article ) {
            if ( $existing->contains( mb_strtolower( $article[ 'title' ] ) ) ) {
                continue;
            }

            $this->save( $article );
            $created++;
        }

        return $created;
    }

    /**
     * Templates to adapt: generic answers a dental supply shop usually needs.
     *
     * @return array<int, array{title: string, content: string, category: string, tags: string}>
     */
    public function starterArticles(): array
    {
        return [
            [
                'title' => 'Livraison : zones, délais et frais',
                'category' => 'Livraison',
                'tags' => 'livraison, délai, wilaya, frais de port, expédition',
                'content' => "Nous livrons dans les 58 wilayas. Délai indicatif : 24 à 72 h après confirmation de la commande selon la wilaya. Les frais de livraison dépendent de la wilaya et sont indiqués lors de la commande. Un conseiller appelle le client pour confirmer l'adresse avant l'expédition.",
            ],
            [
                'title' => 'Moyens de paiement',
                'category' => 'Paiement',
                'tags' => 'paiement, cash, livraison, virement, ccp, chèque',
                'content' => "Paiement à la livraison (espèces), par virement bancaire ou versement CCP. Pour les cabinets et cliniques, une facture est établie à chaque commande. Les prix affichés sont en dinars algériens (DA).",
            ],
            [
                'title' => 'Retours et échanges',
                'category' => 'Après-vente',
                'tags' => 'retour, échange, remboursement, défaut, erreur',
                'content' => "Un produit non ouvert, dans son emballage d'origine, peut être échangé ou retourné sous 7 jours avec la facture. Les consommables stériles ou à usage unique ouverts ne sont pas repris pour des raisons d'hygiène. En cas de produit défectueux ou d'erreur de livraison, contactez-nous : nous procédons à l'échange sans frais.",
            ],
            [
                'title' => 'Factures, devis et informations professionnelles',
                'category' => 'Professionnels',
                'tags' => 'facture, devis, nif, rc, cabinet, clinique, professionnel',
                'content' => "Nous établissons des devis et des factures aux noms des cabinets, cliniques et laboratoires. Pour une facture à votre raison sociale, communiquez le nom du cabinet et vos informations fiscales lors de la commande. Un devis peut être demandé pour toute commande importante.",
            ],
            [
                'title' => 'Comment passer commande',
                'category' => 'Commande',
                'tags' => 'commander, commande, panier, suivi, confirmation',
                'content' => "Commande possible sur le site (panier puis validation), sur WhatsApp ou directement avec l'assistant : il suffit d'indiquer les produits, les quantités, votre nom, téléphone, wilaya et adresse. Chaque commande reçoit un numéro ; un conseiller la confirme par téléphone avant l'expédition.",
            ],
            [
                'title' => 'Authenticité et conservation des produits',
                'category' => 'Produits',
                'tags' => 'origine, authentique, conservation, péremption, stockage',
                'content' => "Tous nos produits proviennent de fournisseurs et distributeurs agréés. Les dates de péremption sont contrôlées à la réception et à l'expédition. Les produits sensibles (composites, adhésifs, ciments…) sont stockés à l'abri de la chaleur selon les recommandations des fabricants.",
            ],
        ];
    }

    protected function normalizeTags( string $tags ): ?string
    {
        $list = collect( preg_split( '/[,;\n]+/', $tags ) )->map( fn( $tag ) => trim( $tag ) )->filter()->unique()->values();

        return $list->isEmpty() ? null : $list->implode( ', ' );
    }
}
