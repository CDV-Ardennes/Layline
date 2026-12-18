<?php
declare(strict_types=1);

namespace App\Domain\Model;

use App\Domain\RaceCourse\Course;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Doctrine\ORM\Mapping\UniqueConstraint;
use Symfony\Component\Uid\Uuid;

/**
 * The last notice of race or sailing instructions drafted from a template in a conversation (generer_modele), the
 * source of its PDF. Part of the Conversation aggregate: only drafted through Conversation::draftDocument().
 *
 * @phpstan-import-type CourseData from Course
 */
#[Entity]
#[Table(name: 'drafted_document')]
#[UniqueConstraint(name: 'drafted_document_template', columns: ['conversation_id', 'template'])]
class DraftedDocument
{
    #[Id]
    #[Column(type: 'uuid')]
    public private(set) Uuid $id;

    #[Column(type: 'text')]
    public private(set) string $markdown;

    /** « Instructions de course », « Avis de course » */
    #[Column(length: 100)]
    public private(set) string $type;

    /** the name of the event, when the organiser gave it */
    #[Column(type: 'text', nullable: true)]
    public private(set) ?string $event;

    /** @var list<CourseData> the courses of its Annexe PARCOURS, as they were when it was drafted */
    #[Column(type: 'json')]
    private array $courses;

    #[Column(type: 'datetime_immutable')]
    public private(set) \DateTimeImmutable $draftedAt;

    /** drafted while the pending question is answered: the answer will offer its download */
    #[Column]
    public private(set) bool $pending = true;

    /**
     * @param list<Course> $courses
     */
    public function __construct(
        #[ManyToOne(targetEntity: Conversation::class, inversedBy: 'documents')]
        #[JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Conversation $conversation,
        /** slug of the template: "ic-type-vl", "ac-type-habitable-simplifie" */
        #[Column(length: 100)]
        public private(set) string $template,
        string $type,
        ?string $event,
        string $markdown,
        array $courses,
    ) {
        $this->id = Uuid::v7();
        $this->redraft($type, $event, $markdown, $courses);
    }

    /**
     * @param list<Course> $courses
     */
    public function redraft(string $type, ?string $event, string $markdown, array $courses): void
    {
        $this->type = $type;
        $this->event = null === $event || '' === trim($event) ? null : trim($event);
        $this->markdown = $markdown;
        $this->courses = array_map(static fn (Course $c): array => $c->toArray(), $courses);
        $this->draftedAt = new \DateTimeImmutable();
        $this->pending = true;
    }

    /**
     * @return array<string, Course> by slug
     */
    public function courses(): array
    {
        $courses = [];
        foreach ($this->courses as $data) {
            $course = Course::fromArray($data);
            $courses[$course->slug()] = $course;
        }

        return $courses;
    }

    /**
     * The answer being recorded offers its download.
     */
    public function offer(): void
    {
        $this->pending = false;
    }
}
