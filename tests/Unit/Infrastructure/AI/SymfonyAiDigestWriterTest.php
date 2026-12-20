<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI;

use App\Domain\Model\Conversation;
use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Infrastructure\AI\SymfonyAiDigestWriter;
use App\Tests\Double\TestUsers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\MockAgent;

#[CoversClass(SymfonyAiDigestWriter::class)]
final class SymfonyAiDigestWriterTest extends TestCase
{
    public function testTheModelReadsTheConversationAsATranscript(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rule 18?');
        $conversation->answer('Mark-room. Sources : RCV 18.2(b)');

        $agent = new MockAgent([
            "Arbitre :\nRule 18?\n\nLayline :\nMark-room. Sources : RCV 18.2(b)" => '## Situation',
        ]);

        self::assertSame('## Situation', new SymfonyAiDigestWriter($agent)->write($conversation));
        self::assertSame(1, $agent->getCallCount());
    }

    public function testTheQuestionCardsTheDraftedDocumentsAndTheImagesAreLeftOut(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rédige les IC de la Coupe de printemps.');
        $conversation->answer('Quelques questions :', new QuestionSet([
            new Question('Classes', null, QuestionKind::Multiple, ['ILCA 7', '420']),
        ]));
        $conversation->answerQuestions(['ILCA 7']);
        $conversation->answer(<<<'MD'
            Il reste les dates à compléter.

            ![Parcours banane](/conversations/x/parcours/banane.svg)

            ````markdown
            # INSTRUCTIONS DE COURSE

            ```
            un bloc dans le document
            ```

            ## 1. RÈGLES
            ````
            MD);

        self::assertSame(<<<'TXT'
            Arbitre :
            Rédige les IC de la Coupe de printemps.

            Arbitre :
            Réponses :
            - Classes : ILCA 7

            Layline :
            Il reste les dates à compléter.

            [Document rédigé : voir son PDF]
            TXT, SymfonyAiDigestWriter::transcript($conversation));
    }

    public function testADocumentCutAtTheEndOfTheAnswerIsLeftOutToo(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rédige l’AC.');
        $conversation->answer("Voici l’avis de course.\n\n````markdown\n# AVIS DE COURSE\n\n## 1. RÈGLES");

        self::assertStringEndsWith("Voici l’avis de course.\n\n[Document rédigé : voir son PDF]", SymfonyAiDigestWriter::transcript($conversation));
    }

    public function testALongAnswerIsCut(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Rule 18?');
        $conversation->answer(str_repeat('a', SymfonyAiDigestWriter::MESSAGE_LENGTH + 100));

        self::assertSame(
            "Arbitre :\nRule 18?\n\nLayline :\n".str_repeat('a', SymfonyAiDigestWriter::MESSAGE_LENGTH).'…',
            SymfonyAiDigestWriter::transcript($conversation),
        );
    }

    public function testALongConversationLosesItsOldestExchangesButNotItsFirstQuestion(): void
    {
        $conversation = new Conversation(TestUsers::create());
        $conversation->ask('Première question');
        // 20 answers of 6000 characters: twice the length kept
        for ($i = 0; $i < 20; ++$i) {
            $conversation->answer(str_pad("Réponse $i ", SymfonyAiDigestWriter::MESSAGE_LENGTH, 'a'));
            $conversation->ask("Question $i");
        }
        $conversation->answer('Dernière réponse');

        $transcript = SymfonyAiDigestWriter::transcript($conversation);

        self::assertLessThanOrEqual(SymfonyAiDigestWriter::TRANSCRIPT_LENGTH + 1000, mb_strlen($transcript));
        self::assertStringStartsWith("Arbitre :\nPremière question\n\n[…]\n\n", $transcript);
        self::assertStringNotContainsString('Réponse 0 ', $transcript);
        self::assertStringContainsString('Réponse 19 ', $transcript);
        self::assertStringEndsWith("Arbitre :\nQuestion 19\n\nLayline :\nDernière réponse", $transcript);
    }
}
