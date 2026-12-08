<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Console;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\ModelAnswer;
use Cms\Assistant\Infrastructure\Model\AvailableModels;
use Cms\Tests\Assistant\Infrastructure\Model\OllamaCatalog;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AssistantCheckCommandTest extends KernelTestCase
{
    public function testItPrintsWhatTheModelAnswers(): void
    {
        self::bootKernel();

        $model = self::createStub(ChatModel::class);
        $model->method('reply')->willReturn(new ModelAnswer('conexión correcta', [], false));
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, self::catalog());

        $tester = $this->command();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('conexión correcta', $tester->getDisplay());
        self::assertStringContainsString(OllamaCatalog::SEES_IMAGES, $tester->getDisplay());
    }

    public function testItFailsWhenNoModelAnswersFromOllama(): void
    {
        self::bootKernel();
        $model = self::createMock(ChatModel::class);
        $model->expects(self::never())->method('reply');
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, new AvailableModels(new MockHttpClient(new MockResponse('', ['http_code' => 503])), 'https://ollama.com', 'key', new ArrayAdapter()));

        $tester = new CommandTester($this->application()->find('cms:assistant:check'));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('No model answered', $tester->getDisplay());
    }

    public function testItFailsWhenTheAssistantIsNotAvailable(): void
    {
        self::bootKernel();

        $model = self::createStub(ChatModel::class);
        $model->method('reply')->willThrowException(AssistantUnavailable::notConfigured());
        self::getContainer()->set(ChatModel::class, $model);
        self::getContainer()->set(AvailableModels::class, self::catalog());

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
        self::getContainer()->set(AvailableModels::class, self::catalog());

        $tester = $this->command();

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('No route to host.', $tester->getDisplay());
    }

    private function command(): CommandTester
    {
        return new CommandTester($this->application()->find('cms:assistant:check'));
    }

    private static function catalog(): AvailableModels
    {
        return new AvailableModels(OllamaCatalog::client(), 'https://ollama.com', 'key', new ArrayAdapter());
    }

    private function application(): Application
    {
        return new Application(self::$kernel ?? self::bootKernel());
    }
}
