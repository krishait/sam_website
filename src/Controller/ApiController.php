<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Request;
use Sam\Domain\RoleImport;
use Sam\Security\SignedRequest;

/** Endpoints for scripts on the game server; every request is HMAC-signed (route guard 'signed'). */
final class ApiController
{
    /** POST /api/characters/import?cluster=N, body: listrole CSV (gzip allowed). */
    public function importRoles(Request $request): void
    {
        $cluster = (int) $request->query('cluster');
        try {
            $body = SignedRequest::body();
            $r = RoleImport::import($cluster, $body);
            error_log(sprintf('roles import cluster %d: %s', $cluster, json_encode($r)));
            // The last list is kept (gzip) for bin/import_guilds.php and Admin → Game.
            $file = \Sam\Domain\GameExports::path($cluster, 'listrole');
            if (is_dir(dirname($file)) || @mkdir(dirname($file), 0775, true)) {
                @file_put_contents($file, str_starts_with($body, "\x1f\x8b") ? $body : (string) gzencode($body, 6));
            }
            json_response(['ok' => true] + $r);
        } catch (\RuntimeException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** POST /api/server/alert, JSON body {level, host, subject, text} (same HMAC): disk / backup alerts from the game hosts. */
    public function serverAlert(Request $request): void
    {
        try {
            $in = json_decode(SignedRequest::body(), true);
            json_response(['ok' => true] + \Sam\Admin\ServerAlerts::record(is_array($in) ? $in : []));
        } catch (\RuntimeException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** POST /api/characters/extra?cluster=N&kind=listrolemount (gzip body, same HMAC as the role import). */
    public function importExtra(Request $request): void
    {
        try {
            $lines = \Sam\Domain\GameExports::store((int) $request->query('cluster'), $request->query('kind'), SignedRequest::body());
            json_response(['ok' => true, 'lines' => $lines]);
        } catch (\RuntimeException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /** POST /api/game/events, JSON body {"events": [...]} (same HMAC): live logins, levels and top-up totals forwarded by hestia. */
    public function gameEvents(Request $request): void
    {
        try {
            $in = json_decode(SignedRequest::body(), true);
            json_response(['ok' => true] + \Sam\Domain\GameEvents::ingest(is_array($in) ? (array) ($in['events'] ?? []) : []));
        } catch (\RuntimeException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }
}
