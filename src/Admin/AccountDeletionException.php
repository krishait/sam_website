<?php
declare(strict_types=1);

namespace Sam\Admin;

/** A refused account deletion; the message is the code (AccountDeletion::delete). */
final class AccountDeletionException extends \RuntimeException
{
}
