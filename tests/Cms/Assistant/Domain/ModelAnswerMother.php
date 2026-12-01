<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Domain;

use Cms\Assistant\Domain\ModelAnswer;

/**
 * The answer of the model, with the actions it prepared already taken apart.
 */
final class ModelAnswerMother
{
    /**
     * @param list<array<array-key, mixed>> $actions
     */
    public static function withActions(array $actions, string $text = 'Una respuesta.'): ModelAnswer
    {
        return new ModelAnswer($text, $actions, false);
    }

    public static function text(string $text = 'He revisado el texto.'): ModelAnswer
    {
        return new ModelAnswer($text, [], false);
    }

    public static function invalid(string $text = 'Una respuesta.'): ModelAnswer
    {
        return new ModelAnswer($text, [], true);
    }
}
