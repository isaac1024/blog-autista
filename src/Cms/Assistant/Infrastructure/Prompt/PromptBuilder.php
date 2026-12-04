<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Infrastructure\Context\BlogContext;
use Cms\Assistant\Infrastructure\Image\ResourceImage;

/**
 * Prepares what the model reads of every request: the prompt of the blog and
 * the resource being edited, and the file of its image when it has one.
 */
final readonly class PromptBuilder
{
    public function __construct(
        private SystemPrompt $prompt,
        private BlogContext $blog,
        private ResourceImage $images,
        private ContentOutline $outline,
    ) {}

    public function build(Conversation $request): AssistantPrompt
    {
        $outlines = [];

        if (null !== $request->resource) {
            foreach ($request->resource->contents as $field => $content) {
                $outlines[$field] = $this->outline->outline($content, $request->resource->selection[$field] ?? []);
            }
        }

        return new AssistantPrompt(
            $this->prompt->for($request->resource, $outlines, ($this->blog)()),
            null === $request->resource ? null : $this->images->path($request->resource),
        );
    }
}
