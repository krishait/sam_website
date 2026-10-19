<?php
declare(strict_types=1);

namespace Sam\Domain;

/** Message is a translation key suffix: shop.err_<message>. Params go into the translation. */
final class ShopException extends \RuntimeException
{
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
