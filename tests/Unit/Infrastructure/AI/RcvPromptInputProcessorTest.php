<?php
declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\AI;

use App\Tests\Double\TestMediaUrls;
use App\Infrastructure\AI\RcvPrompt;
use App\Infrastructure\AI\RcvPromptInputProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\Input;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(RcvPromptInputProcessor::class)]
final class RcvPromptInputProcessorTest extends TestCase
{
    private RcvPromptInputProcessor $processor;

    protected function setUp(): void
    {
        $this->processor = new RcvPromptInputProcessor(new RcvPrompt(__DIR__.'/../../../Fixtures/rcv-md', new ArrayAdapter(), TestMediaUrls::create()));
    }

    public function testItProvidesTheRcvTemplateVariable(): void
    {
        $input = new Input('mistral-large-4', new MessageBag(Message::ofUser('Que dit la règle 18.2 ?')));

        $this->processor->processInput($input);

        self::assertStringContainsString('{#rcv-18.2}', $input->getOptions()['template_vars']['rcv']);
    }

    public function testItKeepsTheOtherOptionsAndTemplateVariables(): void
    {
        $input = new Input('mistral-large-4', new MessageBag(Message::ofUser('Bonjour')), ['stream' => true, 'template_vars' => ['user' => 'Yohan']]);

        $this->processor->processInput($input);

        $options = $input->getOptions();
        self::assertTrue($options['stream']);
        self::assertSame('Yohan', $options['template_vars']['user']);
        self::assertArrayHasKey('rcv', $options['template_vars']);
    }
}
