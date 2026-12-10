<?php
declare(strict_types=1);
namespace M17\Http;

final class Request
{
    public static function body(): \stdClass
    {
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            throw new HttpError(415, 'Se requiere application/json.');
        }
        $raw = file_get_contents('php://input', false, null, 0, 2097153);
        if ($raw === false || strlen($raw) > 2097152) { throw new HttpError(413, 'Solicitud demasiado grande.'); }
        try { $body = json_decode($raw, false, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new HttpError(400, 'JSON inválido.'); }
        if (!$body instanceof \stdClass) { throw new HttpError(400, 'Se requiere un objeto JSON.'); }
        return $body;
    }
    public static function keys(\stdClass $body, array $allowed): void
    {
        if (array_diff(array_keys(get_object_vars($body)), $allowed)) { throw new HttpError(422, 'Campos no permitidos.'); }
    }
    public static function string(mixed $value, int $max = 255, bool $empty = false): string
    {
        if (!is_string($value) || mb_strlen($value) > $max || (!$empty && trim($value) === '')
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $value)) {
            throw new HttpError(422, 'Texto inválido.');
        }
        return trim($value);
    }
    public static function email(mixed $value): string
    {
        $value = self::string($value, 254);
        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) { throw new HttpError(422, 'Correo inválido.'); }
        return $value;
    }
    public static function version(\stdClass $body): int
    {
        if (!isset($body->version) || !is_int($body->version) || $body->version < 1) { throw new HttpError(422, 'Se requiere la versión del registro.'); }
        return $body->version;
    }
}
