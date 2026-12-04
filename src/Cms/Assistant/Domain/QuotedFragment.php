<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * A fragment a model quotes from the text. Models often wrap it in the same
 * typographic quotes the prompt uses to show it; the stored text has none.
 */
final class QuotedFragment
{
    private const array PAIRS = ['«' => '»', '“' => '”', '‘' => '’', '"' => '"', '\'' => '\''];

    private function __construct() {}

    public static function unquote(string $fragment): string
    {
        foreach (self::PAIRS as $open => $close) {
            if (str_starts_with($fragment, $open) && str_ends_with($fragment, $close) && mb_strlen($fragment) >= 2) {
                return mb_substr($fragment, 1, -1);
            }
        }

        return $fragment;
    }
}
