<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Cancellation;

use Cms\Assistant\Domain\AssistantCancelled;
use Cms\Assistant\Infrastructure\Cancellation\AssistantCancellation;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class AssistantCancellationTest extends TestCase
{
    private const string REQUEST_ID = '6f9619ff-8b86-4d01-b42d-00cf4fc964ff';

    public function testItWatchesAValidRequestAndCancelsIt(): void
    {
        $cancellations = new AssistantCancellation(new ArrayAdapter());
        $cancellation = $cancellations->watch(self::REQUEST_ID);

        self::assertFalse($cancellation->requested());
        self::assertTrue($cancellations->cancel(self::REQUEST_ID));
        self::assertTrue($cancellation->requested());
    }

    public function testItStopsTheWorkWhenTheRequestWasCancelled(): void
    {
        $cancellations = new AssistantCancellation(new ArrayAdapter());
        $cancellations->cancel(self::REQUEST_ID);

        $this->expectException(AssistantCancelled::class);
        $cancellations->watch(self::REQUEST_ID)->throwIfRequested();
    }

    public function testItRefusesABadRequestAndForgetsIt(): void
    {
        $cancellations = new AssistantCancellation(new ArrayAdapter());

        self::assertFalse($cancellations->watch(null)->requested());
        self::assertFalse($cancellations->watch('not-a-request')->requested());
        self::assertFalse($cancellations->cancel('not-a-request'));
        self::assertFalse($cancellations->watch(self::REQUEST_ID)->requested());
    }
}
