<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Rag;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool(
    'lire_document',
    'Lit une section d’un document de l’arbitrage (Manuel du juge, Guide mauvaise conduite, Directives CCA, Recommandations course en flotte, Guide du commissaire de régate, IC type, AC type…) à partir de sa référence, par exemple « Manuel du juge F.4.8 », « IC type VL 12.3 » ou « Directives CCA – Départ sous pavillon noir ». Avec le seul nom d’un document (« Manuel du juge ») ou d’un chapitre (« Manuel du juge F »), donne la liste de ses sections.',
)]
final class LireDocumentTool
{
    public function __construct(private readonly DocumentCorpus $corpus)
    {
    }

    /**
     * @param string $reference référence de la section (« Manuel du juge F.4.8 ») ou nom du document (« Manuel du juge »)
     */
    public function __invoke(string $reference): string
    {
        $section = $this->corpus->section($reference);
        $children = $this->corpus->children($reference);

        if (null === $section) {
            return [] === $children
                ? \sprintf('Aucune section ne correspond à « %s ». Documents disponibles : %s. Utilise rechercher avec type "document" pour trouver la bonne référence.', $reference, implode(' ; ', $this->corpus->documents()))
                : \sprintf("%s – %s (%s)\n%sSections :\n%s",
                    $children[0]->documentReference, $children[0]->documentTitle, $children[0]->standing(),
                    self::warning($children[0]), self::list($children));
        }

        $text = \sprintf("%s · %s (%s)\n%s\n%s", self::heading($section), $section->documentTitle, $section->standing(), self::warning($section), $section->markdown);

        return [] === $children ? $text : $text."\n\nSous-sections :\n".self::list($children);
    }

    /**
     * "Manuel du juge F.4.8 – Vidéo", or the reference alone when it already holds the title.
     */
    private static function heading(DocumentSection $section): string
    {
        return '' === $section->number ? $section->reference : $section->reference.' – '.$section->title;
    }

    private static function warning(DocumentSection $section): string
    {
        return null === $section->warning ? '' : 'Avertissement : '.$section->warning."\n";
    }

    /**
     * @param list<DocumentSection> $sections
     */
    private static function list(array $sections): string
    {
        return implode("\n", array_map(
            static fn (DocumentSection $s): string => '- '.self::heading($s),
            $sections,
        ));
    }
}
