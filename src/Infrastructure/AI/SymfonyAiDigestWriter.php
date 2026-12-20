<?php
declare(strict_types=1);

namespace App\Infrastructure\AI;

use App\Domain\Model\Conversation;
use App\Domain\Model\Role;
use App\Domain\Service\DigestWriter;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Asks the digester agent (config/packages/ai.yaml, config/prompt/digester.md) for the summary of a conversation.
 *
 * The model reads the conversation as a transcript. What it doesn't need is left out: a drafted notice of race or
 * sailing instructions (its own PDF holds it), the images, and the question cards, whose answers follow them. A long
 * conversation loses its oldest exchanges, but never its first question.
 */
#[AsAlias(DigestWriter::class)]
final class SymfonyAiDigestWriter implements DigestWriter
{
    /** a message longer than this is cut: the beginning of an answer carries its conclusion */
    public const int MESSAGE_LENGTH = 6000;

    /** the whole transcript, well within the context of the model, and cheap enough */
    public const int TRANSCRIPT_LENGTH = 60000;

    public const string DOCUMENT = '[Document rédigé : voir son PDF]';
    public const string OMITTED = '[…]';

    /** a ````markdown block of generer_modele, closed by a fence as long, or cut at the end of the answer */
    private const string DOCUMENT_BLOCK = '/^(`{3,})markdown\b.*?(?:^\1`*[ \t]*$|\z)/msu';
    private const string IMAGE = '/!\[[^\]\n]*\]\([^)\n]*\)/u';

    public function __construct(
        #[Autowire(service: 'ai.agent.digester')]
        private readonly AgentInterface $agent,
    ) {
    }

    public function write(Conversation $conversation): string
    {
        $content = $this->agent
            ->call(new MessageBag(Message::ofUser(self::transcript($conversation))))
            ->getContent();

        return \is_string($content) ? $content : '';
    }

    /**
     * « Arbitre : … », « Layline : … », message after message.
     */
    public static function transcript(Conversation $conversation): string
    {
        $entries = [];
        foreach ($conversation->history() as $message) {
            if (null !== $message->questions()) {
                continue; // a question card: the answers that follow repeat its questions
            }
            $text = (string) preg_replace([self::DOCUMENT_BLOCK, self::IMAGE], [self::DOCUMENT, ''], $message->content);
            $text = trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
            if ('' === $text) {
                continue;
            }
            if (mb_strlen($text) > self::MESSAGE_LENGTH) {
                $text = rtrim(mb_substr($text, 0, self::MESSAGE_LENGTH)).'…';
            }
            $entries[] = (Role::User === $message->role ? 'Arbitre' : 'Layline')." :\n".$text;
        }

        $length = array_sum(array_map(mb_strlen(...), $entries));
        $omitted = false;
        // the first question says what the conversation is about: the oldest exchanges after it go first
        while ($length > self::TRANSCRIPT_LENGTH && \count($entries) > 2) {
            $length -= mb_strlen($entries[1]);
            array_splice($entries, 1, 1);
            $omitted = true;
        }
        if ($omitted) {
            array_splice($entries, 1, 0, [self::OMITTED]);
        }

        return implode("\n\n", $entries);
    }
}
