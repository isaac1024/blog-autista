<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

use Cms\Assistant\Domain\AssistantCancelled;
use Cms\Assistant\Domain\Cancellation;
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

    public function __invoke(ChatModel $model, ModelChoice $choice, ?Cancellation $cancellation = null): AssistantResponse
    {
        try {
            $response = $this->reply($model->reply($this->conversation, $choice, $this->reasoning, $cancellation), $this->conversation->resource, $choice);
        } catch (AssistantCancelled) {
            return AssistantResponse::cancelled();
        }

        return true === $cancellation?->requested() ? AssistantResponse::cancelled() : $response;
    }

    private function reply(ModelAnswer $output, ?ResourceSnapshot $resource, ModelChoice $choice): AssistantResponse
    {
        $warnings = [];
        [$fieldActions, $contentAction] = $this->readActions($output, $resource, $warnings);

        if (null !== $resource && ResourceKind::Image === $resource->kind && !$choice->seesImages()) {
            $warnings[] = AssistantWarning::NoVision;
        }

        if ($output->imageMissing) {
            $warnings[] = AssistantWarning::Image;
        }

        if (null !== $contentAction && \in_array(AssistantWarning::Content, $warnings, true)) {
            $warnings = array_filter($warnings, static fn (AssistantWarning $warning): bool => AssistantWarning::Content !== $warning);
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

        if (\count($output->actions) > self::MAX_ACTIONS) {
            $warnings[] = AssistantWarning::TooMany;
        }

        foreach (\array_slice($output->actions, 0, self::MAX_ACTIONS) as $raw) {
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
            return $this->readWithoutResource($field, $warnings);
        }

        if ([] !== $resource->selection && !\array_key_exists($field, $resource->selection)) {
            $warnings[] = AssistantWarning::Selection;

            return false;
        }

        if ($resource->kind->isContentField($field)) {
            return $this->readContentAction($raw, $field, $resource, $contentAction, $warnings);
        }

        if (!FieldRules::allows($resource->kind, $field)) {
            return true;
        }

        $action = $this->actions->field($raw, $field, $resource, $warnings);

        if (null !== $action && $action->previous !== $action->value && !$this->alreadyOffered($action, $fieldActions)) {
            $fieldActions[] = $action;
        }

        return false;
    }

    /**
     * @param list<AssistantWarning> $warnings
     */
    private function readWithoutResource(string $field, array &$warnings): bool
    {
        if (FieldRules::known($field)) {
            $warnings[] = AssistantWarning::NoResource;

            return false;
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<AssistantWarning>  $warnings
     */
    private function readContentAction(array $raw, string $field, ResourceSnapshot $resource, ?ContentAction &$contentAction, array &$warnings): bool
    {
        if (null !== $contentAction) {
            $warnings[] = AssistantWarning::OneContent;

            return false;
        }

        $action = $this->actions->content($raw, $field, $resource, $warnings);
        $contentAction = $this->changedContent($action, $field, $resource) ? $action : null;

        return false;
    }

    private function changedContent(?ContentAction $action, string $field, ResourceSnapshot $resource): bool
    {
        $original = $resource->contents[$field] ?? null;

        return null !== $action && (null === $original || $action->content->toArray() !== $original->toArray());
    }

    /**
     * @param list<FieldAction> $actions
     */
    private function alreadyOffered(FieldAction $action, array $actions): bool
    {
        foreach ($actions as $offered) {
            if ($offered->field === $action->field && $offered->value === $action->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, AssistantWarning> $warnings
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
