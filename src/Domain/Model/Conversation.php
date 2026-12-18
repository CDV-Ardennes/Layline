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
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping\OrderBy;
use Doctrine\ORM\Mapping\Table;

/**
 * @phpstan-import-type CourseData from Course
 */
#[Entity]
#[Table(name: 'conversation')]
class Conversation
{
    #[Id]
    #[Column(type: 'conversation_id')]
    public private(set) ConversationId $id;

    /** the person who asked: only them may read the conversation */
    #[ManyToOne]
    #[JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public private(set) User $owner;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $createdAt;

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
        $this->createdAt = new \DateTimeImmutable();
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
        return $this->append(Role::User, $question);
    }

    public function answer(string $content): ChatMessage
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

        return $this->append(Role::Assistant, $content, $documents);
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
     * @return list<ChatMessage>
     */
    public function history(): array
    {
        return array_values($this->messages->toArray());
    }

    /**
     * @param list<string> $documents
     */
    private function append(Role $role, string $content, array $documents = []): ChatMessage
    {
        $message = new ChatMessage($this, $role, $content, $documents);
        $this->messages->add($message);

        return $message;
    }
}
