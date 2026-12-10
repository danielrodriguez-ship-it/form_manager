<?php
declare(strict_types=1);
namespace M17;

final class Config
{
    public readonly string $storage;
    public readonly string $key;
    public readonly string $url;
    public readonly string $origin;
    public readonly string $base;
    public readonly array $installation;

    public function __construct()
    {
        $this->key = self::env('APP_AUTH_KEY');
        if (strlen($this->key) < 32) { throw new \RuntimeException('APP_AUTH_KEY requires at least 32 random bytes.'); }
        $url = rtrim(self::env('APP_URL'), '/');
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || !preg_match('~^(?:/[A-Za-z0-9_-]+)*$~D', $parts['path'] ?? '') || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \RuntimeException('APP_URL must be a canonical HTTPS URL with a simple optional base path.');
        }
        $this->url = $url;
        $this->base = $parts['path'] ?? '';
        $this->origin = 'https://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $storage = realpath(self::env('CCA_STORAGE'));
        if ($storage === false) { throw new \RuntimeException('CCA_STORAGE is missing.'); }
        $this->storage = $storage;
        $timezone = self::env('APP_TIMEZONE') ?: 'UTC';
        if (!in_array($timezone, \DateTimeZone::listIdentifiers(), true) && $timezone !== 'UTC') {
            throw new \RuntimeException('Invalid APP_TIMEZONE.');
        }
        $locale = self::env('APP_LOCALE') ?: 'en-GB';
        if (!in_array($locale, ['en-GB', 'en-US'], true)) { throw new \RuntimeException('Supported APP_LOCALE: en-GB, en-US.'); }
        $this->installation = [
            'name' => self::label('APP_NAME', 'M17 Forms'),
            'provider' => self::label('APP_PROVIDER', 'Orange Digital'),
            'brand_mark' => self::label('APP_BRAND_MARK', 'M', 4),
            'locale' => $locale, 'language' => 'en', 'timezone' => $timezone, 'base_path' => $this->base,
            // Capabilities describe implemented services; they cannot enable unfinished features.
            'capabilities' => ['m17' => true, 'form_catalog' => false, 'user_management' => true, 'smtp' => false],
        ];
    }

    private static function label(string $name, string $default, int $max = 80): string
    {
        $value = self::env($name) ?: $default;
        if (mb_strlen($value) > $max || preg_match('/[\x00-\x1f\x7f]/u', $value)) { throw new \RuntimeException('Invalid installation label.'); }
        return $value;
    }

    /**
     * Process environment first (tests, explicit CLI), then the private <app>/.env
     * that sits beside public/, never inside it. The shared PHP-FPM pool has no
     * per-project environment and the sandbox has no sudo to configure one.
     */
    public static function env(string $name): string
    {
        $value = getenv($name);
        if (is_string($value) && $value !== '') { return $value; }
        return self::file()[$name] ?? '';
    }

    private static function file(): array
    {
        static $values = null;
        if ($values !== null) { return $values; }
        $values = [];
        $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
        if (!is_file($path) || is_link($path)) { return $values; }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) { throw new \RuntimeException('Private .env is not readable by this process.'); }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) { continue; }
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if (preg_match('/^[A-Z][A-Z0-9_]*$/D', $key)) { $values[$key] = trim($value, "\"'"); }
        }
        return $values;
    }

    public function directory(string $name): string
    {
        if (!in_array($name, ['sessions', 'signed', 'pdf-cache'], true)) { throw new \LogicException('Invalid private directory.'); }
        $path = $this->storage . DIRECTORY_SEPARATOR . $name;
        if (is_link($path)) { throw new \RuntimeException('Private directory cannot be a symlink.'); }
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) { throw new \RuntimeException('Cannot create private directory.'); }
        if (!is_writable($path)) { throw new \RuntimeException('Private directory is not writable.'); }
        return $path;
    }
}
