<?php
declare(strict_types=1);

namespace Sam\Core;

/** A piece of ready HTML (built by the site, never from input), passed into t_html() params or echoed as is. */
final class Html implements \Stringable
{
    public function __construct(private readonly string $html)
    {
    }

    public function __toString(): string
    {
        return $this->html;
    }
}
