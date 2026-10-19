<p style="margin:0 0 12px;"><?= e(t('mail.hello', ['name' => $username])) ?></p>
<p style="margin:0 0 12px;line-height:1.5;"><?= e(t('mail.new_ip_text')) ?></p>
<p style="margin:0 0 4px;"><strong>IP:</strong> <?= e($ip) ?></p>
<p style="margin:0 0 16px;font-size:12px;color:#8a8fa3;"><?= e($agent) ?></p>
<p style="margin:0;line-height:1.5;"><?= e(t('mail.new_ip_action')) ?></p>
