<?php
declare(strict_types=1);
namespace M17\Form;

final class Contract
{
    public const DEFAULT_VERSION = 'm17-v1';
    private const PUBLISHED_HASH = 'f739fac7c9c0f0c92b6bafa2265a1cfcb0068fdd09b7d92dd9b0295c965c8032';
    private array $manifest;
    public readonly string $sha256;

    public function __construct(public readonly string $id = self::DEFAULT_VERSION, ?string $expectedHash = null)
    {
        // Provider-controlled registry. Never treat a request parameter as a file/class name.
        if ($id !== self::DEFAULT_VERSION) { throw new \RuntimeException('Unsupported form version.'); }
        $path = dirname(__DIR__, 2) . '/forms/m17/v1/manifest.json';
        $this->sha256 = hash('sha256', str_replace("\r\n", "\n", file_get_contents($path)));
        if (!hash_equals($expectedHash ?? self::PUBLISHED_HASH, $this->sha256)) {
            throw new \RuntimeException('Published form contract changed.');
        }
        $this->manifest = json_decode(file_get_contents($path), true, 128, JSON_THROW_ON_ERROR);
        foreach (array_keys($this->manifest['artifacts']) as $name) { $this->path($name); }
    }

    public function path(string $name): string
    {
        $artifact = $this->manifest['artifacts'][$name] ?? throw new \LogicException('Unknown form artifact.');
        $root = realpath(dirname(__DIR__, 2));
        $path = realpath($root . '/' . $artifact['path']);
        if ($path === false || !str_starts_with(str_replace('\\', '/', $path), str_replace('\\', '/', $root) . '/')) {
            throw new \RuntimeException('Invalid form artifact path.');
        }
        $bytes = file_get_contents($path);
        if (($artifact['normalization'] ?? '') === 'lf') { $bytes = str_replace("\r\n", "\n", $bytes); }
        if (!hash_equals($artifact['sha256'], hash('sha256', $bytes))) { throw new \RuntimeException('Form artifact integrity failed: ' . $name); }
        return $path;
    }

    public function schema(): array
    { return json_decode(file_get_contents($this->path('schema')), true, 128, JSON_THROW_ON_ERROR); }

    public function metadata(): array
    { return ['id' => $this->id, 'code' => 'm17', 'version' => 1, 'sha256' => $this->sha256]; }
}
