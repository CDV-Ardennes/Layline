<?php
declare(strict_types=1);

namespace App\Domain\Model;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\Id;
use Doctrine\ORM\Mapping\JoinColumn;
use Doctrine\ORM\Mapping\ManyToOne;
use Doctrine\ORM\Mapping\Table;
use Symfony\Component\Uid\Uuid;

/**
 * Part of the Conversation aggregate: only created through Conversation::ask() and Conversation::answer().
 */
#[Entity]
#[Table(name: 'chat_message')]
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

    /**
     * @param list<string> $documents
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
    ) {
        $this->documents = $documents;
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }
}
