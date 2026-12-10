<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Domain;

use Cms\Assistant\Domain\ModelChoice;
use PHPUnit\Framework\TestCase;

final class ModelChoiceTest extends TestCase
{
    public function testItReadsWhatTheModelCanDoFromTheCapabilitiesOfTheProvider(): void
    {
        $model = new ModelChoice('glm-5.4', ['completion', 'tools', 'thinking', 'vision']);

        self::assertTrue($model->completes());
        self::assertTrue($model->callsTools());
        self::assertTrue($model->thinks());
        self::assertTrue($model->seesImages());
    }

    public function testItDoesNotMistakeAnEmbeddingForAConversationalModel(): void
    {
        $model = new ModelChoice('an-embedding', ['embedding']);

        self::assertFalse($model->completes());
        self::assertFalse($model->callsTools());
        self::assertFalse($model->thinks());
        self::assertFalse($model->seesImages());
    }

    public function testItGivesAnUndescribedModelTheBenefitOfTheDoubt(): void
    {
        $model = new ModelChoice('unknown', []);

        self::assertTrue($model->completes());
        self::assertFalse($model->callsTools());
        self::assertFalse($model->thinks());
    }
}
