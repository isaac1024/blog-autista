<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Infrastructure\Model\TextModel;

/**
 * @internal
 */
final class RecordingTextModel implements TextModel
{
    public string $system = '';

    /** @var list<ChatMessage> */
    public array $messages = [];

    public ?string $image = null;

    #[\Override]
    public function reply(string $systemPrompt, array $messages, ?string $imagePath = null): string
    {
        $this->system = $systemPrompt;
        $this->messages = $messages;
        $this->image = $imagePath;

        return "He revisado la imagen.\n\n```assistant-actions\n{\"actions\":[{\"field\":\"alt\",\"value\":\"Un gato negro\"}]}\n```";
    }
}
