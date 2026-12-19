<?php
declare(strict_types=1);

namespace App\Tests\Integration\Infrastructure\AI;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\AI\Platform\Capability;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The referee agent calls the RAG and race management tools, streams its answer and reasons first (config/packages/ai.yaml):
 * the model and its fallback need all three.
 */
final class ModelCatalogTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{non-empty-string}>
     */
    public static function models(): iterable
    {
        yield 'model of the referee agent' => ['mistral-5-0-flash'];
        yield 'fallback' => ['mistral-large-4'];
    }

    /**
     * @param non-empty-string $name
     */
    #[DataProvider('models')]
    public function testTheModelCallsToolsStreamsAndReasons(string $name): void
    {
        $model = self::getContainer()->get('ai.platform.model_catalog.mistral')->getModel($name);

        foreach ([Capability::TOOL_CALLING, Capability::OUTPUT_STREAMING, Capability::THINKING] as $capability) {
            self::assertTrue($model->supports($capability), \sprintf('%s lacks %s.', $name, $capability->value));
        }
    }

    public function testTheTitlerModelWritesText(): void
    {
        $model = self::getContainer()->get('ai.platform.model_catalog.mistral')->getModel('mistral-small-2603');

        self::assertTrue($model->supports(Capability::INPUT_MESSAGES));
        self::assertTrue($model->supports(Capability::OUTPUT_TEXT));
    }
}
