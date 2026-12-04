<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\ChatRole;
use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Domain\ModelAnswer;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Infrastructure\Prompt\AssistantPrompt;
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
        $answer = $this->extractor->extract($this->model->reply($prompt->system, $request->messages, $prompt->imagePath, $reasoning));

        if ([] !== $answer->actions || !self::promisesActions($answer->text)) {
            return $answer;
        }

        $repaired = $this->repair($prompt, $answer->text);

        if ([] === $repaired->actions) {
            return $answer;
        }

        return new ModelAnswer($answer->text, $repaired->actions, $answer->invalidActions || $repaired->invalidActions);
    }

    private function repair(AssistantPrompt $prompt, string $text): ModelAnswer
    {
        $system = $prompt->system."\n\n## Tarea de formato\n\nLa respuesta anterior describió opciones o acciones, pero no las entregó en `actions`. Convierte en acciones únicamente las opciones que ya tengan un texto completo y concreto en esa respuesta; no inventes otras nuevas ni conviertas un enfoque en un texto. Respeta el formato de la respuesta y, si no hay opciones concretas, devuelve `actions` vacío.";
        $messages = [new ChatMessage(ChatRole::User, "Respuesta anterior:\n".$text)];

        return $this->extractor->extract($this->model->reply($system, $messages, $prompt->imagePath, Reasoning::Off));
    }

    private static function promisesActions(string $text): bool
    {
        return 1 === preg_match('/\b(?:opciones|alternativas)\b|\bacciones propuestas\b|\bte (?:dejo|propongo|ofrezco)\b/i', $text);
    }
}
