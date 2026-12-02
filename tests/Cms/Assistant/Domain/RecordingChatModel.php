<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Domain;

use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Domain\ModelAnswer;
use Cms\Assistant\Domain\Reasoning;

/**
 * @internal
 */
final class RecordingChatModel implements ChatModel
{
    public ?Conversation $conversation = null;

    public Reasoning $reasoning = Reasoning::Off;

    public function __construct(private readonly ModelAnswer $answer) {}

    #[\Override]
    public function reply(Conversation $conversation, Reasoning $reasoning = Reasoning::Off): ModelAnswer
    {
        $this->conversation = $conversation;
        $this->reasoning = $reasoning;

        return $this->answer;
    }
}
