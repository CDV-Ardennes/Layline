<?php
declare(strict_types=1);

namespace App\Domain\Model;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Uid\Uuid;

use function Symfony\Component\Clock\now;

/**
 * Part of the Conversation aggregate: only created through Conversation::ask(), Conversation::answer() and
 * Conversation::answerQuestions().
 *
 * @phpstan-import-type QuestionSetData from QuestionSet
 *
 * @phpstan-type AnswerData array{question: string, answer: string|null}
 */
#[Entity]
#[Table(name: 'chat_message')]
// the messages of a conversation in order, and its first question in « Mes feuilles »
#[Index(name: 'chat_message_conversation_created_idx', columns: ['conversation_id', 'created_at'])]
class ChatMessage
{
    #[Id]
    #[Column(type: 'uuid')]
    public private(set) Uuid $id;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    /** @var list<string> templates of the documents drafted for this answer ("ic-type-vl"), which it offers to download */
    #[Column(type: 'json', options: ['default' => '[]'])]
    public private(set) array $documents = [];

    /** @var QuestionSetData|null the question card the assistant asked instead of answering */
    #[Column(type: 'json', nullable: true)]
    private ?array $questions = null;

    /** @var list<AnswerData>|null the answers to a question card, shown as a recap; null when unanswered (« Générer maintenant ») */
    #[Column(type: 'json', nullable: true)]
    public private(set) ?array $answers = null;

    /**
     * @param list<string>          $documents
     * @param list<AnswerData>|null $answers
     */
    public function __construct(
        #[ManyToOne(targetEntity: Conversation::class, inversedBy: 'messages')]
        #[JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Conversation $conversation,
        #[Column(enumType: Role::class)]
        public private(set) Role $role,
        #[Column(type: 'text')]
        public private(set) string $content,
        array $documents = [],
        ?QuestionSet $questions = null,
        ?array $answers = null,
    ) {
        $this->documents = $documents;
        $this->questions = $questions?->toArray();
        $this->answers = $answers;
        $this->id = Uuid::v7();
        $this->createdAt = now();
    }

    public function questions(): ?QuestionSet
    {
        return null === $this->questions ? null : QuestionSet::fromArray($this->questions);
    }
}
