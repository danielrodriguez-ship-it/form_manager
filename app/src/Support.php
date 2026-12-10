<?php
declare(strict_types=1);
namespace M17;

final class Support
{
    public static function now(): string { return gmdate('Y-m-d\TH:i:s') . '.000Z'; }
    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }
    public static function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    public static function transaction(\PDO $db, callable $work): mixed
    {
        $db->exec('BEGIN IMMEDIATE');
        try { $result = $work(); $db->exec('COMMIT'); return $result; }
        catch (\Throwable $error) { $db->exec('ROLLBACK'); throw $error; }
    }
}
