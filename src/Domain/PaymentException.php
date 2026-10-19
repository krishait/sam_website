<?php
declare(strict_types=1);

namespace Sam\Domain;

/** Message is a translation key suffix: topup.err_<message>. */
final class PaymentException extends \RuntimeException
{
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
