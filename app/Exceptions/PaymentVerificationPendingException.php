<?php

namespace App\Exceptions;

/** A retryable Chapa response: the hosted payment may not be visible yet. */
class PaymentVerificationPendingException extends PaymentException
{
}
