<?php
declare(strict_types=1);
namespace M17\Security;

final class Password
{
    // Precomputed hashes of a discarded random value. Never generate a hash per login attempt.
    public static function dummyHash(): string
    {
        return defined('PASSWORD_ARGON2ID') ? self::ARGON : self::BCRYPT;
    }
    private const ARGON = '$argon2id$v=19$m=65536,t=4,p=1$NzhvZGVEMVhvYi40c1VZaA$lmaGvBde2zKstPHBBaXkB6hX8v5hTgj9garEJgDATFw';
    private const BCRYPT = '$2y$10$fHCMRROmOXEjHDXLU.lk2ubjsxZOibqai/rHqTC55iDcSDwL0DVk2';

    public static function hash(string $password): string
    {
        return defined('PASSWORD_ARGON2ID')
            ? password_hash($password, PASSWORD_ARGON2ID, ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1])
            : password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
    }
}
