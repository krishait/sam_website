<?php
declare(strict_types=1);

namespace Sam\Domain;

/** A social post bonus refusal; the message is the lang key suffix (social.err_*). */
final class SocialBonusException extends \RuntimeException
{
}
