<?php
declare(strict_types=1);
namespace M17\Controllers;

use M17\{Config, Support};
use M17\Form\{Signature, Validator, Contract};
use M17\Http\{HttpError, Request};
use M17\Middleware\{Auth, Session};
use M17\Pdf\M17Pdf;
use M17\Security\Identity;
use M17\Repositories\Applications;

final class ApplicationsController
{
    private Applications $repo;
    private array $contracts = [];
    public function __construct(private \PDO $db, private Config $config, private Session $session)
    { $this->repo = new Applications($db, $config); }

    private function contract(array $row): Contract
    { return $this->contracts[$row['form_version_id'] . ':' . $row['contract_sha256']] ??= new Contract($row['form_version_id'], $row['contract_sha256']); }

    private function validator(array $row): Validator
    { return new Validator($this->contract($row)); }

    public function schema(array $actor, ?string $id): object
    {
        if ($id !== null) { Identity::application($this->db, $actor, $id); $contract = $this->contract($this->repo->get($id)); }
        elseif ($actor['type'] === 'APPLICANT' && empty($actor['user_id'])) { $contract = $this->contract($this->repo->get($actor['application_id'])); }
        else {
            Identity::cases($actor);
            $hash = $this->db->query("SELECT contract_sha256 FROM form_versions WHERE id = 'm17-v1'")->fetchColumn();
            $contract = new Contract(Contract::DEFAULT_VERSION, (string) $hash);
        }
        return json_decode(file_get_contents($contract->path('schema')), false, 128, JSON_THROW_ON_ERROR);
    }

