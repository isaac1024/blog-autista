<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * Whether the editor asked the model to reason before answering.
 */
enum Reasoning
{
    case Off;
    case On;

    public function isOn(): bool
    {
        return self::On === $this;
    }
}
