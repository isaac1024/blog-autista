<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * The editor stopped waiting before the answer was ready.
 */
final class AssistantCancelled extends \RuntimeException {}
