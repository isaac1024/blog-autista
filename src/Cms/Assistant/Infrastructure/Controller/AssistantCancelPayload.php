<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Controller;

/**
 * The request the panel asks to stop waiting for. It carries the CSRF token
 * of the chat, which the listener of the controller checks before this.
 */
final readonly class AssistantCancelPayload
{
    public function __construct(public string $requestId = '') {}
}
