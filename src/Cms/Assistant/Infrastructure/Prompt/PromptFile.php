<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Prompt;

use Cms\Assistant\Application\AssistantUnavailable;
use Cms\Assistant\Domain\FieldRules;
use Cms\Assistant\Domain\ResourceKind;
use Cms\Assistant\Domain\ResourceSnapshot;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads the editorial prompt of the CMS and appends the blog the assistant
 * writes for and, when there is one, the resource being edited.
 */
#[AsAlias(SystemPrompt::class)]
final readonly class PromptFile implements SystemPrompt
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/prompts/cms-assistant.md')]
        private string $path,
        #[Autowire('%kernel.project_dir%/prompts/cms-voice.md')]
        private ?string $voicePath = null,
    ) {}

    #[\Override]
    public function for(?ResourceSnapshot $resource, array $outlines, string $digest): string
    {
        if (!is_readable($this->path)) {
            throw AssistantUnavailable::promptMissing($this->path);
        }

        $prompt = file_get_contents($this->path);

        if (false === $prompt) {
            throw AssistantUnavailable::promptMissing($this->path);
        }

        $voicePath = $this->voicePath ?? \dirname($this->path).'/cms-voice.md';
        $voice = is_readable($voicePath) ? file_get_contents($voicePath) : false;

        if (false === $voice) {
            throw AssistantUnavailable::promptMissing($voicePath);
        }

        $prompt = rtrim($prompt)."\n\n".rtrim($voice);
        $context = "## Contexto del blog\n".$digest;

        if (null !== $resource) {
            $context .= "\n\n## Recurso actual\n".self::resource($resource);

            if ([] !== $outlines) {
                $context .= "\n\n### Contenido editable\n".self::contents($resource, $outlines);
            }

            $context .= "\n\n### Campos que puedes proponer\n".self::fields($resource->kind);
        }

        return rtrim($prompt)."\n\n".$context;
    }

    private static function resource(ResourceSnapshot $resource): string
    {
        $lines = ['Tipo: '.PromptLabels::kind($resource->kind)];

        foreach (PromptLabels::fields($resource->kind) as $field => $label) {
            $lines[] = \sprintf('%s: %s', $label, self::value($resource->fields[$field] ?? ''));
        }

        $lines[] = \sprintf('Etiquetas: %s', [] === $resource->tags ? '(ninguna)' : implode(', ', $resource->tags));

        return implode("\n", $lines);
    }

    /**
     * @param array<string, string> $outlines
     */
    private static function contents(ResourceSnapshot $resource, array $outlines): string
    {
        $sections = [];

        foreach ($outlines as $field => $outline) {
            $selected = $resource->selection[$field] ?? [];
            $note = [] === $selected
                ? ''
                : "\nEl editor ha seleccionado solo estos bloques: ".implode(', ', array_map(static fn (int $text): string => '['.$text.']', $selected)).'. No propongas cambios fuera de ellos.';

            $sections[] = \sprintf("#### %s (`%s`)%s\n%s", PromptLabels::content($resource->kind, $field), $field, $note, $outline);
        }

        return "\n\n".implode("\n\n", $sections);
    }

    private static function fields(ResourceKind $kind): string
    {
        $lines = [];

        foreach ($kind->actionFields() as $field) {
            $limits = FieldRules::limits($kind, $field);
            $lines[] = \sprintf('- `%s`: %s; valor completo en `value` y un `reason` concreto.', $field, self::rule($field, $limits));
        }

        foreach ($kind->contentFields() as $field) {
            $lines[] = \sprintf('- `%s`: contenido editable; usa `edits` con el número de bloque, `find`/`replace` o solo `replace`, y un `reason` en cada edición.', $field);
        }

        return implode("\n", $lines);
    }

    /**
     * @param array{min: int, max: int} $limits
     */
    private static function rule(string $field, array $limits): string
    {
        if ('slug' === $field) {
            return \sprintf('minúsculas, números y guiones simples; entre %d y %d caracteres', $limits['min'], $limits['max']);
        }

        if (0 === $limits['min']) {
            return \sprintf('hasta %d caracteres', $limits['max']);
        }

        return \sprintf('entre %d y %d caracteres', $limits['min'], $limits['max']);
    }

    private static function value(string $value): string
    {
        return '' === trim($value) ? '(ninguno)' : $value;
    }
}
