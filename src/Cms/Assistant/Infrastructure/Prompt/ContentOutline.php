<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Domain\ContentUnits;
use Shared\Domain\RichText\RichText;

/**
 * The content of a resource as the model reads it: every editable text unit,
 * numbered, with the kind of block that holds it.
 */
final readonly class ContentOutline
{
    /**
     * @param list<int> $selection the units the editor selected, or every unit when empty
     */
    public function outline(RichText $content, array $selection = []): string
    {
        $lines = [];

        foreach (ContentUnits::units($content->toArray()) as $unit) {
            if ([] !== $selection && !\in_array($unit['index'] ?? null, $selection, true)) {
                continue;
            }

            $runs = \is_array($unit['runs'] ?? null) ? $unit['runs'] : [];
            $text = implode('', array_map(
                static fn (mixed $run): string => \is_array($run) && \is_string($run['text'] ?? null) ? $run['text'] : '',
                $runs,
            ));
            $lines[] = \sprintf(
                '[%d] %s: %s',
                \is_int($unit['index'] ?? null) ? $unit['index'] : 0,
                self::label($unit),
                '' === $text ? '(vacío)' : '«'.$text.'»',
            );
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $unit
     */
    private static function label(array $unit): string
    {
        $type = \is_string($unit['type'] ?? null) ? $unit['type'] : '';

        return match ($type) {
            'paragraph' => 'Párrafo',
            'heading' => \sprintf('Título h%d', \is_int($unit['level'] ?? null) ? $unit['level'] : 2),
            'quote' => 'Cita',
            'callout' => \is_string($unit['variant'] ?? null) ? \sprintf('Aviso (%s)', $unit['variant']) : 'Aviso',
            'list' => \is_bool($unit['ordered'] ?? null) && $unit['ordered'] ? 'Elemento de lista (numerada)' : 'Elemento de lista (viñetas)',
            'table_header' => \sprintf('Cabecera de tabla, columna %d', \is_int($unit['column'] ?? null) ? $unit['column'] : 0),
            'table_cell' => \sprintf(
                'Tabla, fila %d, columna %d',
                \is_int($unit['row'] ?? null) ? $unit['row'] : 0,
                \is_int($unit['column'] ?? null) ? $unit['column'] : 0,
            ),
            default => 'Texto',
        };
    }
}
