<?php

declare(strict_types=1);

namespace Shared\Tests\Infrastructure\Twig\Components;

use PHPUnit\Framework\TestCase;
use Shared\Infrastructure\Twig\Components\Assistant;
use Shared\Tests\Infrastructure\Translation\CatalogueTranslator;

final class AssistantTest extends TestCase
{
    public function testItOffersTheChatOfTheBlogWhenItIsGivenNothing(): void
    {
        $assistant = new Assistant(new CatalogueTranslator());
        $assistant->mount('/assistant/chat', 'token');

        self::assertFalse($assistant->isResource());
        self::assertSame('cms.assistant.context.general', $assistant->contextLabel());
        self::assertSame([], $assistant->suggestions());
    }

    public function testItTranslatesTheContextAndTheSuggestionsItIsGiven(): void
    {
        $assistant = new Assistant(new CatalogueTranslator());
        $assistant->mount('/assistant/chat', 'token', 'post:01a1b801-ce58-723d-8234-b76d9105d001', 'post-form', 'cms.assistant.context.post', [
            ['label' => 'cms.assistant.suggestions.review', 'prompt' => 'cms.assistant.prompts.review'],
            ['label' => 'cms.assistant.suggestions.spelling', 'prompt' => 'cms.assistant.prompts.spelling'],
        ]);

        self::assertTrue($assistant->isResource());
        self::assertSame('cms.assistant.context.post', $assistant->contextLabel());
        self::assertSame([
            ['label' => 'cms.assistant.suggestions.review', 'prompt' => 'cms.assistant.prompts.review'],
            ['label' => 'cms.assistant.suggestions.spelling', 'prompt' => 'cms.assistant.prompts.spelling'],
        ], $assistant->suggestions());
    }

    public function testItHandsTheControllerTheWordsItSaysWhileItWorks(): void
    {
        $assistant = new Assistant(new CatalogueTranslator());
        $assistant->mount('/assistant/chat', 'token');

        $labels = $assistant->labels();

        self::assertSame('cms.assistant.rate_limited', $labels['rateLimited']);
        self::assertSame('cms.assistant.model_changed', $labels['modelChanged']);
        self::assertSame('cms.assistant.confirm_new_chat', $labels['confirmNewChat']);
        self::assertSame([
            'tools' => 'cms.assistant.model_tools',
            'vision' => 'cms.assistant.model_vision',
            'thinking' => 'cms.assistant.reasoning',
        ], $labels['modelTraits']);
        self::assertSame(['tools' => '🛠', 'vision' => '👁', 'thinking' => '💭'], $labels['modelIcons']);
        self::assertSame('🛠 cms.assistant.model_tools · 👁 cms.assistant.model_vision · 💭 cms.assistant.reasoning', $assistant->modelLegend());
        self::assertSame('cms.assistant.applied_content', $labels['appliedContent']);
        self::assertSame('cms.assistant.prepared', $labels['prepared']);
        self::assertSame('cms.assistant.empty', $labels['empty']);
        self::assertSame('cms.assistant.reason', $labels['reason']);
        self::assertSame('cms.assistant.before', $labels['before']);
        self::assertSame('cms.assistant.after', $labels['after']);
        self::assertSame('cms.assistant.format_warning', $labels['formatWarning']);
        self::assertSame('cms.assistant.undo', $labels['undo']);
        self::assertSame('cms.assistant.selection', $labels['selection']);
        self::assertSame('cms.assistant.changes', $labels['changes']);
        self::assertSame('cms.assistant.field.meta_description', $labels['metaDescription']);
        self::assertSame('cms.assistant.field.alt', $labels['alt']);
        self::assertSame('cms.assistant.field.caption', $labels['caption']);
        self::assertSame('cms.assistant.field.bio', $labels['bio']);
        self::assertSame('cms.assistant.resize', $labels['resize']);
        self::assertSame([
            'too_many' => 'cms.assistant.warnings.too_many',
            'invalid' => 'cms.assistant.warnings.invalid',
            'one_content' => 'cms.assistant.warnings.one_content',
            'no_resource' => 'cms.assistant.warnings.no_resource',
            'field' => 'cms.assistant.warnings.field',
            'content' => 'cms.assistant.warnings.content',
            'content_partial' => 'cms.assistant.warnings.content_partial',
            'reason' => 'cms.assistant.warnings.reason',
            'selection' => 'cms.assistant.warnings.selection',
            'no_vision' => 'cms.assistant.warnings.no_vision',
            'image' => 'cms.assistant.warnings.image',
        ], $labels['warnings']);
    }

    public function testItRefusesAResourceWithoutItsForm(): void
    {
        $assistant = new Assistant(new CatalogueTranslator());

        self::expectException(\InvalidArgumentException::class);

        $assistant->mount('/assistant/chat', 'token', 'post:01a1b801-ce58-723d-8234-b76d9105d001');
    }

    public function testItRefusesToOpenWithoutAnEndpoint(): void
    {
        $assistant = new Assistant(new CatalogueTranslator());

        self::expectException(\InvalidArgumentException::class);

        $assistant->mount('  ', 'token');
    }

    public function testItRefusesToOpenWithoutAToken(): void
    {
        $assistant = new Assistant(new CatalogueTranslator());

        self::expectException(\InvalidArgumentException::class);

        $assistant->mount('/assistant/chat', '  ');
    }
}
