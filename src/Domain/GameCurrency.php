<?php
declare(strict_types=1);

namespace Sam\Domain;

/**
 * Shop items that are a game currency, sent as a letter attachment instead of a game item (Delivery).
 * itemid "<kind>:<amount>": one item = that much of the currency, e.g. "cash:1000" = 1000 diamonds per item.
 * Kinds (MailToPlayer attributes, Iweb::mail): money = gold, cash = diamonds, bindcash = bound diamonds, exp = experience,
 * vipexp = VIP experience. One letter carries as many items as fit under the game's limit for that attribute.
 */
final class GameCurrency
{
    /** kind => [MailToPlayer attribute, most per letter] */
    public const KINDS = [
        'money' => ['money', 2_000_000_000],
        'cash' => ['cash', 100_000_000],
        'bindcash' => ['bindcash', 100_000_000],
        'exp' => ['exp', 2_000_000_000],
        'vipexp' => ['attachvipexp', 100_000_000],
    ];

    /** @return array{kind: string, attr: string, amount: int, max: int}|null null when the itemid is not a currency */
    public static function parse(string $itemid): ?array
    {
        if (!preg_match('/^([a-z]+):(\d{1,10})$/', $itemid, $m) || !isset(self::KINDS[$m[1]]) || (int) $m[2] < 1) {
            return null;
        }
        [$attr, $max] = self::KINDS[$m[1]];
        return (int) $m[2] > $max ? null : ['kind' => $m[1], 'attr' => $attr, 'amount' => (int) $m[2], 'max' => $max];
    }

    public static function is(string $itemid): bool
    {
        return self::parse($itemid) !== null;
    }

    /** Items of this currency that fit in one letter. */
    public static function perLetter(array $c): int
    {
        return max(1, min(1_000_000, intdiv($c['max'], $c['amount'])));
    }

    /** "1 000 Алмази" for texts. */
    public static function label(string $kind, int $amount): string
    {
        return number($amount) . ' ' . t('gcur.' . $kind);
    }
}
