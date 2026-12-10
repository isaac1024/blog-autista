<?php

declare(strict_types=1);

namespace Cms\Assistant\Application;

/**
 * What could not be prepared of the answer, named so the panel tells it in
 * the words of its locale instead of receiving a sentence it cannot translate.
 */
enum AssistantWarning: string
{
    case TooMany = 'too_many';
    case Invalid = 'invalid';
    case OneContent = 'one_content';
    case NoResource = 'no_resource';
    case Field = 'field';
    case Content = 'content';
    case ContentPartial = 'content_partial';
    case Reason = 'reason';
    case Selection = 'selection';
    case NoVision = 'no_vision';
    case Image = 'image';
}
