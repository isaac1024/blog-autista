<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Twig\Components;

use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * The assistant panel of the CMS: its words, the conversation it restores
 * and the form that asks the model. The controller of the layout opens and
 * closes it and talks to the endpoint.
 *
 * It knows no kind of resource of its own: the context it is about and its
 * suggestions come as keys of the catalogue, so the CMS decides them.
 */
#[AsTwigComponent]
final class Assistant
{
    /** @var array<string, string> what each capability of a model is named, for whom cannot tell its icon */
    private const array TRAITS = [
        'tools' => 'cms.assistant.model_tools',
        'vision' => 'cms.assistant.model_vision',
        'thinking' => 'cms.assistant.reasoning',
    ];

    /** @var array<string, string> what each capability of a model is shown as in the list of models */
    private const array ICONS = [
        'tools' => '🛠',
        'vision' => '👁',
        'thinking' => '💭',
    ];
    public string $endpoint = '';

    public string $csrfToken = '';

    /** The token of the route that marks a request as stopped. */
    public string $cancelToken = '';

    /**
     * The resource being edited, as "post:<id>", null for the chat of the
     * whole blog.
     */
    public ?string $resource = null;

    /**
     * The id of the form of the resource, whose fields the panel reads.
     */
    public ?string $formId = null;

    public string $context = 'cms.assistant.context.general';

    /**
     * The suggestions of the chat, each a key of the catalogue of its label
     * and of the prompt it sends.
     *
     * @var list<array{label: string, prompt: string}>
     */
    public array $suggestionKeys = [];

    /** The endpoint that tells which models the provider offers. */
    public string $modelsEndpoint = '';

    /** The endpoint that tells the server the editor stopped waiting. */
    public string $cancelEndpoint = '';

    public function __construct(private readonly TranslatorInterface $translator) {}

    /**
     * @param list<array{label: string, prompt: string}> $suggestions
     */
    public function mount(
        string $endpoint,
        string $csrfToken,
        ?string $resource = null,
        ?string $formId = null,
        string $context = 'cms.assistant.context.general',
        array $suggestions = [],
    ): void {
        if ('' === trim($endpoint) || '' === trim($csrfToken)) {
            throw new \InvalidArgumentException('The assistant needs an endpoint and a CSRF token.');
        }

        if (null !== $resource && '' !== $resource && (null === $formId || '' === $formId)) {
            throw new \InvalidArgumentException('The assistant needs the form of the resource it is about.');
        }

        $this->endpoint = $endpoint;
        $this->csrfToken = $csrfToken;
        $this->resource = $resource;
        $this->formId = $formId;
        $this->context = $context;
        $this->suggestionKeys = $suggestions;
    }

    /**
     * @return list<array{label: string, prompt: string}>
     */
    public function suggestions(): array
    {
        return array_map(fn (array $suggestion): array => [
            'label' => $this->translator->trans($suggestion['label']),
            'prompt' => $this->translator->trans($suggestion['prompt']),
        ], $this->suggestionKeys);
    }

    /**
     * The words the controller says while it works, which the template cannot
     * paint because they change on the fly.
     *
     * @return array<string, mixed>
     */
    public function labels(): array
    {
        return [
            'send' => $this->translator->trans('cms.assistant.send'),
            'stop' => $this->translator->trans('cms.assistant.stop'),
            'thinking' => $this->translator->trans('cms.assistant.thinking'),
            'stopped' => $this->translator->trans('cms.assistant.stopped'),
            'error' => $this->translator->trans('cms.assistant.error'),
            'unavailable' => $this->translator->trans('cms.assistant.unavailable'),
            'rateLimited' => $this->translator->trans('cms.assistant.rate_limited'),
            'modelChanged' => $this->translator->trans('cms.assistant.model_changed'),
            'confirmNewChat' => $this->translator->trans('cms.assistant.confirm_new_chat'),
            'modelTraits' => array_map($this->translator->trans(...), self::TRAITS),
            'modelIcons' => self::ICONS,
            'invalid' => $this->translator->trans('cms.assistant.invalid'),
            'session' => $this->translator->trans('cms.assistant.session'),
            'appliedField' => $this->translator->trans('cms.assistant.applied_field'),
            'appliedContent' => $this->translator->trans('cms.assistant.applied_content'),
            'stale' => $this->translator->trans('cms.assistant.stale'),
            'apply' => $this->translator->trans('cms.assistant.apply'),
            'applied' => $this->translator->trans('cms.assistant.applied'),
            'prepared' => $this->translator->trans('cms.assistant.prepared'),
            'empty' => $this->translator->trans('cms.assistant.empty'),
            'reason' => $this->translator->trans('cms.assistant.reason'),
            'before' => $this->translator->trans('cms.assistant.before'),
            'after' => $this->translator->trans('cms.assistant.after'),
            'formatWarning' => $this->translator->trans('cms.assistant.format_warning'),
            'undo' => $this->translator->trans('cms.assistant.undo'),
            'undone' => $this->translator->trans('cms.assistant.undone'),
            'undoStale' => $this->translator->trans('cms.assistant.undo_stale'),
            'selection' => $this->translator->trans('cms.assistant.selection'),
            'clearSelection' => $this->translator->trans('cms.assistant.clear_selection'),
            'changes' => $this->translator->trans('cms.assistant.changes'),
            'warnings' => [
                'too_many' => $this->translator->trans('cms.assistant.warnings.too_many'),
                'invalid' => $this->translator->trans('cms.assistant.warnings.invalid'),
                'one_content' => $this->translator->trans('cms.assistant.warnings.one_content'),
                'no_resource' => $this->translator->trans('cms.assistant.warnings.no_resource'),
                'field' => $this->translator->trans('cms.assistant.warnings.field'),
                'content' => $this->translator->trans('cms.assistant.warnings.content'),
                'content_partial' => $this->translator->trans('cms.assistant.warnings.content_partial'),
                'reason' => $this->translator->trans('cms.assistant.warnings.reason'),
                'selection' => $this->translator->trans('cms.assistant.warnings.selection'),
                'no_vision' => $this->translator->trans('cms.assistant.warnings.no_vision'),
                'image' => $this->translator->trans('cms.assistant.warnings.image'),
            ],
            'title' => $this->translator->trans('cms.assistant.field.title'),
            'slug' => $this->translator->trans('cms.assistant.field.slug'),
            'metaDescription' => $this->translator->trans('cms.assistant.field.meta_description'),
            'content' => $this->translator->trans('cms.assistant.field.content'),
            'name' => $this->translator->trans('cms.assistant.field.name'),
            'alt' => $this->translator->trans('cms.assistant.field.alt'),
            'summary' => $this->translator->trans('cms.assistant.field.summary'),
            'caption' => $this->translator->trans('cms.assistant.field.caption'),
            'bio' => $this->translator->trans('cms.assistant.field.bio'),
            'resize' => $this->translator->trans('cms.assistant.resize'),
        ];
    }

    /**
     * What the icons of the models mean, for whom cannot tell an icon.
     */
    public function modelLegend(): string
    {
        $legend = [];

        foreach (self::TRAITS as $capability => $words) {
            $legend[] = self::ICONS[$capability].' '.$this->translator->trans($words);
        }

        return implode(' · ', $legend);
    }

    public function contextLabel(): string
    {
        return $this->translator->trans($this->context);
    }

    public function isResource(): bool
    {
        return null !== $this->resource && '' !== $this->resource;
    }
}
