<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Console;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\ModelAnswer;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class AssistantCheckCommandTest extends KernelTestCase
{
    public function testItPrintsWhatTheModelAnswers(): void
    {
        self::bootKernel();

        $model = self::createStub(ChatModel::class);
        $model->method('reply')->willReturn(new ModelAnswer('conexión correcta', [], false));
        self::getContainer()->set(ChatModel::class, $model);

        $tester = $this->command();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('conexión correcta', $tester->getDisplay());
    }

    public function testItFailsWhenTheAssistantIsNotAvailable(): void
    {
        self::bootKernel();

        $model = self::createStub(ChatModel::class);
        $model->method('reply')->willThrowException(AssistantUnavailable::notConfigured());
        self::getContainer()->set(ChatModel::class, $model);

        $tester = $this->command();

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('not configured', $tester->getDisplay());
    }

    public function testItTellsWhyTheModelCouldNotAnswer(): void
    {
        self::bootKernel();

        $model = self::createStub(ChatModel::class);
        $model->method('reply')->willThrowException(AssistantUnavailable::because(new \RuntimeException('No route to host.')));
        self::getContainer()->set(ChatModel::class, $model);

        $tester = $this->command();

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('No route to host.', $tester->getDisplay());
    }

    private function command(): CommandTester
    {
        return new CommandTester($this->application()->find('cms:assistant:check'));
    }

    private function application(): Application
    {
        return new Application(self::$kernel ?? self::bootKernel());
    }
}
