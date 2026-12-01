<?php

declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

/**
 * Private attachment storage outside the public web root.
 */
final class FileStorage
{
    public function __construct(private readonly string $rootPath)
    {
    }

    public function privateRoot(): string
    {
        $dir = $this->rootPath . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'attachments';
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        return $dir;
    }

    public function ticketDir(int $ticketId): string
    {
        $dir = $this->privateRoot() . DIRECTORY_SEPARATOR . 'ticket_' . $ticketId;
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        return $dir;
    }

    /**
     * Store an uploaded/temp file. Returns storage_key relative to private attachments root.
     */
    public function storeTicketFile(int $ticketId, string $tmpPath, string $originalName, bool $isUploaded = true): string
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $storedName = sprintf('%s_%s.%s', date('YmdHis'), bin2hex(random_bytes(4)), $ext !== '' ? $ext : 'bin');
        $destAbs = $this->ticketDir($ticketId) . DIRECTORY_SEPARATOR . $storedName;
        $key = 'ticket_' . $ticketId . '/' . $storedName;

        $moved = false;
        if ($isUploaded && is_uploaded_file($tmpPath)) {
            $moved = move_uploaded_file($tmpPath, $destAbs);
        } elseif (is_file($tmpPath)) {
            $moved = copy($tmpPath, $destAbs);
        }

        if (!$moved) {
            throw new RuntimeException('Failed to store attachment: ' . $originalName);
        }

        return $key;
    }

    public function absolutePath(string $storageKey): string
    {
        $key = str_replace(['\\', '..'], ['/', ''], $storageKey);
        $key = ltrim($key, '/');
        return $this->privateRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $key);
    }

    public function exists(string $storageKey): bool
    {
        $path = $this->absolutePath($storageKey);
        return is_file($path);
    }

    /**
     * Resolve path for legacy public uploads or new private keys.
     */
    public function resolveReadablePath(?string $storageKey, ?string $legacyFilePath): ?string
    {
        if ($storageKey) {
            $path = $this->absolutePath($storageKey);
            if (is_file($path)) {
                return $path;
            }
        }

        if ($legacyFilePath) {
            $legacy = $this->rootPath . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . ltrim(str_replace(['\\', '..'], ['/', ''], $legacyFilePath), '/');
            if (is_file($legacy)) {
                return $legacy;
            }
        }

        return null;
    }
}
