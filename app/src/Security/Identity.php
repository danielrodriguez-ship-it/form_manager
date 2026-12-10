<?php
declare(strict_types=1);
namespace M17\Security;
use M17\Http\HttpError;

final class Identity
{
    public static function actor(\PDO $db, string $id): ?array
    {
        $q = $db->prepare('SELECT a.id,a.auth_version,a.email,u.name,m.role FROM admins a JOIN users u ON u.id=a.id
            JOIN memberships m ON m.user_id=a.id WHERE a.id=? AND m.organization_id=1 AND m.status=\'ACTIVE\'');
        $q->execute([$id]); $row = $q->fetch();
        if (!$row) { return null; }
        return ['type' => $row['role'] === 'OFFERER' ? 'APPLICANT' : 'OFFICER',
            'id' => $row['role'] === 'OFFERER' ? 'user:' . $row['id'] : (string)$row['id'],
            'user_id' => (string)$row['id'], 'organization_id' => 1, 'role' => $row['role'],
            'name' => $row['name'], 'email' => $row['email'], 'auth_version' => $row['auth_version']];
    }
    public static function account(array $actor): void
    {
        if (empty($actor['user_id']) || ($actor['organization_id'] ?? null) !== 1) { throw new HttpError(403,'Account required.'); }
    }
    public static function revalidate(\PDO $db, array $actor): void
    {
        self::account($actor);
        $fresh = self::actor($db, $actor['user_id']);
        if (!$fresh || $fresh['auth_version'] !== $actor['auth_version'] || $fresh['role'] !== $actor['role']) {
            throw new HttpError(401,'Account changed. Sign in again.');
        }
    }
    public static function manager(array $actor): void
    {
        self::account($actor);
        if (!in_array($actor['role'], ['ADMIN','PROVIDER'], true)) { throw new HttpError(403,'User management is not permitted.'); }
    }
    public static function cases(array $actor): void
    {
        self::account($actor);
        if (!in_array($actor['role'], ['ADMIN','OFFERER'], true)) { throw new HttpError(403,'Case access is not permitted.'); }
    }
    public static function application(\PDO $db, array $actor, string $id): void
    {
        $q=$db->prepare('SELECT organization_id,owner_user_id FROM case_ownership WHERE application_id=?'); $q->execute([$id]); $row=$q->fetch();
        if (!$row || $row['organization_id'] !== 1) { throw new HttpError(404,'Solicitud no encontrada.'); }
        if (!empty($actor['user_id'])) {
            self::revalidate($db,$actor);
            self::cases($actor);
            if ($actor['role'] === 'ADMIN' || (string)$row['owner_user_id'] === $actor['user_id']) { return; }
        } elseif (($actor['type'] ?? '') === 'APPLICANT' && ($actor['application_id'] ?? '') === $id) {
            $token=$db->prepare('SELECT id FROM access_tokens WHERE id=? AND application_id=? AND revoked_at IS NULL AND expires_at>?');
            $token->execute([$actor['id'],$id,\M17\Support::now()]);
            if ($token->fetchColumn()) { return; }
            throw new HttpError(401,'Account changed. Sign in again.');
        }
        throw new HttpError(404,'Solicitud no encontrada.');
    }
    public static function event(\PDO $db, array $actor, string $action, ?string $subject, ?string $case = null): void
    {
        $db->prepare('INSERT INTO identity_events(organization_id,actor_user_id,subject_user_id,action,application_id) VALUES (1,?,?,?,?)')
            ->execute([$actor['user_id'] ?? null,$subject,$action,$case]);
    }
}
