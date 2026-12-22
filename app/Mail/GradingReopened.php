<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/** Tells the grading approvers that an IT user reopened a locked carcass. */
class GradingReopened extends Mailable
{
    public function __construct(public string $subjectLine, public string $body)
    {
    }

    public function build(): static
    {
        return $this->subject($this->subjectLine)->html(nl2br(e($this->body)));
    }
}
