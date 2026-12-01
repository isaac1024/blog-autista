<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Shared\Domain\DomainError;
use Shared\Domain\RichText\InvalidRichText;

/**
 * A proposed correction that cannot be applied to the document, as it is
 * now.
 */
final class ContentEditFailed extends DomainError
{
    public static function missing(int $text): self
    {
        return new self(
            \sprintf('The text unit %d does not exist.', $text),
            'errors.assistant.edit.missing',
            ['%text%' => $text],
        );
    }

    public static function notFound(int $text, string $find): self
    {
        return new self(
            \sprintf('The text "%s" does not appear in the text unit %d.', $find, $text),
            'errors.assistant.edit.not_found',
            ['%text%' => $text, '%find%' => $find],
        );
    }

    public static function ambiguous(int $text, string $find): self
    {
        return new self(
            \sprintf('The text "%s" appears more than once in the text unit %d.', $find, $text),
            'errors.assistant.edit.ambiguous',
            ['%text%' => $text, '%find%' => $find],
        );
    }

    public static function malformed(int $text): self
    {
        return new self(
            \sprintf('The edit of the text unit %d is not valid.', $text),
            'errors.assistant.edit.malformed',
            ['%text%' => $text],
        );
    }

    public static function invalid(InvalidRichText $error): self
    {
        return new self(
            'Applying the corrections leaves a document the editor cannot store.',
            'errors.assistant.edit.invalid',
            [],
            $error,
        );
    }
}
