<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Throwable;

/**
 * Display formatting. Instants are stored and read as UTC and shown in the
 * viewer timezone (America/Sao_Paulo when the user has no preference).
 */
final class Format
{
    public static ?DateTimeImmutable $now = null;

    public static ?string $localeOverride = null;

    public static ?DateTimeZone $timezoneOverride = null;

    public static function date(mixed $value, string $style = 'datetime'): string
    {
        if ($value === null) {
            return '';
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $dateOnly)) {
            return self::locale() === 'en-US'
                ? $dateOnly[2] . '/' . $dateOnly[3] . '/' . $dateOnly[1]
                : $dateOnly[3] . '/' . $dateOnly[2] . '/' . $dateOnly[1];
        }

        $utc = self::parseUtc($raw);
        if ($utc === null) {
            return self::looksLikeIso($raw) ? '' : $raw;
        }

        $local = $utc->setTimezone(self::timezone());
        if ($style === 'relative') {
            return self::relative($utc, $local);
        }
        if ($style === 'date') {
            return self::locale() === 'en-US'
                ? $local->format('m/d/Y')
                : $local->format('d/m/Y');
        }

        return self::locale() === 'en-US'
            ? $local->format('m/d/Y h:i A')
            : $local->format('d/m/Y H:i');
    }

    public static function phone(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $hasPlus = str_starts_with($value, '+');
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return $value;
        }

        if (str_starts_with($digits, '55') && strlen($digits) >= 12 && strlen($digits) <= 13) {
            return '+55 ' . self::formatBrazil(substr($digits, 2));
        }

        if ($hasPlus) {
            return '+' . self::groupInternational($digits);
        }

        if (strlen($digits) === 11) {
            return self::formatBrazil($digits);
        }
        if (strlen($digits) === 10) {
            return sprintf(
                '(%s) %s-%s',
                substr($digits, 0, 3),
                substr($digits, 3, 3),
                substr($digits, 6, 4)
            );
        }

        return $value;
    }

    public static function timezone(): DateTimeZone
    {
        if (self::$timezoneOverride instanceof DateTimeZone) {
            return self::$timezoneOverride;
        }

        $candidate = '';
        if (isset($_COOKIE['pls_tz'])) {
            $candidate = trim((string) $_COOKIE['pls_tz']);
        } elseif (isset($_SESSION['timezone'])) {
            $candidate = trim((string) $_SESSION['timezone']);
        }
        if ($candidate !== '') {
            try {
                return new DateTimeZone($candidate);
            } catch (Exception) {
                // fall through to the team default
            }
        }

        return new DateTimeZone('America/Sao_Paulo');
    }

    public static function locale(): string
    {
        if (self::$localeOverride !== null) {
            return self::$localeOverride === 'en-US' ? 'en-US' : 'pt-BR';
        }
        $kernel = function_exists('app') ? app() : null;
        if ($kernel instanceof Kernel) {
            return $kernel->lang->locale();
        }
        $cookie = (string) ($_COOKIE['pls_lang'] ?? '');

        return $cookie === 'en-US' ? 'en-US' : 'pt-BR';
    }

    public static function resetTestState(): void
    {
        self::$now = null;
        self::$localeOverride = null;
        self::$timezoneOverride = null;
    }

    private static function parseUtc(string $raw): ?DateTimeImmutable
    {
        if (self::looksLikeIso($raw) && !preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', $raw)) {
            $raw = str_replace('T', ' ', $raw);
        }

        try {
            if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', $raw)) {
                return (new DateTimeImmutable($raw))->setTimezone(new DateTimeZone('UTC'));
            }

            return new DateTimeImmutable($raw, new DateTimeZone('UTC'));
        } catch (Throwable) {
            return null;
        }
    }

    private static function looksLikeIso(string $raw): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}(?:[T\s]\d{2}:\d{2}(?::\d{2})?)?/', $raw);
    }

    private static function relative(DateTimeImmutable $utc, DateTimeImmutable $local): string
    {
        $now = self::$now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $seconds = $now->getTimestamp() - $utc->getTimestamp();
        $abs = abs($seconds);
        $future = $seconds < 0;
        $locale = self::locale();

        if ($abs < 60) {
            return self::line('dates.relative.now', $locale === 'en-US' ? 'just now' : 'agora');
        }
        if ($abs < 3600) {
            $n = (int) max(1, round($abs / 60));
            $fallback = $locale === 'en-US'
                ? ($future ? 'in ' . $n . ' min' : $n . ' min ago')
                : ($future ? 'em ' . $n . ' min' : 'há ' . $n . ' min');

            return self::line('dates.relative.minutes', $fallback, ['n' => (string) $n]);
        }
        if ($abs < 86400) {
            $n = (int) max(1, round($abs / 3600));
            $fallback = $locale === 'en-US'
                ? ($future ? 'in ' . $n . ' h' : $n . ' h ago')
                : ($future ? 'em ' . $n . ' h' : 'há ' . $n . ' h');

            return self::line('dates.relative.hours', $fallback, ['n' => (string) $n]);
        }
        if ($abs < 7 * 86400) {
            $n = (int) max(1, round($abs / 86400));
            $fallback = $locale === 'en-US'
                ? ($future ? 'in ' . $n . ' d' : $n . ' d ago')
                : ($future ? 'em ' . $n . ' d' : 'há ' . $n . ' d');

            return self::line('dates.relative.days', $fallback, ['n' => (string) $n]);
        }

        return self::locale() === 'en-US'
            ? $local->format('m/d/Y h:i A')
            : $local->format('d/m/Y H:i');
    }

    /**
     * @param array<string, string> $replace
     */
    private static function line(string $key, string $fallback, array $replace = []): string
    {
        $text = $fallback;
        $kernel = function_exists('app') ? app() : null;
        if ($kernel instanceof Kernel && $kernel->lang->has($key)) {
            $text = $kernel->lang->get($key);
        }
        foreach ($replace as $name => $value) {
            $text = str_replace('{' . $name . '}', $value, $text);
        }

        return $text;
    }

    private static function formatBrazil(string $national): string
    {
        if (strlen($national) === 11) {
            return sprintf(
                '(%s) %s-%s',
                substr($national, 0, 2),
                substr($national, 2, 5),
                substr($national, 7, 4)
            );
        }
        if (strlen($national) === 10) {
            return sprintf(
                '(%s) %s-%s',
                substr($national, 0, 2),
                substr($national, 2, 4),
                substr($national, 6, 4)
            );
        }

        return $national;
    }

    private static function groupInternational(string $digits): string
    {
        if (str_starts_with($digits, '1') && strlen($digits) === 11) {
            return '1 ' . sprintf(
                '(%s) %s-%s',
                substr($digits, 1, 3),
                substr($digits, 4, 3),
                substr($digits, 7, 4)
            );
        }

        return trim(chunk_split($digits, 3, ' '));
    }
}
