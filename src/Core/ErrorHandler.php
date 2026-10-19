<?php
declare(strict_types=1);

namespace Sam\Core;

use Throwable;

final class ErrorHandler
{
    private static bool $debug = false;
    private static string $logFile = '';

    public static function register(bool $debug, string $logFile): void
    {
        self::$debug = $debug;
        self::$logFile = $logFile;

        error_reporting(E_ALL);
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        ini_set('error_log', $logFile);

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            // Deprecation notices (e.g. after a PHP upgrade) are logged, never turned into a broken page.
            if ($severity & (E_DEPRECATED | E_USER_DEPRECATED)) {
                error_log("Deprecated: $message in $file:$line");
                return true;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler([self::class, 'handle']);
    }

    public static function log(Throwable $e): void
    {
        $line = sprintf(
            "[%s] %s: %s in %s:%d\n%s\n",
            date('Y-m-d H:i:s'),
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        );
        @file_put_contents(self::$logFile, $line, FILE_APPEND | LOCK_EX);
    }

    public static function handle(Throwable $e): void
    {
        $status = $e instanceof HttpException ? $e->status : 500;
        if ($status >= 500) {
            self::log($e);
        }

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $e->getMessage() . PHP_EOL);
            exit(1);
        }

        if (!headers_sent()) {
            http_response_code($status);
        }

        if (Request::current()?->wantsJson()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $status >= 500 ? t('error.server') : $e->getMessage()]);
            return;
        }

        try {
            echo View::render('error', [
                'status' => $status,
                'message' => $status >= 500 ? t('error.server') : $e->getMessage(),
                'debug' => self::$debug && $status >= 500 ? (string) $e : null,
            ]);
        } catch (Throwable $inner) {
            self::log($inner);
            echo $status >= 500 ? 'Server error' : htmlspecialchars($e->getMessage());
        }
    }
}
