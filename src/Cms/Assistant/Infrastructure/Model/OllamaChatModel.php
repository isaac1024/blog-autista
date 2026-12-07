<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\ChatRole;
use Cms\Assistant\Domain\Reasoning;
use Symfony\AI\Platform\Bridge\Ollama\Factory as OllamaFactory;
use Symfony\AI\Platform\Bridge\Ollama\Ollama;
use Symfony\AI\Platform\Capability;
use Symfony\AI\Platform\Message\Content\Image;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\MessageInterface;
use Symfony\AI\Platform\Platform;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\Result\ToolCallResult;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Talks to Ollama Cloud through the Symfony AI platform, with the model and
 * the key of the server. The bridge appends /api/chat to the endpoint.
 */
final readonly class OllamaChatModel implements TextModel
{
    /**
     * How long a request may wait for the model, and how long it may take in
     * all, as a long review takes a while.
     */
    private const float TIMEOUT = 120.0;

    private const float MAX_DURATION = 180.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%env(OLLAMA_HOST)%')]
        private string $host,
        #[Autowire('%env(OLLAMA_API_KEY)%')]
        private string $apiKey,
        #[Autowire('%env(OLLAMA_MODEL)%')]
        private string $model,
        #[Autowire('%env(OLLAMA_VISION_MODEL)%')]
        private string $visionModel,
    ) {}

    #[\Override]
    public function reply(string $systemPrompt, array $messages, ?string $imagePath = null, Reasoning $reasoning = Reasoning::Off): string
    {
        if ('' === trim($this->host) || '' === trim($this->apiKey) || '' === trim($this->model)) {
            throw AssistantUnavailable::notConfigured();
        }

        /*
         * The image goes to the model that sees images, when there is one, on
         * the last message: what the editor asks about it.
         */
        $seesImage = null !== $imagePath && '' !== trim($this->visionModel);

        try {
            $result = $this->platform()->invoke(
                new Ollama($seesImage ? $this->visionModel : $this->model, self::capabilities($seesImage)),
                self::conversation($systemPrompt, $messages, $seesImage ? $imagePath : null),
                [
                    'temperature' => 0.4,
                    'think' => $reasoning->isOn(),
                    'tools' => [ProposeActions::tool()],
                ],
            );

            return self::answer($result);
        } catch (\Throwable $error) {
            throw AssistantUnavailable::because($error);
        }
    }

    private function platform(): Platform
    {
        return OllamaFactory::createPlatform(
            $this->host,
            $this->apiKey,
            $this->httpClient->withOptions(['timeout' => self::TIMEOUT, 'max_duration' => self::MAX_DURATION]),
        );
    }

    /**
     * @return list<Capability>
     */
    private static function capabilities(bool $seesImage): array
    {
        $capabilities = [
            Capability::INPUT_MESSAGES,
            Capability::OUTPUT_TEXT,
            Capability::TOOL_CALLING,
        ];

        if ($seesImage) {
            $capabilities[] = Capability::INPUT_IMAGE;
        }

        return $capabilities;
    }

    /**
     * @param list<ChatMessage> $messages
     */
    private static function conversation(string $systemPrompt, array $messages, ?string $imagePath): MessageBag
    {
        $conversation = new MessageBag(Message::forSystem($systemPrompt));
        $last = \count($messages) - 1;

        foreach ($messages as $index => $message) {
            $conversation->add(self::message($message, $last === $index ? $imagePath : null));
        }

        return $conversation;
    }

    private static function message(ChatMessage $message, ?string $imagePath): MessageInterface
    {
        if (ChatRole::User !== $message->role) {
            return Message::ofAssistant($message->content);
        }

        return null === $imagePath
            ? Message::ofUser($message->content)
            : Message::ofUser($message->content, Image::fromFile($imagePath));
    }

    /**
     * The arguments of the tool the model was asked to call, as JSON; what it
     * wrote in words when it called nothing.
     */
    private static function answer(DeferredResult $result): string
    {
        $content = $result->getResult();

        if (!$content instanceof ToolCallResult) {
            return $result->asText();
        }

        foreach ($content->getContent() as $call) {
            if ('propose_actions' === $call->getName()) {
                return json_encode($call->getArguments(), \JSON_THROW_ON_ERROR);
            }
        }

        return $result->asText();
    }
}
