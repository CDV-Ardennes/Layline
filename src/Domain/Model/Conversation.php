<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\Exception\ConversationException;
use App\Domain\RaceCourse\Course;
use App\Domain\ValueObject\Id\ConversationId;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\Index;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\OrderBy;
use Doctrine\ORM\Mapping\Table;

use function Symfony\Component\Clock\now;

/**
 * @phpstan-import-type CourseData from Course
 */
#[Entity]
#[Table(name: 'conversation')]
// « Mes feuilles »: the owner's conversations, the most recently active first
#[Index(name: 'conversation_owner_last_message_idx', columns: ['owner_id', 'last_message_at', 'id'])]
class Conversation
{
    /** the last line of answers sent with « Générer maintenant » */
    public const string GENERATE_NOW = 'Générer maintenant : ce qui n’a pas de réponse reste à compléter.';

    /** the longest title kept: the model is asked for 3 to 8 words */
    public const int TITLE_MAX_LENGTH = 120;

    #[Id]
    #[Column(type: 'conversation_id')]
    public private(set) ConversationId $id;

    /** the person who asked: only them may read the conversation */
    #[ManyToOne]
    #[JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) User $owner;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

    /** the date of the last message, to list the conversations by last activity */
    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $lastMessageAt;

    /** a short title written by a model after the first answer (titler agent), null until then or if writing it failed */
    #[Column(length: self::TITLE_MAX_LENGTH, nullable: true)]
    public private(set) ?string $title = null;

    /** the summary written by a model (digester agent) in Markdown, for « Résumé de la feuille (PDF) »; null until asked for */
    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $digest = null;

    /** the last activity the digest covers: a later message makes it stale */
    #[Column(type: 'datetime_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $digestUpTo = null;

    /** @var Collection<int, ChatMessage> */
    #[OneToMany(targetEntity: ChatMessage::class, mappedBy: 'conversation', cascade: ['persist'], orphanRemoval: true)]
    #[OrderBy(['createdAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $messages;

    /** @var array<string, CourseData> the courses drawn for the organiser (tracer_parcours), by slug */
    #[Column(type: 'json', options: ['default' => '{}'])]
    private array $courses = [];

    /** @var Collection<int, DraftedDocument> */
    #[OneToMany(targetEntity: DraftedDocument::class, mappedBy: 'conversation', cascade: ['persist'], orphanRemoval: true)]
    private Collection $documents;

    public function __construct(User $owner)
    {
        $this->id = ConversationId::create();
        $this->owner = $owner;
        $this->createdAt = now();
        $this->lastMessageAt = $this->createdAt;
        $this->messages = new ArrayCollection();
        $this->documents = new ArrayCollection();
    }

    public function ask(string $question): ChatMessage
    {
        $question = trim($question);
        if ('' === $question) {
            throw ConversationException::emptyQuestion();
        }

        // Asking again while an answer is pending is allowed: generating it may have failed for good,
        // and the next answer covers every question asked since the last one.
        return $this->append(new ChatMessage($this, Role::User, $question));
    }

    /**
     * @param QuestionSet|null $questions the question card asked instead of answering: the conversation waits for its answers
     */
    public function answer(string $content, ?QuestionSet $questions = null): ChatMessage
    {
        if (!$this->isAwaitingAnswer()) {
            throw ConversationException::nothingToAnswer();
        }

        // the documents drafted for this answer are offered under it
        $documents = [];
        foreach ($this->documents as $document) {
            if ($document->pending) {
                $documents[] = $document->template;
                $document->offer();
            }
        }

        return $this->append(new ChatMessage($this, Role::Assistant, $content, $documents, $questions));
    }

    /**
     * The question card of the last answer, while it waits for its answers.
     */
    public function pendingQuestions(): ?QuestionSet
    {
        $last = $this->messages->last();

        return false === $last || Role::Assistant !== $last->role ? null : $last->questions();
    }

    /**
     * Answers the pending question card in one message, as text the model reads: « Bord du bateau jaune : tribord ».
     *
     * @param list<string|null> $answers     one per question, in order; null for a question left unanswered
     * @param bool              $generateNow « Générer maintenant »: draft the document with what is known, the
     *                                       unanswered questions stay « [À COMPLÉTER] »
     *
     * @throws ConversationException without a pending card, or when the answers don't match its questions
     */
    public function answerQuestions(array $answers, bool $generateNow = false): ChatMessage
    {
        $set = $this->pendingQuestions();
        if (null === $set) {
            throw ConversationException::noPendingQuestions();
        }
        if (\count($answers) !== \count($set->questions)) {
            throw ConversationException::answersMismatch(\count($set->questions), \count($answers));
        }

        $recap = [];
        $lines = ['Réponses :'];
        foreach ($set->questions as $i => $question) {
            $answer = null === $answers[$i] || '' === trim($answers[$i]) ? null : trim($answers[$i]);
            if (null === $answer && !$generateNow) {
                throw ConversationException::unanswered();
            }
            $recap[] = ['question' => $question->label, 'answer' => $answer];
            if (null !== $answer) {
                $lines[] = \sprintf('- %s : %s', $question->label, $answer);
            }
        }
        if ($generateNow) {
            if (1 === \count($lines)) {
                $lines = [];
            }
            $lines[] = self::GENERATE_NOW;
        }

        return $this->append(new ChatMessage($this, Role::User, implode("\n", $lines), answers: $recap));
    }

