<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\ResourceKind;
use Cms\Assistant\Domain\ResourceSnapshot;
use Cms\Assistant\Infrastructure\Prompt\PromptFile;
use PHPUnit\Framework\TestCase;
use Shared\Domain\RichText\RichText;
use Shared\Tests\Domain\RichText\RichTextMother;

final class PromptFileTest extends TestCase
{
    private const string PATH = __DIR__.'/../../../../../prompts/cms-assistant.md';

    public function testItAppendsTheBlogAndTheResourceBeingEdited(): void
    {
        $prompt = new PromptFile(self::PATH)->for(self::post(), ['content' => '[0] Párrafo: «La palabara rara»'], 'Blog: blog autista');

        self::assertStringContainsString('Asistente editorial del CMS', $prompt);
        self::assertStringContainsString('Entrega la respuesta mediante la herramienta `propose_actions`', $prompt);
        self::assertStringContainsString('No incluyas en `reply` la lista de acciones', $prompt);
        self::assertStringContainsString('Guía de voz del blog', $prompt);
        self::assertStringContainsString('Como buen autista que soy', $prompt);
        self::assertStringContainsString("## Contexto del blog\nBlog: blog autista", $prompt);
        self::assertStringContainsString("## Recurso actual\nTipo: Post", $prompt);
        self::assertStringContainsString('Título: Un título', $prompt);
        self::assertStringContainsString('Etiquetas: Autismo', $prompt);
        self::assertStringContainsString('### Contenido editable', $prompt);
        self::assertStringContainsString('#### Contenido (`content`)', $prompt);
        self::assertStringContainsString('[0] Párrafo: «La palabara rara»', $prompt);
        self::assertStringContainsString('### Campos que puedes proponer', $prompt);
        self::assertStringContainsString('- `title`: entre 3 y 100 caracteres; valor completo en `value` y un `reason` concreto.', $prompt);
        self::assertStringContainsString('- `slug`: minúsculas, números y guiones simples; entre 3 y 80 caracteres; valor completo en `value` y un `reason` concreto.', $prompt);
        self::assertStringContainsString('- `meta_description`: hasta 200 caracteres; valor completo en `value` y un `reason` concreto.', $prompt);
        self::assertStringContainsString('- `content`: contenido editable', $prompt);
    }

    public function testItTellsTheLabelsOfAnImage(): void
    {
        $prompt = new PromptFile(self::PATH)->for(self::image(), ['caption' => '[0] Párrafo: «El gato»'], 'Blog: blog autista');

        self::assertSame(
            rtrim((string) file_get_contents(self::PATH))."\n\n".rtrim((string) file_get_contents(__DIR__.'/../../../../../prompts/cms-voice.md'))."\n\n## Contexto del blog\nBlog: blog autista\n\n## Recurso actual\nTipo: Imagen\nTexto alternativo: Un gato\nEtiquetas: (ninguna)\n\n### Contenido editable\n\n\n#### Pie de imagen (`caption`)\n[0] Párrafo: «El gato»\n\n### Campos que puedes proponer\n- `alt`: entre 1 y 125 caracteres; valor completo en `value` y un `reason` concreto.\n- `caption`: contenido editable; usa `edits` con el número de bloque, `find`/`replace` o solo `replace`, y un `reason` en cada edición.",
            $prompt,
        );
    }

    public function testItNamesABlankFieldAsNone(): void
    {
        $resource = new ResourceSnapshot('image-1', ResourceKind::Image, ['alt' => '   '], [], []);

        $prompt = new PromptFile(self::PATH)->for($resource, [], 'Blog: blog autista');

        self::assertStringContainsString('Texto alternativo: (ninguno)', $prompt);
    }

    public function testItTellsTheModelWhichBlocksTheEditorSelected(): void
    {
        $resource = new ResourceSnapshot(
            'post-1',
            ResourceKind::Post,
            ['title' => 'Un título'],
            [],
            ['content' => RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('La palabara rara')))],
            ['content' => [0, 2]],
        );

        $prompt = new PromptFile(self::PATH)->for($resource, ['content' => '[0] Párrafo: «La palabara rara»'], 'Blog: blog autista');

        self::assertStringContainsString('El editor ha seleccionado solo estos bloques: [0], [2]. No propongas cambios fuera de ellos.', $prompt);
    }

    public function testItRefusesAVoiceThatCannotBeRead(): void
    {
        $voice = __DIR__.'/no-such-voice.md';

        self::expectExceptionObject(AssistantUnavailable::promptMissing($voice));

        new PromptFile(self::PATH, $voice)->for(null, [], 'Blog: blog autista');
    }

    public function testItAsksForTheBlogAloneInTheGeneralChat(): void
    {
        $prompt = new PromptFile(self::PATH)->for(null, [], 'Blog: blog autista');

        self::assertStringContainsString('## Contexto del blog', $prompt);
        self::assertStringNotContainsString('## Recurso actual', $prompt);
        self::assertStringNotContainsString('### Campos que puedes proponer', $prompt);
    }

    public function testItRefusesAPromptThatCannotBeRead(): void
    {
        $path = __DIR__.'/no-such-prompt.md';

        self::expectExceptionObject(AssistantUnavailable::promptMissing($path));

        new PromptFile($path)->for(null, [], 'Blog: blog autista');
    }

    private static function post(): ResourceSnapshot
    {
        return new ResourceSnapshot(
            'post-1',
            ResourceKind::Post,
            [
                'title' => 'Un título',
                'slug' => 'un-titulo',
                'meta_description' => '',
                'section' => 'Vida diaria',
                'author' => 'Isaac',
            ],
            ['Autismo'],
            ['content' => RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('La palabara rara')))],
        );
    }

    private static function image(): ResourceSnapshot
    {
        return new ResourceSnapshot(
            'image-1',
            ResourceKind::Image,
            ['alt' => 'Un gato'],
            [],
            ['caption' => RichText::fromArray(RichTextMother::stored(RichTextMother::paragraph('El gato')))],
        );
    }
}
