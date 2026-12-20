<?php
declare(strict_types=1);

namespace App\Infrastructure\Reference;

/**
 * The italic forms of the terms defined by the RCV, as the book writes them: *engagés*, *se maintient à l’écart*,
 * *place à la marque*. Each form opens its definition.
 */
final class DefinedTerms
{
    /**
     * Forms a title can't give: conjugated verbs, agreed participles, nouns of the same family. By definition key.
     */
    private const array FORMS = [
        'def-accompagnateur' => ['accompagnatrice', 'accompagnatrices'],
        'def-annuler' => ['annule', 'annulent', 'annulé', 'annulée', 'annulés', 'annulées', 'annulation', 'annulations'],
        'def-comite' => ['comités'],
        'def-conflit-d-interets' => ['conflits d’intérêts'],
        'def-effectuer-le-parcours' => ['effectue le parcours', 'effectuent le parcours', 'effectué le parcours', 'effectuant le parcours'],
        'def-finir' => ['finit', 'finissent', 'finisse', 'fini', 'finie', 'finis', 'finies', 'finissant'],
        'def-obstacle-continu' => ['obstacles continus'],
        'def-parer' => ['pare', 'parent', 'paré', 'parée', 'parés', 'parées', 'parant'],
        'def-prendre-le-depart' => ['prend le départ', 'prennent le départ', 'prenne le départ', 'pris le départ', 'prenant le départ'],
        'def-retarder' => ['retarde', 'retardé', 'retardée', 'retardés', 'retardées', 'retard', 'retards'],
        'def-route-libre-derriere-et-route-libre-devant-engagement' => ['engagé', 'engagée', 'engagés', 'engagées', 'engagements'],
        'def-route-normale' => ['routes normales'],
        'def-se-maintenir-a-l-ecart' => [
            'se maintient à l’écart', 'se maintiennent à l’écart', 'se maintenant à l’écart', 'se maintient pas à l’écart',
            's’en maintenir à l’écart', 'maintenir à l’écart',
        ],
    ];

    /** @var array<string, string>|null normalized form => definition key */
    private ?array $forms = null;

    public function __construct(private readonly RuleBook $book)
    {
    }

    /**
     * The definition an italic text opens: « engagés » → the definition of engagement; null when it is no defined
     * term.
     */
    public function definition(string $italic): ?string
    {
        return $this->forms()[self::normalize($italic)] ?? null;
    }

    /**
     * @return array<string, string> normalized form => definition key
     */
    public function forms(): array
    {
        if (null !== $this->forms) {
            return $this->forms;
        }

        $definitions = $this->book->definitions();
        $forms = [];
        foreach ($definitions as $definition) {
            // « Bord, tribord ou bâbord », « Sous le vent et au vent », « … ; engagement »
            foreach (preg_split('/\s*(?:,|;| ou | et )\s*/u', $definition->title) ?: [] as $term) {
                $term = self::normalize($term);
                if ('' === $term) {
                    continue;
                }
                $forms[$term] ??= $definition->key;
                // plural of the first word of a noun: « marques », « places à la marque »; not of « en course »,
                // « finir »
                $words = explode(' ', $term);
                if (!preg_match('/^(?:en|se|au|sous)$|[sxz]$|(?:er|ir|re)$/u', $words[0])) {
                    $words[0] .= 's';
                    $forms[implode(' ', $words)] ??= $definition->key;
                }
            }
        }
        foreach (self::FORMS as $key => $extra) {
            if (isset($definitions[$key])) {
                foreach ($extra as $form) {
                    $forms[self::normalize($form)] = $key;
                }
            }
        }

        // « Au vent : Voir *Sous le vent* et *au vent*. », « Engagement : Voir *Route libre derrière*… »
        $redirects = [];
        foreach ($definitions as $definition) {
            if (preg_match('/\AVoir \*([^*]+)\*/u', $definition->markdown, $m)) {
                $target = self::normalize($m[1]);
                foreach ($definitions as $other) {
                    if ($other !== $definition && str_starts_with(self::normalize($other->title), $target)) {
                        $redirects[$definition->key] = $other->key;
                        break;
                    }
                }
            }
        }

        return $this->forms = array_map(static fn (string $key): string => $redirects[$key] ?? $key, $forms);
    }

    /**
     * Lower case letters and digits: « *zone,* », « l’écart », « l'écart » read the same.
     */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(str_replace(['*', '_'], '', $text));

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }
}
