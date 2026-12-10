<?php
declare(strict_types=1);
namespace M17\Controllers;
use M17\Support;
use M17\Http\{Request,HttpError};
use M17\Security\{Identity,Password};

final class UsersController
{
    public function __construct(private \PDO $db) {}
    public function list(array $actor): array
    {
        Identity::manager($actor);
        $q=$this->db->prepare('SELECT u.id,u.name,a.email,m.role,m.status,a.auth_version AS version FROM users u
            JOIN admins a ON a.id=u.id JOIN memberships m ON m.user_id=u.id
            WHERE m.organization_id=1 AND (m.role<>\'PROVIDER\' OR ?=\'PROVIDER\') ORDER BY u.id LIMIT 500');
        $q->execute([$actor['role']]); return ['items'=>$q->fetchAll()];
    }
    public function create(array $actor, \stdClass $body): array
    {
        Identity::manager($actor); Request::keys($body,['name','email','password','role']);
        $name=Request::string($body->name ?? null,150); $email=Request::email($body->email ?? null);
        $role=$body->role ?? '';
        if (!in_array($role,['ADMIN','OFFERER'],true)) { throw new HttpError(422,'Role must be ADMIN or OFFERER.'); }
        $hash=Password::hash($this->password($body->password ?? null));
        return Support::transaction($this->db,function() use($actor,$name,$email,$role,$hash): array {
            Identity::revalidate($this->db,$actor);
            $q=$this->db->prepare('SELECT id FROM admins WHERE email=? COLLATE NOCASE');$q->execute([$email]);
            if ($q->fetchColumn()) { throw new HttpError(409,'Email already registered.'); }
            $this->db->prepare('INSERT INTO admins(email,password_hash) VALUES (?,?)')->execute([$email,$hash]);
            $id=(string)$this->db->lastInsertId();
            $this->db->prepare('UPDATE users SET name=? WHERE id=?')->execute([$name,$id]);
            // New credentials start as inactive OFFERER (migration 007): set role and activation explicitly.
            $this->db->prepare("UPDATE memberships SET role=?,status='ACTIVE' WHERE organization_id=1 AND user_id=?")->execute([$role,$id]);
            Identity::event($this->db,$actor,'USER_CREATED',$id);
            return ['id'=>$id];
        });
    }
    public function update(array $actor,string $id,\stdClass $body): array
    {
        Identity::manager($actor);Request::keys($body,['role','status','version']);
        $role=$body->role ?? ''; $status=$body->status ?? '';$version=Request::version($body);
        if (!in_array($role,['ADMIN','OFFERER'],true)||!in_array($status,['ACTIVE','SUSPENDED'],true)) {throw new HttpError(422,'Invalid membership.');}
        return Support::transaction($this->db,function() use($actor,$id,$role,$status,$version):array {
            Identity::revalidate($this->db,$actor);
            $q=$this->db->prepare('SELECT m.*,a.auth_version FROM memberships m JOIN admins a ON a.id=m.user_id WHERE organization_id=1 AND user_id=?');$q->execute([$id]);$old=$q->fetch();
            if (!$old || $old['role']==='PROVIDER') {throw new HttpError(404,'User not found.');}
            if ($version!==$old['auth_version']) {throw new HttpError(409,'User changed. Reload before saving.');}
            if ($id===$actor['user_id']) {throw new HttpError(409,'You cannot change your own membership.');}
            if ($old['role']==='ADMIN' && $old['status']==='ACTIVE' && ($role!=='ADMIN'||$status!=='ACTIVE')
                && (int)$this->db->query("SELECT count(*) FROM memberships WHERE organization_id=1 AND role='ADMIN' AND status='ACTIVE'")->fetchColumn()<=1) {throw new HttpError(409,'At least one active administrator is required.');}
            // Only an offerer can own and sign drafts: reassign open applications before a role change.
            // Suspension stays possible; the administrator can then reassign the drafts.
            if ($old['role']==='OFFERER' && $role!=='OFFERER') {
                $open=$this->db->prepare("SELECT count(*) FROM case_ownership o JOIN applications a ON a.id=o.application_id
                    WHERE o.organization_id=1 AND o.owner_user_id=? AND a.status<>'COMPLETED'");
                $open->execute([$id]);
                if ((int)$open->fetchColumn()>0) {throw new HttpError(409,'Reassign this user\'s open applications before changing the role.');}
            }
            $this->db->prepare('UPDATE memberships SET role=?,status=? WHERE organization_id=1 AND user_id=?')->execute([$role,$status,$id]);
            $this->db->prepare('UPDATE admins SET auth_version=auth_version+1 WHERE id=?')->execute([$id]);
            Identity::event($this->db,$actor,'MEMBERSHIP_CHANGED',$id);return ['updated'=>true];
        });
    }
    public function passwordChange(array $actor,\stdClass $body):array
    {
        Identity::account($actor);Request::keys($body,['current_password','password']);
        $new=$this->password($body->password ?? null);$current=$body->current_password ?? null;
        if (!is_string($current)||strlen($current)>1024) {throw new HttpError(422,'Invalid password.');}
        $q=$this->db->prepare('SELECT password_hash FROM admins WHERE id=?');$q->execute([$actor['user_id']]);$old=$q->fetchColumn();
        if (!password_verify($current,$old)) {throw new HttpError(403,'Current password is incorrect.');}
        $hash=Password::hash($new);
        return Support::transaction($this->db,function()use($actor,$hash,$old):array{
            Identity::revalidate($this->db,$actor);
            $q=$this->db->prepare('UPDATE admins SET password_hash=?,auth_version=auth_version+1 WHERE id=? AND password_hash=?');$q->execute([$hash,$actor['user_id'],$old]);
            if ($q->rowCount()!==1) {throw new HttpError(409,'Account changed. Sign in again.');}
            Identity::event($this->db,$actor,'PASSWORD_CHANGED',$actor['user_id']);return ['updated'=>true];
        });
    }
    private function password(mixed $value):string
    {if (!is_string($value)||strlen($value)<12||strlen($value)>72) {throw new HttpError(422,'Password must contain 12 to 72 bytes.');} return $value;}
}