    /**
     * Draws a course for the organiser, or redraws the course of the same name.
     */
    public function defineCourse(Course $course): void
    {
        $this->courses[$course->slug()] = $course->toArray();
    }

    public function course(string $slug): ?Course
    {
        $data = $this->courses[Course::slugOf($slug)] ?? null;

        return null === $data ? null : Course::fromArray($data);
    }

    /**
     * Keeps the document drafted from a template: the last draft of a template replaces the previous one.
     *
     * @param list<Course> $courses courses of its Annexe PARCOURS
     */
    public function draftDocument(string $template, string $type, ?string $event, string $markdown, array $courses = []): DraftedDocument
    {
        $document = $this->document($template);
        if (null === $document) {
            $document = new DraftedDocument($this, $template, $type, $event, $markdown, $courses);
            $this->documents->add($document);
        } else {
            $document->redraft($type, $event, $markdown, $courses);
        }

        return $document;
    }

    public function document(string $template): ?DraftedDocument
    {
        return $this->documents->findFirst(static fn (int $key, DraftedDocument $d): bool => $d->template === $template);
    }

    /**
     * Gives the conversation the title written by the model, cleaned of the quotes and of the final punctuation it may
     * add anyway. An empty title is ignored: the conversation keeps showing its first question.
     */
    public function entitle(string $title): void
    {
        // multibyte-safe, unlike trim(): the quotes and the ellipsis are several bytes long
        $title = (string) preg_replace('/\s+/u', ' ', $title);
        $title = (string) preg_replace('/^[\s"\'«»“”‘’`*]+|[\s"\'«»“”‘’`*.!?…;:,]+$/u', '', $title);
        if ('' === $title) {
            return;
        }

        $this->title = mb_strlen($title) > self::TITLE_MAX_LENGTH
            ? rtrim(mb_substr($title, 0, self::TITLE_MAX_LENGTH - 1)).'…'
            : $title;
    }

    /**
     * The first question asked: what the conversation is about, until it has a title.
     */
    public function firstQuestion(): ?string
    {
        $first = $this->messages->first();

        return false === $first ? null : $first->content;
    }

    /**
     * What names the conversation: its title, else its first question.
     */
    public function label(): string
    {
        return $this->title ?? $this->firstQuestion() ?? '';
    }

    /**
     * Whether the conversation has exactly one answer: the moment its title is written.
     */
    public function hasFirstAnswer(): bool
    {
        return 1 === $this->messages->filter(static fn (ChatMessage $m): bool => Role::Assistant === $m->role)->count();
    }

    /**
     * Whether the conversation can be summarised: it has an answer, and none is being generated.
     */
    public function canBeDigested(): bool
    {
        return !$this->isAwaitingAnswer()
            && $this->messages->exists(static fn (int $key, ChatMessage $m): bool => Role::Assistant === $m->role);
    }

    /**
     * Whether the digest covers every message of the conversation.
     */
    public function hasFreshDigest(): bool
    {
        return null !== $this->digest && $this->digestUpTo == $this->lastMessageAt;
    }

    /**
     * Keeps the summary written by the model. An empty summary is ignored.
     *
     * @param \DateTimeImmutable $upTo the last activity of the conversation when the model read it: a message asked
     *                                 while the summary was written makes it stale
     *
     * @throws ConversationException when the conversation can't be summarised
     */
    public function digest(string $markdown, \DateTimeImmutable $upTo): void
    {
        if (!$this->canBeDigested()) {
            throw ConversationException::nothingToDigest();
        }
        $markdown = trim($markdown);
        if ('' === $markdown) {
            return;
        }

        $this->digest = $markdown;
        $this->digestUpTo = $upTo;
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner->id->value->equals($user->id->value);
    }

    public function isAwaitingAnswer(): bool
    {
        $last = $this->messages->last();

        return false !== $last && Role::User === $last->role;
    }

    /**
     * The date of the last answer: what a share of the conversation shows up to. An answer still being written is not
     * a message yet.
     */
    public function lastAnswerAt(): ?\DateTimeImmutable
    {
        $answers = $this->messages->filter(static fn (ChatMessage $m): bool => Role::Assistant === $m->role);
        $last = $answers->last();

        return false === $last ? null : $last->createdAt;
    }

    /**
     * The messages up to a date, that one included: the snapshot of a share.
     *
     * @return list<ChatMessage>
     */
    public function historyUntil(\DateTimeImmutable $cutOff): array
    {
        return array_values(array_filter($this->history(), static fn (ChatMessage $m): bool => $m->createdAt <= $cutOff));
    }

    /**
     * @return list<ChatMessage>
     */
    public function history(): array
    {
        return array_values($this->messages->toArray());
    }

    private function append(ChatMessage $message): ChatMessage
    {
        $this->messages->add($message);
        $this->lastMessageAt = $message->createdAt;

        return $message;
    }
}
