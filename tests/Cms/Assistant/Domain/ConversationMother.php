<?php

declare(strict_types=1);

namespace Cms\Tests\Assistant\Domain;

use Cms\Assistant\Domain\ChatMessage;
use Cms\Assistant\Domain\ChatRole;
use Cms\Assistant\Domain\Conversation;
use Cms\Assistant\Domain\ResourceKind;
use Cms\Assistant\Domain\ResourceSnapshot;
use Shared\Domain\RichText\RichText;
use Shared\Tests\Domain\RichText\RichTextMother;

/**
 * The conversation and the resource the assistant answers, as the panel
 * sends them for a post, an image or the whole blog.
 */
final class ConversationMother
{
    public static function post(string $message = 'Revisa este texto.'): Conversation
    {
        return new Conversation([new ChatMessage(ChatRole::User, $message)], self::postSnapshot());
    }

    public static function image(string $message = 'Revisa la imagen.'): Conversation
    {
        return new Conversation([new ChatMessage(ChatRole::User, $message)], self::imageSnapshot());
    }

    public static function general(string $message = 'Hola.'): Conversation
    {
        return new Conversation([new ChatMessage(ChatRole::User, $message)], null);
    }

    private static function postSnapshot(): ResourceSnapshot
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

    private static function imageSnapshot(): ResourceSnapshot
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
