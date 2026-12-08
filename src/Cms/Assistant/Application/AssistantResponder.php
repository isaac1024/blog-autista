<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Domain\FieldRules;
use Cms\Assistant\Domain\ModelAnswer;
use Cms\Assistant\Domain\ModelChoice;
use Cms\Assistant\Domain\Reasoning;
use Cms\Assistant\Domain\ResourceKind;
use Cms\Assistant\Domain\ResourceSnapshot;

/**
 * Asks the model about the blog or the resource being edited, and turns its
 * answer into what the editor reads and the changes they may apply.
 *
 * It carries the conversation, and the resource it is about when there is
 * one, as the only state of the conversation.
 */
final readonly class AssistantResponder
{
    private const int MAX_ACTIONS = 10;

    private Conversation $conversation;

    private ActionReader $actions;

    /**
     * @param list<array{role: string, content: string}>                                                                                                $messages
     * @param null|array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>} $resource
     * @param Reasoning                                                                                                                                 $reasoning whether the editor asked the model to reason before answering
     */
    public function __construct(array $messages, ?array $resource, private Reasoning $reasoning = Reasoning::Off)
    {
        $this->conversation = Conversation::fromPrimitives($messages, $resource);
        $this->actions = new ActionReader();
    }

    public function __invoke(ChatModel $model, ModelChoice $choice): AssistantResponse
    {
        return $this->reply($model->reply($this->conversation, $choice, $this->reasoning), $this->conversation->resource, $choice);
    }

    private function reply(ModelAnswer $output, ?ResourceSnapshot $resource, ModelChoice $choice): AssistantResponse
    {
        $warnings = [];
        [$fieldActions, $contentAction] = $this->readActions($output, $resource, $warnings);

        if (null !== $resource && ResourceKind::Image === $resource->kind && !$choice->seesImages()) {
            $warnings[] = AssistantWarning::NoVision;
        }

        if (null !== $contentAction && \in_array(AssistantWarning::Content, $warnings, true)) {
            $warnings = array_values(array_filter($warnings, static fn (AssistantWarning $warning): bool => AssistantWarning::Content !== $warning));
            $warnings[] = AssistantWarning::ContentPartial;
        }

        return new AssistantResponse(trim($output->text), $fieldActions, $contentAction, self::unique($warnings));
    }

    /**
     * @param list<AssistantWarning> $warnings
     *
     * @return array{list<FieldAction>, ?ContentAction}
     */
    private function readActions(ModelAnswer $output, ?ResourceSnapshot $resource, array &$warnings): array
    {
        $fieldActions = [];
        $contentAction = null;
        $invalid = $output->invalidActions;
        $count = 0;

        foreach ($output->actions as $raw) {
            if (++$count > self::MAX_ACTIONS) {
                $warnings[] = AssistantWarning::TooMany;
                break;
            }

            if ($this->readAction($raw, $resource, $fieldActions, $contentAction, $warnings)) {
                $invalid = true;
            }
        }

        if ($invalid) {
            $warnings[] = AssistantWarning::Invalid;
        }

        return [$fieldActions, $contentAction];
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<FieldAction>       $fieldActions
     * @param list<AssistantWarning>  $warnings
     *
     * @return bool whether the action could not even be read
     */
    private function readAction(array $raw, ?ResourceSnapshot $resource, array &$fieldActions, ?ContentAction &$contentAction, array &$warnings): bool
    {
        $field = $raw['field'] ?? null;

        if (!\is_string($field)) {
            return true;
        }

        if (null === $resource) {
            if (FieldRules::known($field)) {
                $warnings[] = AssistantWarning::NoResource;

                return false;
            }

            return true;
        }

        if ($resource->kind->isContentField($field)) {
            if (null !== $contentAction) {
                $warnings[] = AssistantWarning::OneContent;
            } else {
                $contentAction = $this->actions->content($raw, $field, $resource, $warnings);
            }

            return false;
        }

        if (!FieldRules::allows($resource->kind, $field)) {
            return true;
        }

        $action = $this->actions->field($raw, $field, $resource, $warnings);

        if (null !== $action) {
            $fieldActions[] = $action;
        }

        return false;
    }

    /**
     * @param list<AssistantWarning> $warnings
     *
     * @return list<AssistantWarning>
     */
    private static function unique(array $warnings): array
    {
        $unique = [];

        foreach ($warnings as $warning) {
            $unique[$warning->value] = $warning;
        }

        return array_values($unique);
    }
}
