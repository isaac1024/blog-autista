<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Domain\ModelAnswer;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Infrastructure\Prompt\PromptBuilder;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Puts the prompt of the blog and the resource before the conversation,
 * hands both to the model that answers and reads the actions it prepared.
 */
#[AsAlias(ChatModel::class)]
final readonly class PromptedChatModel implements ChatModel
{
    public function __construct(
        private TextModel $model,
        private PromptBuilder $prompts,
        private ActionExtractor $extractor,
    ) {}

    #[\Override]
    public function reply(Conversation $request, Reasoning $reasoning = Reasoning::Off): ModelAnswer
    {
        $prompt = $this->prompts->build($request);

        return $this->extractor->extract($this->model->reply($prompt->system, $request->messages, $prompt->imagePath, $reasoning));
    }
}
