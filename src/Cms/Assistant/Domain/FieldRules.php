<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

use Cms\Shared\Domain\Seo;
use Cms\Shared\Domain\Slug;
use Shared\Domain\DomainError;

/**
 * What the assistant may put in a field of the form, checked by the same
 * rules the editor follows: the title or name, the slug, the meta
 * description, the alternative text of an image and the summary of an
 * external resource.
 */
final class FieldRules
{
    private const int TITLE_MIN = 3;

    private const int TITLE_MAX = 100;

    private const int EXTERNAL_TITLE_MIN = 3;

    private const int EXTERNAL_TITLE_MAX = 200;

    private const int TERM_NAME_MIN = 3;

    private const int TERM_NAME_MAX = 60;

    private const int AUTHOR_NAME_MIN = 3;

    private const int AUTHOR_NAME_MAX = 100;

    private const int ALT_MAX = 125;

    private const int SUMMARY_MAX = 300;

    private function __construct() {}

    public static function allows(ResourceKind $kind, string $field): bool
    {
        return \in_array($field, $kind->actionFields(), true);
    }

    public static function known(string $field): bool
    {
        return ResourceKind::knowsField($field);
    }

    /**
     * @throws InvalidFieldAction when the field is not one it may fill, or the value breaks its rule
     */
    public static function normalize(ResourceKind $kind, string $field, string $value): string
    {
        $limits = self::limits($kind, $field);
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        if ('slug' === $field) {
            try {
                new Slug($value);
            } catch (DomainError $error) {
                throw InvalidFieldAction::malformed($field, $error);
            }
        }

        $length = mb_strlen($value);

        if ($length < $limits['min']) {
            throw InvalidFieldAction::tooShort($field, $limits['min']);
        }

        if ($length > $limits['max']) {
            throw InvalidFieldAction::tooLong($field, $limits['max']);
        }

        return $value;
    }

    /**
     * The number of characters a field of the kind takes.
     *
     * @return array{min: int, max: int}
     */
    public static function limits(ResourceKind $kind, string $field): array
    {
        if (!self::allows($kind, $field)) {
            throw InvalidFieldAction::unknown($field);
        }

        return match ($field) {
            'title' => ResourceKind::External === $kind
                ? ['min' => self::EXTERNAL_TITLE_MIN, 'max' => self::EXTERNAL_TITLE_MAX]
                : ['min' => self::TITLE_MIN, 'max' => self::TITLE_MAX],
            'name' => ResourceKind::Author === $kind
                ? ['min' => self::AUTHOR_NAME_MIN, 'max' => self::AUTHOR_NAME_MAX]
                : ['min' => self::TERM_NAME_MIN, 'max' => self::TERM_NAME_MAX],
            'slug' => ['min' => Slug::MIN_LENGTH, 'max' => Slug::MAX_LENGTH],
            'meta_description' => ['min' => 0, 'max' => Seo::DESCRIPTION_MAX_LENGTH],
            'alt' => ['min' => 1, 'max' => self::ALT_MAX],
            'summary' => ['min' => 0, 'max' => self::SUMMARY_MAX],
            default => throw InvalidFieldAction::unknown($field),
        };
    }
}
