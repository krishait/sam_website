<p style="margin:0 0 12px;"><?= e(t('mail.hello', ['name' => $username])) ?></p>
<p style="margin:0 0 12px;line-height:1.5;"><?= e(t('chatmail.text', ['from' => $from])) ?></p>
<p style="margin:0 0 16px;padding:10px 14px;border-left:3px solid #e2b55a;background:#0d0f17;color:#e6e2d6;line-height:1.5;"><?= nl2br(e($preview), false) ?></p>
<p style="margin:0 0 20px;"><a href="<?= e($link) ?>" style="display:inline-block;padding:10px 18px;border-radius:8px;background:#e2b55a;color:#1b1407;text-decoration:none;font-weight:bold;"><?= e(t('chatmail.open')) ?></a></p>
<p style="margin:0;font-size:12px;color:#8a8fa3;line-height:1.5;"><?= e(t('chatmail.why')) ?> <a href="<?= e($off) ?>" style="color:#8a8fa3;"><?= e(t('chatmail.unsubscribe')) ?></a></p>