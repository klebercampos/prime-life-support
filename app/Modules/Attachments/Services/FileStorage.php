<?php

declare(strict_types=1);

namespace App\Modules\Attachments\Services;

use RuntimeException;

/**
 * Private attachment storage outside the public web root.
 */
final class FileStorage
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];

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
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            $ext = 'bin';
        }
        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $destAbs = $this->ticketDir($ticketId) . DIRECTORY_SEPARATOR . $storedName;
        $key = 'ticket_' . $ticketId . '/' . $storedName;

        $moved = false;
        if ($isUploaded && is_uploaded_file($tmpPath)) {
            $moved = move_uploaded_file($tmpPath, $destAbs);
        } elseif (is_file($tmpPath)) {
            $moved = copy($tmpPath, $destAbs);
        }

        if (!$moved) {
            throw new RuntimeException('Failed to store attachment');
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
     * Resolve path for private keys; legacy public uploads only as temporary fallback.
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
            $normalized = ltrim(str_replace(['\\', '..'], ['/', ''], $legacyFilePath), '/');
            if (str_starts_with($normalized, 'private/')) {
                $key = substr($normalized, strlen('private/'));
                $path = $this->absolutePath($key);
                if (is_file($path)) {
                    return $path;
                }
            }
            $legacy = $this->rootPath . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
            if (is_file($legacy)) {
                return $legacy;
            }
        }

        return null;
    }
}
