<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Domain;

use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Domain\ModelAnswer;

/**
 * @internal
 */
final class RecordingChatModel implements ChatModel
{
    public ?Conversation $conversation = null;

    public function __construct(private readonly ModelAnswer $answer) {}

    #[\Override]
    public function reply(Conversation $conversation): ModelAnswer
    {
        $this->conversation = $conversation;

        return $this->answer;
    }
}
