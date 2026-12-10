<?php

declare(strict_types=1);

namespace Cms\Assistant\Infrastructure\Model;

use Symfony\AI\Platform\Tool\ExecutionReference;
use Symfony\AI\Platform\Tool\Tool;

/**
 * The tool the model calls to hand over its answer. Tool calling is more
 * reliable than asking a model to write JSON as text: the arguments arrive
 * already structured, and the server validates them the same way.
 */
final class ProposeActions
{
    /**
     * @param list<array<string, mixed>> $actions
     */
    public function __invoke(string $reply, array $actions): void
    {
        // The platform only needs the reference to describe the tool; the
        // arguments are read from the call, not executed here.
    }

    public static function tool(): Tool
    {
        return new Tool(
            new ExecutionReference(self::class),
            'propose_actions',
            'Entrega al editor la respuesta y los cambios que puede aplicar.',
            self::schema(),
        );
    }

    /**
     * The same limits the server enforces. They stop a model from preparing
     * an answer that would only be refused after it has been paid for.
     *
     * @return array{
     *     type: 'object',
     *     properties: array<string, array{
     *         type: string,
     *         description: string,
     *         minLength?: int,
     *         maxLength?: int,
     *         minimum?: int,
     *         maxItems?: int,
     *         items?: array<string, mixed>,
     *         properties?: array<string, array<string, mixed>>,
     *         required?: list<string>,
     *         additionalProperties?: false
     *     }>,
     *     required: list<string>,
     *     additionalProperties: false
     * }
     */
    public static function schema(): array
    {
        $text = static fn (string $description, ?int $maxLength = null): array => [
            'type' => 'string',
            'description' => $description,
            ...(null === $maxLength ? [] : ['maxLength' => $maxLength]),
        ];
        $reason = static fn (string $description): array => $text($description, 600) + ['minLength' => 1];

        return [
            'type' => 'object',
            'properties' => [
                'reply' => $text('Lo que lee el editor, en español y sin Markdown.', 20000),
                'actions' => [
                    'type' => 'array',
                    'description' => 'Los cambios que el editor puede aplicar.',
                    'maxItems' => 10,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'field' => $text('El campo del formulario o del contenido que cambia.', 120),
                            'label' => $text('Una etiqueta breve para la tarjeta del cambio.', 120),
                            'reason' => $reason('Por qué conviene este cambio, en una frase concreta.'),
                            'value' => $text('El valor completo para un campo simple; vacío en una acción de contenido.', 20000),
                            'edits' => [
                                'type' => 'array',
                                'description' => 'Las ediciones de una acción de contenido; vacío en una acción de campo.',
                                'maxItems' => 100,
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'text' => ['type' => 'integer', 'minimum' => 0, 'description' => 'El número del bloque editable.'],
                                        'find' => $text('El fragmento exacto que se sustituye; vacío para reescribir el bloque.', 10000),
                                        'replace' => $text('El texto que queda en su lugar.', 20000),
                                        'reason' => $reason('Por qué conviene esta edición, en una frase concreta.'),
                                    ],
                                    'required' => ['text', 'find', 'replace', 'reason'],
                                    'additionalProperties' => false,
                                ],
                            ],
                        ],
                        'required' => ['field', 'label', 'reason', 'value', 'edits'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['reply', 'actions'],
            'additionalProperties' => false,
        ];
    }
}
