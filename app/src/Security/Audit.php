<?php
declare(strict_types=1);
namespace M17\Security;

final class Audit
{
    public static function event(\PDO $db, string $event, ?array $actor = null, ?string $subjectHash = null, ?string $subjectId = null): void
    {
        $type = in_array($actor['type'] ?? '', ['OFFICER', 'APPLICANT'], true) ? $actor['type'] : 'SYSTEM';
        $db->prepare('INSERT INTO security_events(event, actor_type, actor_id, subject_hash, subject_id) VALUES (?, ?, ?, ?, ?)')
            ->execute([$event, $type, $type === 'SYSTEM' ? null : $actor['id'], $subjectHash, $subjectId]);
    }

    /** Preserve changed fields, presence and row counts, without duplicating answers. */
    public static function changes(array $diff): array
    {
        $redact = static function (mixed $value): mixed {
            if ($value === null) { return null; }
            if (is_array($value) && array_keys($value) === ['rows'] && is_int($value['rows'])) { return $value; }
            return ['redacted' => true, 'present' => true];
        };
        foreach ($diff as &$change) {
            if (is_array($change) && array_key_exists('before', $change) && array_key_exists('after', $change)) {
                $change = ['before' => $redact($change['before']), 'after' => $redact($change['after'])];
            }
        }
        return $diff;
    }
}
