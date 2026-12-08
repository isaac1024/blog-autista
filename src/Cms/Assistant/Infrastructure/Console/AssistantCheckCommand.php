<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Console;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Infrastructure\Model\AvailableModels;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Asks the first model of the list for one short answer, so the key, the
 * endpoint and the latency are checked before the panel is opened.
 */
#[AsCommand(
    name: 'cms:assistant:check',
    description: 'Sends a message to the assistant and prints what comes back',
)]
final readonly class AssistantCheckCommand
{
    public function __construct(private ChatModel $model, private AvailableModels $models) {}

    public function __invoke(SymfonyStyle $style): int
    {
        $choice = $this->models->first();

        if (null === $choice) {
            $style->error('No model answered from Ollama: check the key, the endpoint and the list of models.');

            return Command::FAILURE;
        }

        $style->writeln(\sprintf('Asking %s…', $choice->name));
        $start = microtime(true);

        try {
            $answer = $this->model->reply(Conversation::fromPrimitives([
                ['role' => 'user', 'content' => 'Di sólo: conexión correcta.'],
            ], null), $choice);
        } catch (AssistantUnavailable $error) {
            $style->error($error->getMessage());
            $previous = $error->getPrevious();

            if (null !== $previous) {
                $style->writeln($previous->getMessage());
            }

            return Command::FAILURE;
        }

        $style->success(\sprintf('Answered in %d ms.', (int) round((microtime(true) - $start) * 1000)));
        $style->writeln($answer->text);

        return Command::SUCCESS;
    }
}
