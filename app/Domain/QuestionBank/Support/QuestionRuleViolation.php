<?php

namespace App\Domain\QuestionBank\Support;

use DomainException;

/** A question-bank rule was broken. The message is written for the person using the screen. */
final class QuestionRuleViolation extends DomainException {}
