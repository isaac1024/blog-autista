<?php

declare(strict_types=1);

namespace Cms\Assistant\Domain;

/**
 * The model the assistant talks to, as the application knows it: the model the
 * editor chose, the conversation with what it is about, whether the editor
 * asked it to reason, and the answer it gives.
 */
interface ChatModel
{
    /**
     * @param Reasoning $reasoning whether the model may reason before answering
     */
    public function reply(Conversation $request, ModelChoice $model, Reasoning $reasoning = Reasoning::Off, ?Cancellation $cancellation = null): ModelAnswer;
}
