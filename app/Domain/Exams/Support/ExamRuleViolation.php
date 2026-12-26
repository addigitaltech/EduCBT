<?php

namespace App\Domain\Exams\Support;

use DomainException;

/** An examination rule was broken. The message is written for the person using the screen; "reason" is a short code for machines. */
final class ExamRuleViolation extends DomainException
{
    public function __construct(string $message, public readonly string $reason = 'rule')
    {
        parent::__construct($message);
    }
}
