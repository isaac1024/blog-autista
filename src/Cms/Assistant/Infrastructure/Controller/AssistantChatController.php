<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

use Cms\Assistant\Application\AssistantResponder;
use Cms\Assistant\Application\AssistantResponse;
use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Application\AssistantWarning;
use Cms\Assistant\Domain\ChatModel;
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
 * the changes the editor may apply, without saving anything.
 */
final class AssistantChatController extends AbstractController
{
    public function __construct(
        private readonly ChatModel $model,
        private readonly ChatInputFactory $inputs,
        private readonly TiptapRichText $tiptapRichText,
        private readonly AssistantRateLimit $rateLimit,
        private readonly LoggerInterface $logger,
    ) {}

    #[Route('/assistant/chat', name: 'cms_assistant_chat', methods: ['POST'])]
    #[IsCsrfTokenValid('cms_assistant_chat')]
    public function __invoke(
        #[MapRequestPayload(acceptFormat: 'json')]
        ChatPayload $payload,
        Request $request,
    ): JsonResponse {
        $key = $this->getUser()?->getUserIdentifier() ?? $request->getClientIp() ?? 'anonymous';

        if (!$this->rateLimit->accepts($key)) {
            return new JsonResponse(['error' => 'rate_limited'], Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $input = $this->inputs->create($payload);
            $reply = new AssistantResponder($input->messages, $input->resource, $input->reasoning)($this->model);
        } catch (AssistantUnavailable $error) {
            $this->logger->warning('The assistant could not answer.', ['exception' => $error]);

            return new JsonResponse(['error' => 'unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $this->response($reply);
    }

    private function response(AssistantResponse $reply): JsonResponse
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
            'reply' => $reply->text,
            'actions' => $actions,
            'warnings' => array_map(static fn (AssistantWarning $warning): string => $warning->value, $reply->warnings),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
