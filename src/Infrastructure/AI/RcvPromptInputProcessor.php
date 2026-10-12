<?php
declare(strict_types=1);

namespace App\Infrastructure\AI;

use Symfony\AI\Agent\Attribute\AsInputProcessor;
use Symfony\AI\Agent\Input;
use Symfony\AI\Agent\InputProcessorInterface;

/**
 * Fills the {rcv} variable of the referee's system prompt (config/prompt/referee.md),
 * rendered by the platform's template renderer.
 */
#[AsInputProcessor(agent: 'ai.agent.referee')]
final class RcvPromptInputProcessor implements InputProcessorInterface
{
    public function __construct(private readonly RcvPrompt $rcv)
    {
    }

    public function processInput(Input $input): void
    {
        $options = $input->getOptions();
        $options['template_vars'] = [...($options['template_vars'] ?? []), 'rcv' => $this->rcv->content()];
        $input->setOptions($options);
    }
}
