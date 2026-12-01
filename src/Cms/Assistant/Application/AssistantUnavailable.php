<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

/**
 * The assistant could not be reached, or is not configured.
 */
final class AssistantUnavailable extends \RuntimeException
{
    public static function because(\Throwable $previous): self
    {
        return new self('The assistant is not available.', 0, $previous);
    }

    public static function notConfigured(): self
    {
        return new self('The assistant is not configured: the endpoint, the model or the API key is missing.');
    }

    public static function promptMissing(string $path): self
    {
        return new self(\sprintf('The assistant prompt "%s" is not readable.', $path));
    }
}
