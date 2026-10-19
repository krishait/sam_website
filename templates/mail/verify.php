<p style="margin:0 0 12px;"><?= e(t('mail.hello', ['name' => $username])) ?></p>
<p style="margin:0 0 20px;line-height:1.5;"><?= e(t('mail.verify_text')) ?></p>
<p style="margin:0 0 20px;text-align:center;">
    <a href="<?= e($link) ?>" style="display:inline-block;background:#e2b55a;color:#0d0f17;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:bold;"><?= e(t('mail.verify_button')) ?></a>
</p>
<p style="margin:0;font-size:12px;color:#8a8fa3;word-break:break-all;"><?= e($link) ?></p>
