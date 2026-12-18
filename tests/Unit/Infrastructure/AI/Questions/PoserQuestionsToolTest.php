<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI\Questions;

use App\Domain\Model\Question;
use App\Domain\Model\QuestionKind;
use App\Domain\Model\QuestionSet;
use App\Infrastructure\AI\Questions\PoserQuestionsTool;
use App\Infrastructure\AI\Questions\QuestionInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

#[CoversClass(PoserQuestionsTool::class)]
#[CoversClass(QuestionInput::class)]
#[CoversClass(Question::class)]
#[CoversClass(QuestionSet::class)]
final class PoserQuestionsToolTest extends TestCase
{
    public function testItMakesTheQuestionCardWithTheUsualValueFirst(): void
    {
        $set = self::tool()([
            new QuestionInput('Bord du bateau jaune', QuestionKind::Single, ['tribord', 'bâbord'], aide: ' le côté d’où vient le vent '),
            new QuestionInput('Délai de réclamation', QuestionKind::Single, ['30 minutes', '60 minutes', '90 minutes'], defaut: '60 minutes'),
            new QuestionInput('Classes', QuestionKind::Multiple, ['ILCA 7', 'ILCA 6', '420']),
            new QuestionInput('Nom de l’épreuve', QuestionKind::Text, aide: ''),
        ], peut_generer: true);

        self::assertInstanceOf(QuestionSet::class, $set);
        self::assertTrue($set->canGenerate);
        self::assertEquals([
            new Question('Bord du bateau jaune', 'le côté d’où vient le vent', QuestionKind::Single, ['tribord', 'bâbord']),
            new Question('Délai de réclamation', null, QuestionKind::Single, ['60 minutes', '30 minutes', '90 minutes'], '60 minutes'),
            new Question('Classes', null, QuestionKind::Multiple, ['ILCA 7', 'ILCA 6', '420']),
            new Question('Nom de l’épreuve', null, QuestionKind::Text),
        ], $set->questions);
        self::assertSame(<<<'TEXT'
            Questions :
            1. Bord du bateau jaune — le côté d’où vient le vent (un choix : tribord ; bâbord)
            2. Délai de réclamation (un choix : 60 minutes (par défaut) ; 30 minutes ; 90 minutes)
            3. Classes (plusieurs choix : ILCA 7 ; ILCA 6 ; 420)
            4. Nom de l’épreuve
            TEXT, $set->asText());
        self::assertEquals($set, QuestionSet::fromArray($set->toArray()));
    }

    /**
     * @param list<QuestionInput> $questions
     */
    #[DataProvider('invalidCards')]
    public function testAnInvalidCardIsSentBackToTheModelToCorrect(array $questions, string $error): void
    {
        $result = self::tool()($questions);

        self::assertIsString($result);
        self::assertStringStartsWith('Questions refusées, corrige-les puis rappelle poser_questions : ', $result);
        self::assertStringContainsString($error, $result);
    }

    /**
     * @return iterable<string, array{list<QuestionInput>, string}>
     */
    public static function invalidCards(): iterable
    {
        yield 'no question' => [[], 'Pose au moins une question.'];
        yield 'too many questions' => [array_fill(0, 6, new QuestionInput('Allure', QuestionKind::Single, ['au près', 'au portant'])), 'Au plus 5 questions par carte'];
        yield 'one choice' => [[new QuestionInput('Allure', QuestionKind::Single, ['au près'])], '[0].choix Une question à choix propose au moins 2 choix.'];
        yield 'several choices without choices' => [[new QuestionInput('Classes', QuestionKind::Multiple)], 'au moins 2 choix'];
        yield 'free text with choices' => [[new QuestionInput('Lieu', QuestionKind::Text, ['Charleville', 'Sedan'])], 'Une question « texte » ne propose pas de choix.'];
        yield 'default not a choice' => [[new QuestionInput('Allure', QuestionKind::Single, ['au près', 'au portant'], defaut: 'travers')], 'La valeur par défaut doit être l’un des choix.'];
        yield 'blank label' => [[new QuestionInput('  ', QuestionKind::Text)], 'Le libellé de la question est vide.'];
        yield 'same choice twice' => [[new QuestionInput('Allure', QuestionKind::Single, ['au près', 'au près'])], 'Les choix sont en double.'];
    }

    private static function tool(): PoserQuestionsTool
    {
        return new PoserQuestionsTool(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator());
    }
}
