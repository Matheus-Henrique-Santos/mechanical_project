<?php

namespace App\Exceptions;

use DomainException;

/** A change to a service reminder that is refused; the message is shown as is. */
class ReminderRuleViolation extends DomainException {}
