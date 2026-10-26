<?php
declare(strict_types=1);

use Sam\Controller\AdminController;
use Sam\Controller\AdminMailController;
use Sam\Controller\ApiController;
use Sam\Controller\PromoController;
use Sam\Controller\ProfileController;
use Sam\Controller\AuthController;
use Sam\Controller\AvatarController;
use Sam\Controller\BattlePassController;
use Sam\Controller\CabinetController;
use Sam\Controller\CaseController;
use Sam\Controller\ChatController;
use Sam\Controller\CommentController;
use Sam\Controller\GalleryController;
use Sam\Controller\GuideController;
use Sam\Controller\HomeController;
use Sam\Controller\CharacterController;
use Sam\Controller\InfoController;
use Sam\Controller\InventoryController;
use Sam\Controller\NewsController;
use Sam\Controller\RatingController;
use Sam\Controller\SocialController;
use Sam\Controller\PasswordResetController;
use Sam\Controller\SettingsController;
use Sam\Controller\TopUpController;
use Sam\Controller\ShopController;
use Sam\Controller\VipController;
use Sam\Core\Router;

return static function (Router $r): void {
    $r->get('/', [HomeController::class, 'index']);
    $r->get('/status', [HomeController::class, 'status']);
    $r->get('/lang/{code}', [HomeController::class, 'lang']);
    $r->post('/cookies', [HomeController::class, 'cookies']);
    $r->post('/api/characters/import', [ApiController::class, 'importRoles'], ['signed']);
    $r->post('/api/characters/extra', [ApiController::class, 'importExtra'], ['signed']);
    $r->get('/news', [NewsController::class, 'index']);
    $r->get('/news/{id}', [NewsController::class, 'show']);
    $r->get('/rating', [RatingController::class, 'index']);
    $r->get('/character/{server}/{id}', [CharacterController::class, 'show']);
    $r->get('/character/{server}/{id}/wallet', [CharacterController::class, 'wallet'], ['auth']);
    $r->get('/u/{id}', [ProfileController::class, 'show']);
    $r->get('/finance', [InfoController::class, 'finance']);
    $r->get('/info/{page}', [InfoController::class, 'show']);

    $r->get('/auth/google/callback', [SocialController::class, 'googleCallback']);
    $r->get('/auth/telegram/callback', [SocialController::class, 'telegramCallback']);
    $r->post('/auth/telegram/verify', [SocialController::class, 'telegramVerify']);
    $r->get('/auth/mock/{provider}', [SocialController::class, 'mock']);
    $r->post('/auth/mock/{provider}', [SocialController::class, 'mock']);
    $r->post('/auth/{provider}/unlink', [SocialController::class, 'unlink'], ['auth']);
    $r->get('/auth/{provider}', [SocialController::class, 'start']);

    $r->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $r->post('/login', [AuthController::class, 'login'], ['guest']);
    $r->get('/login/2fa', [AuthController::class, 'showTwoFactor'], ['guest']);
    $r->post('/login/2fa', [AuthController::class, 'verifyTwoFactor'], ['guest']);
    $r->get('/register', [AuthController::class, 'showRegister'], ['guest']);
    $r->post('/register', [AuthController::class, 'register'], ['guest']);
    $r->get('/verify', [AuthController::class, 'verifyEmail']);
    $r->get('/forgot', [PasswordResetController::class, 'showForgot'], ['guest']);
    $r->post('/forgot', [PasswordResetController::class, 'forgot'], ['guest']);
    $r->get('/reset', [PasswordResetController::class, 'showReset']);
    $r->post('/reset', [PasswordResetController::class, 'reset']);
    $r->post('/logout', [AuthController::class, 'logout'], ['auth']);

    $r->get('/cabinet', [CabinetController::class, 'index'], ['auth']);
    $r->post('/cabinet/resend-verification', [AuthController::class, 'resendVerification'], ['auth']);
    $r->post('/cabinet/cases/{type}', [CaseController::class, 'open'], ['auth']);
    $r->post('/cabinet/bonus-server', [CaseController::class, 'selectServer'], ['auth']);
    $r->post('/cabinet/pass/checkin', [BattlePassController::class, 'checkIn'], ['auth']);
    $r->post('/cabinet/pass/claim', [BattlePassController::class, 'claim'], ['auth']);
    $r->get('/cabinet/vip-rewards', [VipController::class, 'rewards'], ['auth']);
    $r->post('/cabinet/vip-rewards/claim', [VipController::class, 'claim'], ['auth']);
    $r->post('/cabinet/characters/sync', [CabinetController::class, 'syncCharacters'], ['auth']);
    $r->post('/cabinet/characters/add', [CabinetController::class, 'addCharacter'], ['auth']);
    $r->post('/cabinet/characters/remove', [CabinetController::class, 'removeCharacter'], ['auth']);

    $r->get('/shop', [ShopController::class, 'index'], ['auth']);
    $r->get('/shop/item/{id}', [ShopController::class, 'item'], ['auth']);
    $r->post('/shop/buy', [ShopController::class, 'buy'], ['auth']);

    $r->get('/inventory', [InventoryController::class, 'index'], ['auth']);
    $r->get('/inventory/item/{id}', [InventoryController::class, 'item'], ['auth']);
    $r->post('/inventory/sell', [InventoryController::class, 'sell'], ['auth']);
    $r->post('/inventory/send', [InventoryController::class, 'send'], ['auth']);

    $r->get('/topup', [TopUpController::class, 'index'], ['auth']);
    $r->post('/topup/agree', [TopUpController::class, 'agree'], ['auth']);
    $r->post('/topup/funpay', [TopUpController::class, 'funpay'], ['auth']);
    $r->post('/topup/paypal', [TopUpController::class, 'paypalCreate'], ['auth']);
    $r->post('/topup/monobank/check', [TopUpController::class, 'monobankCheck'], ['auth']);
    $r->get('/api/monobank/webhook', [TopUpController::class, 'monobankWebhook']);
    $r->post('/api/monobank/webhook', [TopUpController::class, 'monobankWebhook'], ['hook']);
    $r->get('/topup/paypal/return', [TopUpController::class, 'paypalReturn'], ['auth']);
    $r->get('/topup/paypal/mock', [TopUpController::class, 'paypalMock'], ['auth']);
    $r->post('/topup/paypal/mock', [TopUpController::class, 'paypalMock'], ['auth']);

    $r->get('/avatar/{id}', [AvatarController::class, 'legacy'], ['auth']);
    $r->get('/legacy-file', [AvatarController::class, 'legacyFile']);

    $r->get('/chat', [ChatController::class, 'index'], ['auth']);
    $r->get('/chat/users', [ChatController::class, 'users'], ['auth']);
    $r->get('/chat/file/{id}', [ChatController::class, 'file'], ['auth']);
    $r->post('/chat/start', [ChatController::class, 'start'], ['auth']);
    $r->post('/chat/groups', [ChatController::class, 'createGroup'], ['auth']);
    $r->post('/chat/delete', [ChatController::class, 'delete'], ['auth']);
    $r->post('/chat/translate', [ChatController::class, 'translate'], ['auth']);
    $r->get('/chat/{c}/feed', [ChatController::class, 'feed'], ['auth']);
    $r->post('/chat/{c}/send', [ChatController::class, 'send'], ['auth']);
    $r->post('/chat/{c}/members', [ChatController::class, 'members'], ['auth']);
    $r->get('/chat/{c}', [ChatController::class, 'index'], ['auth']);

    $r->get('/guides', [GuideController::class, 'index']);
    $r->get('/guides/{id}', [GuideController::class, 'show']);
    $r->get('/gallery', [GalleryController::class, 'index']);
    $r->get('/gallery/new', [GalleryController::class, 'create'], ['auth']);
    $r->post('/gallery', [GalleryController::class, 'store'], ['auth']);
    $r->get('/gallery/{id}', [GalleryController::class, 'show']);
    $r->post('/gallery/{id}/update', [GalleryController::class, 'update'], ['auth']);
    $r->post('/gallery/{id}/delete', [GalleryController::class, 'delete'], ['auth']);
    $r->post('/comments', [CommentController::class, 'add'], ['auth']);
    $r->post('/comments/delete', [CommentController::class, 'delete'], ['auth']);
    $r->post('/comments/react', [CommentController::class, 'react'], ['auth']);
    $r->post('/likes', [CommentController::class, 'like'], ['auth']);
    $r->get('/admin/guides', [GuideController::class, 'admin'], ['staff']);
    $r->post('/admin/guides/save', [GuideController::class, 'save'], ['staff']);
    $r->post('/admin/guides/delete', [GuideController::class, 'delete'], ['staff']);
    $r->get('/admin/guides/{id}', [GuideController::class, 'edit'], ['staff']);
    $r->get('/admin/gallery', [GalleryController::class, 'admin'], ['staff']);
    $r->get('/settings', [SettingsController::class, 'index'], ['auth']);
    $r->post('/settings/profile', [SettingsController::class, 'profile'], ['auth']);
    $r->post('/settings/password', [SettingsController::class, 'password'], ['auth']);
    $r->post('/settings/avatar', [SettingsController::class, 'avatar'], ['auth']);
    $r->post('/settings/avatar/pick', [SettingsController::class, 'pickAvatar'], ['auth']);
    $r->get('/admin/avatars', [AvatarController::class, 'admin'], ['staff']);
    $r->post('/admin/avatars', [AvatarController::class, 'adminToggle'], ['staff']);
    $r->post('/settings/2fa/email', [SettingsController::class, 'twoFactorEmail'], ['auth']);
    $r->post('/settings/2fa/totp', [SettingsController::class, 'totpStart'], ['auth']);
    $r->post('/settings/2fa/totp/confirm', [SettingsController::class, 'totpConfirm'], ['auth']);
    $r->post('/settings/2fa/totp/cancel', [SettingsController::class, 'totpCancel'], ['auth']);
    $r->post('/settings/2fa/off', [SettingsController::class, 'twoFactorOff'], ['auth']);

    // ---- admin panel: 'staff' = admins + moderators, 'admin' = admins only ----
    $r->get('/admin', [AdminController::class, 'dashboard'], ['staff']);
    $r->get('/admin/users', [AdminController::class, 'users'], ['staff']);
    $r->get('/admin/users/{id}', [AdminController::class, 'user'], ['staff']);
    $r->post('/admin/users/{id}', [AdminController::class, 'userAction'], ['staff']);
    $r->post('/admin/mass-cases', [AdminController::class, 'massCases'], ['admin']);
    $r->get('/admin/news', [AdminController::class, 'news'], ['admin']);
    $r->get('/admin/news/{id}', [AdminController::class, 'newsEdit'], ['admin']);
    $r->post('/admin/news/save', [AdminController::class, 'newsSave'], ['admin']);
    $r->post('/admin/news/delete', [AdminController::class, 'newsDelete'], ['admin']);
    $r->get('/admin/shop', [AdminController::class, 'shop'], ['admin']);
    $r->get('/admin/shop/{id}', [AdminController::class, 'shopEdit'], ['admin']);
    $r->post('/admin/shop/save', [AdminController::class, 'shopSave'], ['admin']);
    $r->post('/admin/shop/settings', [AdminController::class, 'shopSettings'], ['admin']);
    $r->get('/admin/deliveries', [AdminController::class, 'deliveries'], ['admin']);
    $r->post('/admin/deliveries', [AdminController::class, 'resolveDelivery'], ['admin']);
    $r->get('/admin/site', [AdminController::class, 'site'], ['admin']);
    $r->post('/admin/site', [AdminController::class, 'siteSave'], ['admin']);
    $r->post('/admin/mail-test', [AdminController::class, 'mailTest'], ['admin']);
    $r->get('/admin/payments', [AdminController::class, 'payments'], ['admin']);
    $r->get('/admin/battlepass', [BattlePassController::class, 'admin'], ['admin']);
    $r->post('/admin/battlepass', [BattlePassController::class, 'adminSave'], ['admin']);
    $r->get('/admin/vip', [VipController::class, 'admin'], ['admin']);
    $r->post('/admin/vip', [VipController::class, 'adminSave'], ['admin']);
    $r->post('/admin/payments', [AdminController::class, 'paymentsSave'], ['admin']);
    $r->get('/admin/mail', [AdminController::class, 'mail'], ['admin']);
    $r->post('/admin/mail', [AdminController::class, 'mailSend'], ['admin']);
    $r->get('/admin/game-items', [AdminController::class, 'gameItems'], ['admin']);
    $r->get('/admin/characters', [AdminController::class, 'characters'], ['admin']);
    $r->get('/admin/audit', [AdminController::class, 'audit'], ['admin']);
    $r->get('/admin/game', [AdminController::class, 'game'], ['admin']);
    $r->post('/admin/game/announce', [AdminController::class, 'gameAnnounce'], ['admin']);
    $r->post('/admin/game/announce-stop', [AdminController::class, 'gameAnnounceStop'], ['admin']);
    $r->get('/admin/pages', [InfoController::class, 'admin'], ['admin']);
    $r->post('/admin/pages', [InfoController::class, 'adminSave'], ['admin']);
    $r->post('/admin/pages/finance', [InfoController::class, 'adminFinance'], ['admin']);

    // ---- promo codes (players) ----
    $r->get('/promo', [PromoController::class, 'show'], ['auth']);
    $r->post('/promo', [PromoController::class, 'redeem'], ['auth']);

    // ---- promo codes + mass mail (admins) ----
    $r->get('/admin/promos', [AdminMailController::class, 'promos'], ['admin']);
    $r->post('/admin/promos/save', [AdminMailController::class, 'promoSave'], ['admin']);
    $r->post('/admin/promos/delete', [AdminMailController::class, 'promoDelete'], ['admin']);
    $r->post('/admin/promos/purge', [AdminMailController::class, 'promoPurge'], ['admin']);
    $r->get('/admin/promos/{code}', [AdminMailController::class, 'promoEdit'], ['admin']);
    $r->get('/admin/mass-mail', [AdminMailController::class, 'massMail'], ['admin']);
    $r->post('/admin/mass-mail', [AdminMailController::class, 'massMailCreate'], ['admin']);
    $r->post('/admin/mass-mail/control', [AdminMailController::class, 'massMailControl'], ['admin']);
};
