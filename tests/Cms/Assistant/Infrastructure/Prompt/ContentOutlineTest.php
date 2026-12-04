<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Infrastructure\Prompt\ContentOutline;
use PHPUnit\Framework\TestCase;
use Shared\Domain\RichText\RichText;
use Shared\Tests\Domain\RichText\RichTextMother;

final class ContentOutlineTest extends TestCase
{
    public function testItNumbersEveryEditableTextUnitInTheOrderTheModelEditsThem(): void
    {
        $content = RichText::fromArray(RichTextMother::stored(
            RichTextMother::heading(2, 'Título'),
            RichTextMother::paragraph('Hola ', '**mundo**'),
            [
                'type' => 'list',
                'style' => 'unordered',
                'items' => [RichTextMother::text('Uno'), RichTextMother::text('Dos')],
            ],
            [
                'type' => 'quote',
                'paragraphs' => [RichTextMother::text('Cita')],
                'source' => 'Fuente',
            ],
            RichTextMother::callout('note', 'Nota'),
            RichTextMother::table(['A', 'B'], [['', 'x']]),
            ['type' => 'image', 'id' => 'a2dd35ec-c1fc-45a3-a06d-c9f0c1b4a001'],
        ));

        self::assertSame(implode("\n", [
            '[0] Título h2: «Título»',
            '[1] Párrafo: «Hola mundo»',
            '[2] Elemento de lista (viñetas): «Uno»',
            '[3] Elemento de lista (viñetas): «Dos»',
            '[4] Cita: «Cita»',
            '[5] Aviso (note): «Nota»',
            '[6] Cabecera de tabla, columna 1: «A»',
            '[7] Cabecera de tabla, columna 2: «B»',
            '[8] Tabla, fila 1, columna 1: (vacío)',
            '[9] Tabla, fila 1, columna 2: «x»',
        ]), new ContentOutline()->outline($content));
    }

    public function testItShowsOnlyTheSelectedUnits(): void
    {
        $content = RichText::fromArray(RichTextMother::stored(
            RichTextMother::paragraph('Uno'),
            RichTextMother::paragraph('Dos'),
            RichTextMother::paragraph('Tres'),
        ));

        self::assertSame(
            "[0] Párrafo: «Uno»\n[2] Párrafo: «Tres»",
            new ContentOutline()->outline($content, [0, 2]),
        );
    }
}
