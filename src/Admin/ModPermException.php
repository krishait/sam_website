<?php
declare(strict_types=1);

namespace Sam\Admin;

/** A moderator tried to reward his own account (the message is already translated). */
final class ModPermException extends \RuntimeException
{
}
