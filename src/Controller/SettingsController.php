<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Account;
use Sam\Domain\AccountException;
use Sam\Domain\AvatarGallery;
use Sam\Security\Qr;
use Sam\Security\Totp;

final class SettingsController
{
    private const AVATARS_PER_PAGE = 40;

    public function index(Request $request): void
    {
        $user = Auth::user();
        $pendingSecret = Session::get('totp_setup');
        // Avatar picker: ?av=players shows other players' photos, paginated with ?ap=.
        $avTab = $request->query('av') === 'players' ? 'players' : 'stock';
        $players = $avTab === 'players' ? AvatarGallery::players() : [];
        $avPages = max(1, (int) ceil(count($players) / self::AVATARS_PER_PAGE));
        $avPage = min($avPages, max(1, (int) $request->query('ap')));
        render('settings/index', [
            'avTab' => $avTab,
            'avPage' => $avPage,
            'avPages' => $avPages,
            'stockAvatars' => AvatarGallery::stock(),
            'playerAvatars' => array_slice($players, ($avPage - 1) * self::AVATARS_PER_PAGE, self::AVATARS_PER_PAGE),
            'currentPhoto' => (string) ($user['photo'] ?? ''),
            'title' => t('settings.title'),
            'user' => $user,
            'hasPassword' => Account::hasPassword($user),
            'avatar' => Account::avatarUrl($user['photo'] ?? null, (int) $user['id']),
            'totpSecret' => $pendingSecret,
            'totpQr' => $pendingSecret ? Qr::svg(Account::totpUri($user, $pendingSecret), 4) : null,
        ]);
    }

    public function profile(Request $request): void
    {
        $this->run(fn () => Account::updateProfile(Auth::user(), $request->input('display_name'), $request->input('notify') === '1'), 'settings.saved', '#profile');
    }

    public function password(Request $request): void
    {
        $this->run(function () use ($request): void {
            Account::changePassword(Auth::user(), $request->raw('current'), $request->raw('new'), $request->raw('confirm'));
            Session::regenerate();
        }, 'settings.password_changed', '#password');
    }

    public function avatar(Request $request): void
    {
        $this->run(fn () => Account::saveAvatar(Auth::user(), $_FILES['avatar'] ?? []), 'settings.avatar_saved', '#profile');
    }

    public function pickAvatar(Request $request): void
    {
        $this->run(fn () => Account::pickAvatar(Auth::user(), $request->input('choice')), 'settings.avatar_saved', '#profile');
    }

    // ---- two-factor ----

    public function twoFactorEmail(Request $request): void
    {
        $this->run(function () use ($request): void {
            $this->requirePassword($request);
            Account::setTwoFactor(Auth::user(), 1, null);
        }, 'settings.2fa_email_on', '#security');
    }

    public function totpStart(Request $request): void
    {
        $this->run(function () use ($request): void {
            $this->requirePassword($request);
            Session::put('totp_setup', Account::newTotpSecret());
        }, null, '#security');
    }

    public function totpConfirm(Request $request): void
    {
        $secret = Session::get('totp_setup');
        $this->run(function () use ($request, $secret): void {
            if (!$secret || !Totp::verify($secret, preg_replace('/\D/', '', $request->input('code')) ?? '')) {
                throw new AccountException('totp_code');
            }
            Account::setTwoFactor(Auth::user(), 2, $secret);
            Session::forget('totp_setup');
        }, 'settings.2fa_totp_on', '#security');
    }

    public function totpCancel(Request $request): void
    {
        Session::forget('totp_setup');
        redirect('/settings#security');
    }

    public function twoFactorOff(Request $request): void
    {
        $this->run(function () use ($request): void {
            $this->requirePassword($request);
            Account::setTwoFactor(Auth::user(), 0, null);
        }, 'settings.2fa_off', '#security');
    }

    private function requirePassword(Request $request): void
    {
        $user = Auth::user();
        if (Account::hasPassword($user) && !Account::checkPassword($user, $request->raw('password'))) {
            throw new AccountException('wrong_password');
        }
    }

    private function run(callable $fn, ?string $successKey, string $anchor): never
    {
        try {
            $fn();
            if ($successKey !== null) {
                Session::flash('success', t($successKey));
            }
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect('/settings' . $anchor);
    }
}
