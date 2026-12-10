<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\ChatRole;
use Cms\Assistant\Domain\ModelChoice;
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
 * Talks to Ollama Cloud through the Symfony AI platform, with the model the
 * editor chose and the key of the server. The bridge appends /api/chat to the
 * endpoint.
 */
final readonly class OllamaChatModel implements TextModel
{
    /**
     * How long a request may wait for the model, and how long it may take in
     * all. PromptedChatModel may make a second call to repair the answer, so
     * two calls may outlast the 240 seconds the server allows.
     */
    public const float TIMEOUT = 120.0;

    public const float MAX_DURATION = 135.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%env(OLLAMA_HOST)%')]
        private string $host,
        #[Autowire('%env(OLLAMA_API_KEY)%')]
        private string $apiKey,
    ) {}

    /**
     * @param null|string $imagePath the file of the image being edited, when the model sees images
     */
    #[\Override]
    public function reply(string $systemPrompt, array $messages, ModelChoice $model, ?string $imagePath = null, Reasoning $reasoning = Reasoning::Off): string
    {
        if ('' === trim($this->host) || '' === trim($this->apiKey) || '' === trim($model->name)) {
            throw AssistantUnavailable::notConfigured();
        }

        $seesImage = null !== $imagePath;
        $options = ['temperature' => 0.4];

        if ($model->thinks()) {
            $options['think'] = $reasoning->isOn();
        }

        if ($model->callsTools()) {
            $options['tools'] = [ProposeActions::tool()];
        } else {
            // A model without tool calling still returns the same object. The
            // Ollama bridge reads the schema of this response_format and sends
            // it as the format; the server validates it either way.
            $options['response_format'] = [
                'json_schema' => [
                    'schema' => ProposeActions::schema(),
                ],
            ];
        }

        try {
            $result = $this->platform()->invoke(
                new Ollama($model->name, self::capabilities($seesImage, $model)),
                self::conversation($systemPrompt, $messages, $imagePath),
                $options,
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
    private static function capabilities(bool $seesImage, ModelChoice $model): array
    {
        $capabilities = [
            Capability::INPUT_MESSAGES,
            Capability::OUTPUT_TEXT,
        ];

        if ($model->callsTools()) {
            $capabilities[] = Capability::TOOL_CALLING;
        } else {
            $capabilities[] = Capability::OUTPUT_STRUCTURED;
        }

        if ($model->thinks()) {
            $capabilities[] = Capability::THINKING;
        }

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

        $answers = self::proposals($content);

        if ([] === $answers) {
            return $result->asText();
        }

        return 1 === \count($answers)
            ? json_encode($answers[0], \JSON_THROW_ON_ERROR)
            : self::combined($answers);
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private static function proposals(ToolCallResult $content): array
    {
        $answers = [];

        foreach ($content->getContent() as $call) {
            if ('propose_actions' === $call->getName()) {
                $answers[] = $call->getArguments();
            }
        }

        return $answers;
    }

    /**
     * A provider may split the answer over several calls. All their actions
     * are kept, and the server removes repeated ones.
     *
     * @param list<array<array-key, mixed>> $answers
     */
    private static function combined(array $answers): string
    {
        $reply = '';
        $actions = [];

        foreach ($answers as $answer) {
            if ('' === $reply && \is_string($answer['reply'] ?? null)) {
                $reply = $answer['reply'];
            }

            $actionsOfCall = $answer['actions'] ?? null;

            if (\is_array($actionsOfCall) && array_is_list($actionsOfCall)) {
                array_push($actions, ...$actionsOfCall);
            } else {
                // A malformed call must still reach the reader as invalid, not
                // disappear among the calls that were well formed.
                $actions[] = null;
            }
        }

        return json_encode(['reply' => $reply, 'actions' => $actions], \JSON_THROW_ON_ERROR);
    }
}
