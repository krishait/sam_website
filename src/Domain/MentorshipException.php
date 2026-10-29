<?php
declare(strict_types=1);

namespace Sam\Domain;

/** Message is a translation key suffix: mentor.err_<message>. Params go into the translation. */
final class MentorshipException extends \RuntimeException
{
    public function __construct(string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
