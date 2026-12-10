<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\ModelChoice;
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

    public int $calls = 0;

    #[\Override]
    public function reply(string $systemPrompt, array $messages, ModelChoice $model, ?string $imagePath = null, Reasoning $reasoning = Reasoning::Off): string
    {
        ++$this->calls;
        $this->system = $systemPrompt;
        $this->messages = $messages;
        $this->model = $model->name;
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
