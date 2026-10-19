<p style="margin:0 0 12px;"><?= e(t('mail.hello', ['name' => $username])) ?></p>
<p style="margin:0 0 16px;line-height:1.5;"><?= e(t('mail.2fa_text')) ?></p>
<p style="margin:0 0 16px;text-align:center;font-size:32px;letter-spacing:8px;font-weight:bold;color:#e2b55a;"><?= e($code) ?></p>
<p style="margin:0;font-size:12px;color:#8a8fa3;"><?= e(t('mail.2fa_ignore')) ?></p>
