<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Console;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\Conversation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Asks the configured model for one short answer, so the key, the endpoint,
 * the model and the latency are checked before the panel is opened.
 */
#[AsCommand(
    name: 'cms:assistant:check',
    description: 'Sends a message to the configured assistant and prints what comes back',
)]
final readonly class AssistantCheckCommand
{
    public function __construct(private ChatModel $model) {}

    public function __invoke(SymfonyStyle $style): int
    {
        $style->writeln('Asking the configured model…');
        $start = microtime(true);

        try {
            $answer = $this->model->reply(Conversation::fromPrimitives([
                ['role' => 'user', 'content' => 'Di sólo: conexión correcta.'],
            ], null));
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
