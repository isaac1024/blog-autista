<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\Reasoning;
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

    public string $model = '';

    public Reasoning $reasoning = Reasoning::Off;

    /** @var list<string> */
    public array $replies = [];

    #[\Override]
    public function reply(string $systemPrompt, array $messages, string $model, ?string $imagePath = null, Reasoning $reasoning = Reasoning::Off): string
    {
        $this->system = $systemPrompt;
        $this->messages = $messages;
        $this->model = $model;
        $this->image = $imagePath;
        $this->reasoning = $reasoning;

        if ([] !== $this->replies) {
            return array_shift($this->replies);
        }

        return json_encode([
            'reply' => 'He revisado la imagen.',
            'actions' => [[
                'field' => 'alt',
                'label' => 'Alternativa',
                'reason' => 'Describe mejor la imagen.',
                'value' => 'Un gato negro',
                'edits' => [],
            ]],
        ], \JSON_THROW_ON_ERROR);
    }
}
