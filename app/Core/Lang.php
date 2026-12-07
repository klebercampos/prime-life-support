<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Translations contributed by each module (lang/pt-BR.php, lang/en-US.php).
 */
final class Lang
{
    /** @var array<string, array<string, string>> */
    private array $lines = [];

    /**
     * @param array<string, string> $lines
     */
    public function add(string $locale, array $lines): void
    {
        foreach ($lines as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $this->lines[$locale][$key] = $value;
            }
        }
    }

    public function loadDir(string $dir): void
    {
        foreach (['pt-BR', 'en-US'] as $locale) {
            $file = $dir . DIRECTORY_SEPARATOR . $locale . '.php';
            if (!is_file($file)) {
                continue;
            }
            $lines = require $file;
            if (is_array($lines)) {
                $this->add($locale, $lines);
            }
        }
    }

    public function locale(): string
    {
        $cookie = (string) ($_COOKIE['pls_lang'] ?? '');
        return $cookie === 'en-US' ? 'en-US' : 'pt-BR';
    }

    public function get(string $key, ?string $locale = null): string
    {
        $locale ??= $this->locale();
        if (isset($this->lines[$locale][$key])) {
            return $this->lines[$locale][$key];
        }
        if ($locale !== 'pt-BR' && isset($this->lines['pt-BR'][$key])) {
            return $this->lines['pt-BR'][$key];
        }

        return $key;
    }

    public function has(string $key, ?string $locale = null): bool
    {
        $locale ??= $this->locale();

        return isset($this->lines[$locale][$key])
            || ($locale !== 'pt-BR' && isset($this->lines['pt-BR'][$key]));
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function all(): array
    {
        return $this->lines;
    }
}
