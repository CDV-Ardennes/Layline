<?php
declare(strict_types=1);

namespace App\Infrastructure\RaceCourse;

use App\Domain\ValueObject\Id\ConversationId;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * URLs of the course diagrams of a conversation (CourseDiagramController). They live under /media/, the only images
 * the chat shows (assets/markdown.js).
 */
final class CourseDiagramUrls
{
    public const string ROUTE = 'course_diagram';
    public const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function url(ConversationId $conversation, string $slug): string
    {
        return $this->urls->generate(self::ROUTE, ['id' => (string) $conversation, 'slug' => $slug]);
    }

    /**
     * The course of a diagram URL, as a drafted document holds it: "/media/conversations/…/parcours/l2.svg" → "l2".
     */
    public static function slug(string $url): ?string
    {
        return preg_match('#^/media/conversations/[0-9a-f-]{36}/parcours/('.self::SLUG.')\.svg$#', $url, $m) ? $m[1] : null;
    }
}
