<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\ContentEdit;
use Cms\Assistant\Domain\ContentEditFailed;
use Cms\Assistant\Domain\ContentEditor;
use Cms\Assistant\Domain\ContentRules;
use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Domain\FieldRules;
use Cms\Assistant\Domain\InvalidFieldAction;
use Cms\Assistant\Domain\ModelAnswer;
use Cms\Assistant\Domain\QuotedFragment;
use Cms\Assistant\Domain\Reasoning;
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

    private const int MAX_EDITS = 100;

    private const int MAX_FIND = 10000;

    private const int MAX_REPLACE = 20000;

    private const int MAX_VALUE = 20000;

    private const int MAX_LABEL = 120;

    private const int MAX_REASON = 600;

    private Conversation $conversation;

    /**
     * @param list<array{role: string, content: string}>                                                                                                $messages
     * @param null|array{id: string, type: string, fields: array<string, string>, tags: list<string>, contents: array<string, array<array-key, mixed>>} $resource
     * @param Reasoning                                                                                                                                 $reasoning whether the editor asked the model to reason before answering
     */
    public function __construct(array $messages, ?array $resource, private Reasoning $reasoning = Reasoning::Off)
    {
        $this->conversation = Conversation::fromPrimitives($messages, $resource);
    }

    public function __invoke(ChatModel $model): AssistantResponse
    {
        return $this->reply($model->reply($this->conversation, $this->reasoning), $this->conversation->resource);
    }

    private function reply(ModelAnswer $output, ?ResourceSnapshot $resource): AssistantResponse
    {
        $warnings = [];
        [$fieldActions, $contentAction] = $this->readActions($output, $resource, $warnings);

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
                $contentAction = $this->contentAction($raw, $field, $resource, $warnings);
            }

            return false;
        }

        if (!FieldRules::allows($resource->kind, $field)) {
            return true;
        }

        $action = $this->fieldAction($raw, $field, $resource, $warnings);

        if (null !== $action) {
            $fieldActions[] = $action;
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<AssistantWarning>  $warnings
     */
    private function fieldAction(array $raw, string $field, ResourceSnapshot $resource, array &$warnings): ?FieldAction
    {
        $value = $raw['value'] ?? null;
        $reason = $this->reason($raw);

        if (!\is_string($value) || mb_strlen($value) > self::MAX_VALUE) {
            $warnings[] = AssistantWarning::Field;

            return null;
        }

        if ('' === $reason) {
            $warnings[] = AssistantWarning::Reason;

            return null;
        }

        try {
            return new FieldAction(
                $field,
                $this->label($raw),
                FieldRules::normalize($resource->kind, $field, $value),
                $resource->fields[$field] ?? '',
                $reason,
            );
        } catch (InvalidFieldAction) {
            $warnings[] = AssistantWarning::Field;

            return null;
        }
    }

    /**
     * @param array<array-key, mixed> $raw
     * @param list<AssistantWarning>  $warnings
     */
    private function contentAction(array $raw, string $field, ResourceSnapshot $resource, array &$warnings): ?ContentAction
    {
        $content = $resource->contents[$field] ?? null;
        $edits = $raw['edits'] ?? null;

        if (null === $content || !\is_array($edits) || [] === $edits) {
            $warnings[] = AssistantWarning::Content;

            return null;
        }

        try {
            $corrections = $this->edits($edits);

            if ([] === $corrections) {
                $warnings[] = AssistantWarning::Content;

                return null;
            }

            $selection = $resource->selection[$field] ?? [];

            foreach ($corrections as $correction) {
                if ('' === $correction->reason) {
                    $warnings[] = AssistantWarning::Reason;

                    return null;
                }

                if ([] !== $selection && !\in_array($correction->text, $selection, true)) {
                    $warnings[] = AssistantWarning::Selection;

                    return null;
                }
            }

            $revision = new ContentEditor()->revise($content, $corrections);

            if (!ContentRules::fits($resource->kind, $field, $revision->content)) {
                $warnings[] = AssistantWarning::Content;

                return null;
            }

            $reason = $this->reason($raw);

            if ('' === $reason) {
                $reason = implode(' ', array_values(array_unique(array_map(
                    static fn (ContentEdit $correction): string => $correction->reason,
                    $corrections,
                ))));
            }

            return new ContentAction($field, $this->label($raw), $reason, $revision->content, $revision->changes);
        } catch (ContentEditFailed) {
            $warnings[] = AssistantWarning::Content;

            return null;
        }
    }

    /**
     * @param array<array-key, mixed> $raw
     *
     * @throws ContentEditFailed
     *
     * @return list<ContentEdit>
     */
    private function edits(array $raw): array
    {
        $edits = [];
        $index = 0;

        foreach ($raw as $edit) {
            if (++$index > self::MAX_EDITS) {
                throw ContentEditFailed::malformed($index);
            }

            if (!\is_array($edit)) {
                throw ContentEditFailed::malformed($index);
            }

            $edits[] = $this->edit($edit, $index);
        }

        return $edits;
    }

    /**
     * @param array<array-key, mixed> $edit
     *
     * @throws ContentEditFailed
     */
    private function edit(array $edit, int $index): ContentEdit
    {
        $text = $edit['text'] ?? null;
        $replace = $edit['replace'] ?? null;
        $find = $edit['find'] ?? null;
        $reason = $this->reason($edit);

        if (!\is_int($text) || $text < 0 || !\is_string($replace) || mb_strlen($replace) > self::MAX_REPLACE) {
            throw ContentEditFailed::malformed($index);
        }

        if ('' === $find) {
            $find = null;
        }

        if (null !== $find && \is_string($find)) {
            $find = QuotedFragment::unquote($find);
        }

        if (null !== $find && (!\is_string($find) || '' === $find || mb_strlen($find) > self::MAX_FIND)) {
            throw ContentEditFailed::malformed($index);
        }

        return new ContentEdit($text, $find, $replace, $reason);
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function label(array $raw): string
    {
        return \is_string($raw['label'] ?? null) ? mb_substr(trim($raw['label']), 0, self::MAX_LABEL) : '';
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function reason(array $raw): string
    {
        if (!\is_string($raw['reason'] ?? null)) {
            return '';
        }

        return mb_substr(trim($raw['reason']), 0, self::MAX_REASON);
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
