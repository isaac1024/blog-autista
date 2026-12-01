<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Infrastructure\Prompt\ContentOutline;
use Cms\Assistant\Infrastructure\Prompt\PromptBuilder;
use Cms\Tests\Assistant\Domain\ConversationMother;
use Cms\Tests\Assistant\Infrastructure\Context\FixedBlogContext;
use Cms\Tests\Assistant\Infrastructure\Image\FixedResourceImage;
use PHPUnit\Framework\TestCase;

final class PromptBuilderTest extends TestCase
{
    public function testItBuildsThePromptOfTheResourceAndFindsItsImage(): void
    {
        $system = new RecordingSystemPrompt();
        $builder = new PromptBuilder($system, new FixedBlogContext(), new FixedResourceImage('/tmp/image.webp'), new ContentOutline());

        $prompt = $builder->build(ConversationMother::image());

        self::assertSame('Blog: blog autista', $system->digest);
        self::assertArrayHasKey('caption', $system->outlines);
        self::assertStringContainsString('[0] Párrafo: «El gato»', $system->outlines['caption']);
        self::assertSame("Blog: blog autista\n".$system->outlines['caption'], $prompt->system);
        self::assertSame('/tmp/image.webp', $prompt->imagePath);
    }

    public function testItBuildsThePromptOfAPostWithoutItsImage(): void
    {
        $system = new RecordingSystemPrompt();
        $builder = new PromptBuilder($system, new FixedBlogContext(), new FixedResourceImage(null), new ContentOutline());

        $prompt = $builder->build(ConversationMother::post());

        self::assertArrayHasKey('content', $system->outlines);
        self::assertStringContainsString('La palabara rara', $system->outlines['content']);
        self::assertNull($prompt->imagePath);
    }

    public function testItAsksForTheBlogAloneInTheGeneralChat(): void
    {
        $system = new RecordingSystemPrompt();
        $builder = new PromptBuilder($system, new FixedBlogContext(), new FixedResourceImage('/tmp/image.webp'), new ContentOutline());

        $prompt = $builder->build(ConversationMother::general());

        self::assertSame([], $system->outlines);
        self::assertSame('Blog: blog autista', $prompt->system);
        self::assertNull($prompt->imagePath);
    }
}
