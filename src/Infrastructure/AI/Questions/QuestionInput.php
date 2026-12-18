<?php
declare(strict_types=1);

namespace App\Infrastructure\AI\Questions;

use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A question of a question card, as the model sends it to poser_questions.
 */
final readonly class QuestionInput
{
    /**
     * @param string       $libelle la question, courte : « Bord du bateau jaune », « Date de l’épreuve »
     * @param QuestionKind $type    « choix » : une seule réponse parmi les choix ; « choix-multiples » : plusieurs réponses possibles (classes, clauses à garder) ; « texte » : réponse libre (nom, date, lieu, montant)
     * @param list<string> $choix   les réponses proposées, au moins 2, pour « choix » et « choix-multiples » ; aucune pour « texte »
     * @param string|null  $aide    précision facultative sous la question : « le côté d’où vient le vent »
     * @param string|null  $defaut  la valeur courante, l’un des choix : proposée en premier, marquée « (par défaut) ». Jamais pour un nom, une date, une heure, une adresse ou un montant
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim', message: 'Le libellé de la question est vide.')]
        #[Assert\Length(max: 200)]
        public string $libelle,
        public QuestionKind $type,
        #[Assert\All([new Assert\NotBlank(normalizer: 'trim', message: 'Un choix est vide.'), new Assert\Length(max: 120)])]
        #[Assert\Unique(message: 'Les choix sont en double.')]
        #[Assert\Count(max: 12, maxMessage: 'Au plus {{ limit }} choix par question.')]
        public array $choix = [],
        #[Assert\Length(max: 300)]
        public ?string $aide = null,
        public ?string $defaut = null,
    ) {
    }

    #[Assert\Callback]
    public function validateChoices(ExecutionContextInterface $context): void
    {
        if ($this->type->hasChoices() && \count($this->choix) < 2) {
            $context->buildViolation('Une question à choix propose au moins 2 choix.')->atPath('choix')->addViolation();
        }
        if (!$this->type->hasChoices() && [] !== $this->choix) {
            $context->buildViolation('Une question « texte » ne propose pas de choix.')->atPath('choix')->addViolation();
        }
        if (null !== $this->defaut && '' !== $this->defaut && !\in_array($this->defaut, $this->choix, true)) {
            $context->buildViolation('La valeur par défaut doit être l’un des choix.')->atPath('defaut')->addViolation();
        }
    }

    public function toQuestion(): Question
    {
        $hint = null === $this->aide || '' === trim($this->aide) ? null : trim($this->aide);
        $default = null === $this->defaut || '' === $this->defaut ? null : $this->defaut;

        return new Question(trim($this->libelle), $hint, $this->type, $this->choix, $default);
    }
}
