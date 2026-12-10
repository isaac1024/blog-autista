<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

use Cms\Assistant\Infrastructure\Cancellation\AssistantCancellation;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Marks the request the editor stopped waiting for, so the chat does not
 * send its repair nor answer a turn the panel has already discarded.
 */
final class AssistantCancelController extends AbstractController
{
    public function __construct(private readonly AssistantCancellation $cancellations) {}

    #[Route('/assistant/cancel', name: 'cms_assistant_cancel', methods: ['POST'])]
    #[IsCsrfTokenValid('cms_assistant_cancel')]
    public function __invoke(
        #[MapRequestPayload(acceptFormat: 'json')]
        AssistantCancelPayload $payload,
    ): Response {
        if (!$this->cancellations->cancel($payload->requestId)) {
            return new JsonResponse(['error' => 'invalid_request'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $response = new Response(null, Response::HTTP_NO_CONTENT);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
