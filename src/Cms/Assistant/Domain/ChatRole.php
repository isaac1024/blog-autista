<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * Who said a message of the conversation: the editor or the assistant.
 */
enum ChatRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
}
