<?php

namespace App\Livewire\Concerns;

/**
 * Feedback for the last action, shown above the list until the next one. Kept on the
 * component instead of the session so it never leaks into the next page load.
 */
trait ShowsFeedback
{
    public ?string $notice = null;

    public ?string $problem = null;

    /** Counts the messages: the same text twice is still a new answer, to be shown and announced again. */
    public int $feedbackTurn = 0;

    /** The notice asks the person to do something (tell the customer, say): brought into view, as a refusal is. */
    public bool $noticeAsks = false;

    protected function say(string $message): void
    {
        $this->feedbackTurn++;
        [$this->notice, $this->problem, $this->noticeAsks] = [$message, null, false];
    }

    protected function complain(string $message): void
    {
        $this->feedbackTurn++;
        [$this->notice, $this->problem, $this->noticeAsks] = [null, $message, false];
    }
}
