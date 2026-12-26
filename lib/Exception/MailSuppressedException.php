<?php

declare(strict_types=1);

namespace OCA\LogCheck\Exception;

/**
 * The durable outbound-mail boundary intentionally suppressed every recipient
 * for this edge. Automatic digest processing must complete the pending row
 * without retrying; synchronous test sends still surface the failure honestly.
 */
final class MailSuppressedException extends \RuntimeException
{
}
