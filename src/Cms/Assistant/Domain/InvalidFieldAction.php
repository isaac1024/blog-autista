<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Shared\Domain\DomainError;

/**
 * A field of the form the assistant may fill, refused when the value does
 * not follow the rule of the field.
 */
final class InvalidFieldAction extends DomainError
{
    public static function unknown(string $field): self
    {
        return new self(
            \sprintf('The field "%s" is not one the assistant may fill.', $field),
            'errors.assistant.field.unknown',
            ['%field%' => $field],
        );
    }

    public static function tooShort(string $field, int $min): self
    {
        return new self(
            \sprintf('The value of "%s" must have at least %d characters.', $field, $min),
            'errors.assistant.field.too_short',
            ['%field%' => $field, '%min%' => $min],
        );
    }

    public static function tooLong(string $field, int $max): self
    {
        return new self(
            \sprintf('The value of "%s" must not exceed %d characters.', $field, $max),
            'errors.assistant.field.too_long',
            ['%field%' => $field, '%max%' => $max],
        );
    }

    public static function malformed(string $field, \Throwable $previous): self
    {
        return new self(
            \sprintf('The value of "%s" is not valid.', $field),
            'errors.assistant.field.malformed',
            ['%field%' => $field],
            $previous,
        );
    }
}
