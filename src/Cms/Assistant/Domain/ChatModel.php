<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * The model the assistant talks to, as the application knows it: the
 * conversation with what it is about, and the answer it gives.
 */
interface ChatModel
{
    public function reply(Conversation $request): ModelAnswer;
}
