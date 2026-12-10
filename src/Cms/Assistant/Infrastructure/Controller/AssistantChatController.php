<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

use Cms\Assistant\Application\AssistantResponder;
use Cms\Assistant\Application\AssistantResponse;
use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Application\AssistantWarning;
use Cms\Assistant\Domain\ChatModel;
use Cms\Assistant\Domain\ModelChoice;
use Cms\Assistant\Infrastructure\Model\AvailableModels;
use Psr\Log\LoggerInterface;
use Shared\Infrastructure\RichText\TiptapRichText;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Answers a message of the assistant panel with the words of the model and
 * the changes the editor may apply, without saving anything, and tells which
 * models the panel may choose from and what each can do.
 */
final class AssistantChatController extends AbstractController
{
    public function __construct(
        private readonly ChatModel $model,
        private readonly AvailableModels $models,
        private readonly ChatInputFactory $inputs,
        private readonly TiptapRichText $tiptapRichText,
        private readonly AssistantRequestGate $gate,
        private readonly LoggerInterface $logger,
    ) {}

    #[Route('/assistant/chat', name: 'cms_assistant_chat', methods: ['POST'])]
    #[IsCsrfTokenValid('cms_assistant_chat')]
    public function __invoke(
        #[MapRequestPayload(acceptFormat: 'json')]
        ChatPayload $payload,
        Request $request,
    ): Response {
        $key = $this->getUser()?->getUserIdentifier() ?? $request->getClientIp() ?? 'anonymous';
        $requestId = $request->headers->get('X-Request-Id');
        $cancellation = $this->gate->watch($requestId);

        if ($cancellation->requested()) {
            return $this->cancelled();
        }

        if (!$this->gate->accepts($key)) {
            return new JsonResponse(['error' => 'rate_limited'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $input = $this->inputs->create($payload);

        if ([] === $this->models->all()) {
            return $this->unavailable();
        }

        $choice = $this->models->find($payload->model ?? '');

        if (null === $choice) {
            return new JsonResponse(['error' => 'unknown_model'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $reply = (new AssistantResponder($input->messages, $input->resource, $input->reasoning))($this->model, $choice, $cancellation);

            if ($reply->cancelled) {
                return $this->cancelled();
            }
        } catch (AssistantUnavailable $error) {
            $this->logger->warning('The assistant could not answer.', ['exception' => $error]);

            return $this->unavailable();
        }

        return $this->response($reply, $choice);
    }

    #[Route('/assistant/models', name: 'cms_assistant_models', methods: ['GET'])]
    public function models(): JsonResponse
    {
        $choices = $this->models->all();

        if ([] === $choices) {
            return new JsonResponse(['error' => 'unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $response = new JsonResponse(array_map(static fn (ModelChoice $choice): array => [
            'name' => $choice->name,
            'capabilities' => $choice->capabilities,
        ], $choices));
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function unavailable(): JsonResponse
    {
        return new JsonResponse(['error' => 'unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
    }

    private function cancelled(): Response
    {
        $response = new Response(null, Response::HTTP_NO_CONTENT);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function response(AssistantResponse $reply, ModelChoice $choice): JsonResponse
    {
        $actions = [];

        foreach ($reply->fieldActions as $action) {
            $actions[] = [
                'field' => $action->field,
                'kind' => 'field',
                'label' => $action->label,
                'value' => $action->value,
                'previous' => $action->previous,
                'reason' => $action->reason,
            ];
        }

        if (null !== $reply->contentAction) {
            $changes = [];

            foreach ($reply->contentAction->changes as $change) {
                $changes[] = [
                    'text' => $change->text,
                    'before' => $change->before,
                    'after' => $change->after,
                    'reason' => $change->reason,
                    'losesFormatting' => $change->losesFormatting,
                ];
            }

            $actions[] = [
                'field' => $reply->contentAction->field,
                'kind' => 'content',
                'label' => $reply->contentAction->label,
                'reason' => $reply->contentAction->reason,
                'value' => json_encode($this->tiptapRichText->toTiptap($reply->contentAction->content->toArray()), \JSON_THROW_ON_ERROR),
                'changes' => $changes,
            ];
        }

        $response = new JsonResponse([
            'model' => $choice->name,
            'reply' => $reply->text,
            'actions' => $actions,
            'warnings' => array_map(static fn (AssistantWarning $warning): string => $warning->value, $reply->warnings),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