    private function view(array $row): array
    {
        $meta = $row['signature_meta'] ? json_decode($row['signature_meta'], true, 64, JSON_THROW_ON_ERROR) : null;
        $data = json_decode($row['form_data'], false, 64, JSON_THROW_ON_ERROR);
        return array_intersect_key($row, array_flip(['id', 'reference_code', 'applicant_name', 'applicant_email',
            'status', 'completion_pct', 'version', 'created_at', 'updated_at'])) + [
            'form_data' => $data,
            'ownership' => ['user_id'=>$row['owner_user_id'], 'version'=>$row['ownership_version']],
            'completion' => $this->validator($row)->completion($data),
            'form_version' => $this->contract($row)->metadata(),
            // Role only (no officer id); ttl_seconds lets clients ignore their own clock skew.
            'lock' => ['actor' => $this->live($row) ? (str_starts_with($row['locked_by'], 'OFFICER') ? 'OFFICER' : 'APPLICANT') : null,
                'expires_at' => $this->live($row) ? gmdate('Y-m-d\TH:i:s', strtotime($row['locked_at']) + 120) . '.000Z' : null,
                'ttl_seconds' => $this->live($row) ? max(0, strtotime($row['locked_at']) + 120 - time()) : 0],
            'signature' => $meta ? array_intersect_key($meta, array_flip(['name', 'signed_at', 'accepted'])) : null,
            'pdf_available' => $row['status'] === 'COMPLETED'
        ];
    }
    private function live(array $row): bool
    { return $row['locked_by'] !== null && strtotime($row['locked_at']) > time() - 120; }
    private function label(array $actor): string
    { return $actor['type'] === 'OFFICER' ? 'OFFICER:' . $actor['id'] : 'APPLICANT'; }
    private function state(array $row, string $expected): void
    { if ($row['status'] !== $expected) { throw new HttpError(403, 'El estado de la solicitud no permite esta acción.'); } }
    private function version(array $row, \stdClass $body): void
    { if ($row['version'] !== Request::version($body)) { throw new HttpError(409, 'El registro cambió. Recarga antes de guardar.', ['version' => $row['version']]); } }
    private function owns(array $row, array $actor): void
    {
        $hash = $this->session->lockHash();
        if (!$this->live($row) || $row['locked_by'] !== $this->label($actor) || !hash_equals($row['lock_owner_hash'], $hash)) {
            throw new HttpError(409, 'No tienes el bloqueo de edición.');
        }
    }
    public function list(array $actor): array
    {
        Identity::cases($actor);
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $search = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 254);
        $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
        if ($status !== '' && !in_array($status, ['IN_PROGRESS', 'READY_TO_SIGN', 'COMPLETED'], true)) { throw new HttpError(422, 'Estado de búsqueda inválido.'); }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
        $where = " WHERE (? = '' OR applicant_name LIKE ? ESCAPE '\\' OR applicant_email LIKE ? ESCAPE '\\' OR reference_code LIKE ? ESCAPE '\\') AND (? = '' OR status = ?)";
        $scope = "id IN (SELECT application_id FROM case_ownership WHERE organization_id=1 AND (?='ADMIN' OR owner_user_id=?))";
        $where .= ' AND ' . $scope;
        $parameters = [$search, $like, $like, $like, $status, $status, $actor['role'], $actor['user_id']];
        $q = $this->db->prepare('SELECT id, reference_code, applicant_name, applicant_email, status, completion_pct, version, updated_at
            FROM applications' . $where . ' ORDER BY updated_at DESC, id DESC LIMIT 50 OFFSET ?');
        foreach ($parameters as $i => $parameter) { $q->bindValue($i + 1, $parameter); }
        $q->bindValue(9, $offset, \PDO::PARAM_INT); $q->execute();
        $items = $q->fetchAll();
        $count = $this->db->prepare('SELECT count(*) FROM applications' . $where); $count->execute($parameters);
        $counts = ['IN_PROGRESS' => 0, 'READY_TO_SIGN' => 0, 'COMPLETED' => 0];
        $totals = $this->db->prepare('SELECT status, count(*) AS total FROM applications WHERE ' . $scope . ' GROUP BY status');
        $totals->execute([$actor['role'], $actor['user_id']]);
        foreach ($totals->fetchAll() as $row) { $counts[$row['status']] = $row['total']; }
        return ['items' => $items, 'total' => (int) $count->fetchColumn(), 'counts' => $counts];
    }
    public function create(array $actor, \stdClass $body): array
    {
        Identity::cases($actor);
        Request::keys($body, ['applicant_name', 'applicant_email']);
        $name = Request::string($body->applicant_name ?? null, 300);
        $email = Request::email($actor['role'] === 'OFFERER' ? $actor['email'] : ($body->applicant_email ?? null));
        return Support::transaction($this->db, function () use ($actor, $name, $email): array {
            Identity::revalidate($this->db,$actor);
            $id = Support::uuid();
            $ref = 'M17-' . strtoupper(bin2hex(random_bytes(6)));
            $data = (object) ['q1' => (object) ['applicants' => [(object) ['name' => $name]]]];
            $this->db->prepare('INSERT INTO applications(id, reference_code, applicant_name, applicant_email, form_data) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $ref, $name, $email, Support::json($data)]);
            if ($actor['role'] === 'OFFERER') {
                $this->db->prepare('UPDATE case_ownership SET owner_user_id=? WHERE application_id=?')->execute([$actor['user_id'],$id]);
            }
            $this->repo->audit($id, $actor, 'CREATED', ['applicant_name' => ['before' => null, 'after' => $name],
                'applicant_email' => ['before' => null, 'after' => $email]]);
            return ['application' => $this->view($this->repo->get($id)), 'link' => $actor['role'] === 'ADMIN' ? $this->repo->link($id, $actor) : null];
        });
    }
    public function assignOwner(array $actor, string $id, \stdClass $body): array
    {
        Auth::officer($actor); Request::keys($body, ['user_id','version']);
        $user = $body->user_id ?? null; $version = Request::version($body);
        if (!is_int($user) || $user < 1) { throw new HttpError(422,'Select an active offerer.'); }
        return Support::transaction($this->db, function() use ($actor,$id,$user,$version): array {
            Identity::application($this->db,$actor,$id);
            $row = $this->repo->get($id);
            if ($row['ownership_version'] !== $version) { throw new HttpError(409,'Ownership changed. Reload before assigning.'); }
            // The owner is the signer and keeps the signed document: transfer drafts only (also enforced by trigger).
            if ($row['status'] !== 'IN_PROGRESS') { throw new HttpError(409,'Only draft applications can change owner. Reopen it first; signed applications keep their owner.'); }
            $q=$this->db->prepare("SELECT user_id FROM memberships WHERE organization_id=1 AND user_id=? AND role='OFFERER' AND status='ACTIVE'");
            $q->execute([$user]);
            if (!$q->fetchColumn()) { throw new HttpError(422,'Select an active offerer.'); }
            $this->db->prepare('UPDATE case_ownership SET owner_user_id=?,version=version+1 WHERE application_id=?')->execute([$user,$id]);
            // Ownership transfer ends previous link access and outstanding edit leases, recorded in the case history.
            $revoked=$this->db->prepare('UPDATE access_tokens SET revoked_at=? WHERE application_id=? AND revoked_at IS NULL');
            $revoked->execute([Support::now(),$id]);
            if ($revoked->rowCount() > 0) { $this->repo->audit($id, $actor, 'TOKEN_REVOKED', ['reason' => 'OWNER_ASSIGNED']); }
            $this->db->prepare('UPDATE applications SET locked_by=NULL,locked_at=NULL,lock_owner_hash=NULL,version=version+1 WHERE id=?')->execute([$id]);
            if ($row['locked_by'] !== null) { $this->repo->audit($id, $actor, 'LOCK_RELEASED', ['reason' => 'OWNER_ASSIGNED']); }
            Identity::event($this->db,$actor,'OWNER_ASSIGNED',(string)$user,$id);
            return $this->view($this->repo->get($id));
        });
    }
    public function get(array $actor, string $id): array
    { Identity::application($this->db, $actor, $id); return $this->view($this->repo->get($id)); }
    public function link(array $actor, string $id, \stdClass $body): array
    {
        Auth::officer($actor); Identity::application($this->db, $actor, $id); Request::keys($body, ['rotate']);
        if (isset($body->rotate) && !is_bool($body->rotate)) { throw new HttpError(422, 'rotate debe ser booleano.'); }
        return Support::transaction($this->db, function () use ($actor, $id, $body): array {
            Identity::application($this->db,$actor,$id);
            $this->repo->get($id); return $this->repo->link($id, $actor, $body->rotate ?? false);
        });
    }
    public function lock(array $actor, string $id, bool $release): array
    {
        Identity::application($this->db, $actor, $id);
        $hash = $this->session->lockHash();
        return Support::transaction($this->db, function () use ($actor, $id, $release, $hash): array {
            Identity::application($this->db, $actor, $id);
            $row = $this->repo->get($id); $this->state($row, 'IN_PROGRESS');
            if ($release) {
                if ($row['locked_by'] !== null) {
                    if ($row['locked_by'] !== $this->label($actor) || !hash_equals($row['lock_owner_hash'], $hash)) {
                        throw new HttpError(409, 'No puedes liberar el bloqueo de otra pestaña.');
                    }
                    $this->db->prepare('UPDATE applications SET locked_by = NULL, locked_at = NULL, lock_owner_hash = NULL WHERE id = ?')->execute([$id]);
                    $this->repo->audit($id, $actor, 'LOCK_RELEASED');
                }
            } else {
                $same = $row['locked_by'] === $this->label($actor) && hash_equals($row['lock_owner_hash'] ?? '', $hash);
                if ($this->live($row) && !$same) { throw new HttpError(409, 'Otra persona o pestaña está editando.', ['locked_by' => $row['locked_by']]); }
                $this->db->prepare('UPDATE applications SET locked_by = ?, locked_at = ?, lock_owner_hash = ? WHERE id = ?')
                    ->execute([$this->label($actor), Support::now(), $hash, $id]);
                if (!$same || !$this->live($row)) { $this->repo->audit($id, $actor, 'LOCK_ACQUIRED'); }
            }
            return $this->view($this->repo->get($id));
        });
    }
    public function patch(array $actor, string $id, \stdClass $body): array
    {
        Identity::application($this->db, $actor, $id); Request::keys($body, ['version', 'form_data']);
        if (!isset($body->form_data) || !$body->form_data instanceof \stdClass) { throw new HttpError(422, 'Se requiere form_data.'); }
        return Support::transaction($this->db, function () use ($actor, $id, $body): array {
            Identity::application($this->db, $actor, $id);
            $row = $this->repo->get($id); $this->state($row, 'IN_PROGRESS'); $this->owns($row, $actor); $this->version($row, $body);
            $validator = $this->validator($row);
            $validator->validate($body->form_data);
            $old = json_decode($row['form_data'], false, 64, JSON_THROW_ON_ERROR);
            // Replace each supplied question as a unit; omitted questions are preserved.
            $data = clone $old;
            foreach (get_object_vars($body->form_data) as $key => $value) { $data->$key = $value; }
            $data = $validator->normalize($data);
            $validator->validate($data);
            if (strlen(Support::json($data)) > 2097152) { throw new HttpError(413, 'El formulario supera el máximo técnico de 2 MiB.'); }
            $diff = Applications::diff($old, $data);
            // Persist any change of the stored document, not only leaf values.
            if ($diff !== [] || Support::json($old) !== Support::json($data)) {
                $name = trim($data->q1->applicants[0]->name ?? '');
                $this->db->prepare('UPDATE applications SET form_data = ?, applicant_name = ?, completion_pct = ?, version = version + 1, updated_at = ? WHERE id = ?')
                    ->execute([Support::json($data), $name, $validator->completion($data)['percentage'], Support::now(), $id]);
                $this->repo->audit($id, $actor, 'UPDATED', $diff);
            }
            return $this->view($this->repo->get($id));
        });
    }
    public function transition(array $actor, string $id, \stdClass $body, bool $ready): array
    {
        Auth::officer($actor); Identity::application($this->db, $actor, $id); Request::keys($body, ['version']);
        return Support::transaction($this->db, function () use ($actor, $id, $body, $ready): array {
            Identity::application($this->db, $actor, $id);
            $row = $this->repo->get($id); $this->state($row, $ready ? 'IN_PROGRESS' : 'READY_TO_SIGN'); $this->version($row, $body);
            if ($ready) {
                $this->owns($row, $actor);
                $completion = $this->validator($row)->completion(json_decode($row['form_data'], false, 64, JSON_THROW_ON_ERROR));
                if ($completion['percentage'] !== 100) { throw new HttpError(422, 'Faltan respuestas aplicables.', $completion); }
            }
            $this->db->prepare('UPDATE applications SET status = ?, locked_by = NULL, locked_at = NULL, lock_owner_hash = NULL,
                version = version + 1, updated_at = ? WHERE id = ?')->execute([$ready ? 'READY_TO_SIGN' : 'IN_PROGRESS', Support::now(), $id]);
            $this->repo->audit($id, $actor, $ready ? 'READY_TO_SIGN' : 'REOPENED');
            return $this->view($this->repo->get($id));
        });
    }
    /** Signer: the owner account when the case has one; otherwise the holder of a valid case link. */
    private function signer(array $row, array $actor): void
    {
        if ($actor['type'] !== 'APPLICANT') { throw new HttpError(403, 'Solo el Solicitante puede firmar.'); }
        if ($row['owner_user_id'] !== null && (string) $row['owner_user_id'] !== (string) ($actor['user_id'] ?? '')) {
            throw new HttpError(403, 'This application must be signed by its owner account.');
        }
    }
    public function sign(array $actor, string $id, \stdClass $body): array
    {
        Identity::application($this->db, $actor, $id);
        $this->signer($this->repo->get($id), $actor);
        Request::keys($body, ['version', 'accepted', 'signature_png_base64']);
        if (($body->accepted ?? false) !== true) { throw new HttpError(422, 'Debes aceptar la declaración.'); }
        $png = Signature::sanitize($body->signature_png_base64 ?? null);
        $file = null; $temporary = null;
        try {
            // READY_TO_SIGN answers are frozen by trigger, so the PDF is rendered without
            // holding SQLite's write lock; status and version are re-checked before commit.
            Identity::application($this->db, $actor, $id);
            $row = $this->repo->get($id); $this->signer($row, $actor); $this->state($row, 'READY_TO_SIGN'); $this->version($row, $body);
            $meta =['accepted' => true, 'name' => $row['applicant_name'], 'signature_png_base64' => $png,
                'signed_at' => Support::now(), 'actor_id' => $actor['id'],
                'ip' => $_SERVER['REMOTE_ADDR'] ?? '', 'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 1000)];
            $basename = $id . '-' . bin2hex(random_bytes(8)) . '.pdf';
            $file = $this->config->directory('signed') . DIRECTORY_SEPARATOR . $basename;
            $temporary = $file . '.tmp';
            (new M17Pdf($this->config))->generate($row, $meta, $temporary);
            if (!rename($temporary, $file)) { throw new \RuntimeException('Cannot finalize PDF.'); }
            $sha = hash_file('sha256', $file);
            return Support::transaction($this->db, function () use ($actor, $id, $body, $meta, $basename, $sha): array {
                Identity::application($this->db, $actor, $id);
                $current = $this->repo->get($id); $this->signer($current, $actor); $this->state($current, 'READY_TO_SIGN'); $this->version($current, $body);
                $this->db->prepare("UPDATE applications SET status = 'COMPLETED', signature_meta = ?, final_pdf_path = ?,
                    final_pdf_sha256 = ?, version = version + 1, updated_at = ? WHERE id = ?")
                    ->execute([Support::json($meta), 'signed/' . $basename, $sha, Support::now(), $id]);
                $this->repo->audit($id, $actor, 'SIGNED', ['pdf_sha256' => $sha, 'signed_at' => $meta['signed_at']]);
                return $this->view($this->repo->get($id));
            });
        } catch (\Throwable $error) {
            // Only this attempt's unpredictable paths; no previous document is touched.
            foreach ([$temporary, $file] as $path) { if ($path !== null && is_file($path)) { unlink($path); } }
            throw $error;
        }
    }
    public function audit(array $actor, string $id): array
    {
        Identity::cases($actor); Identity::application($this->db, $actor, $id); $this->repo->get($id);
        $q = $this->db->prepare('SELECT id, actor_type, actor_id, action, diff_json, created_at FROM audit_logs WHERE application_id = ? AND id > ? ORDER BY id LIMIT 100');
        $q->execute([$id, max(0, (int) ($_GET['after'] ?? 0))]);
        $rows = $q->fetchAll();
        foreach ($rows as &$row) { $row['diff'] = json_decode($row['diff_json'], false, 64, JSON_THROW_ON_ERROR); unset($row['diff_json']); if ($actor['role'] === 'OFFERER') { $row['diff'] = (object)[]; $row['actor_id'] = ''; } }
        unset($row);
        $result = ['items' => $rows];
        // audit_logs cannot hold OWNER_ASSIGNED (CHECK in 001); administrators read transfers from identity_events.
        if ($actor['role'] === 'ADMIN') {
            $owners = $this->db->prepare("SELECT id, actor_user_id, subject_user_id AS owner_user_id, created_at FROM identity_events
                WHERE application_id = ? AND action = 'OWNER_ASSIGNED' ORDER BY id");
            $owners->execute([$id]);
            $result['ownership'] = $owners->fetchAll();
        }
        return $result;
    }
    public function download(array $actor, string $id): never
    {
        Identity::application($this->db, $actor, $id); $row = $this->repo->get($id); $this->state($row, 'COMPLETED');
        $directory = realpath($this->config->directory('signed'));
        $path = realpath($this->config->storage . DIRECTORY_SEPARATOR . $row['final_pdf_path']);
        if ($path === false || dirname($path) !== $directory || !is_file($path)) { throw new HttpError(404, 'PDF no disponible.'); }
        $handle = fopen($path, 'rb');
        if ($handle === false) { throw new \RuntimeException('Cannot open private PDF.'); }
        $hash = hash_init('sha256'); hash_update_stream($hash, $handle);
        if (!hash_equals($row['final_pdf_sha256'], hash_final($hash))) { fclose($handle); throw new HttpError(409, 'No se pudo verificar la integridad del PDF.'); }
        rewind($handle);
        $this->repo->audit($id, $actor, 'PDF_DOWNLOADED');
        session_write_close();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $row['reference_code'] . '.pdf"');
        header('Content-Length: ' . fstat($handle)['size']);
        fpassthru($handle); fclose($handle); exit;
    }
}
