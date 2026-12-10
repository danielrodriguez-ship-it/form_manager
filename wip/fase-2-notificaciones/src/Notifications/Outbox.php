<?php
declare(strict_types=1);
namespace M17\Notifications;
use M17\{Config,Support};

final class Outbox
{
    public function __construct(private \PDO $db, private Config $config) {}
    // Call within the transaction that records the business event. No network here.
    public function enqueue(string $user, string $template, string $key, string $url, ?string $case=null, ?string $reset=null, ?int $expiry=null): void
    {
        if (!Settings::enabled()) { return; }
        $q=$this->db->prepare("SELECT a.email FROM admins a JOIN memberships m ON m.user_id=a.id WHERE a.id=? AND m.organization_id=1 AND m.status='ACTIVE'");
        $q->execute([$user]);$email=$q->fetchColumn(); if (!$email) { return; }
        $body=Templates::render($template,$this->config->installation['name'],$url);
        $body['to']=$email;
        $nonce=random_bytes(12);$tag='';
        $cipher=openssl_encrypt(Support::json($body),'aes-256-gcm',$this->key(),OPENSSL_RAW_DATA,$nonce,$tag);
        if ($cipher===false) { throw new \RuntimeException('Cannot encrypt notification.'); }
        $this->db->prepare('INSERT INTO notification_outbox(id,dedupe_key,user_id,application_id,reset_id,template,template_version,payload,available_at,expires_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT(dedupe_key) DO NOTHING')
            ->execute([Support::uuid(),$key,$user,$case,$reset,$template,Templates::VERSION,base64_encode($nonce.$tag.$cipher),time(),$expiry ?? time()+86400,time()]);
    }
    public function caseEvent(array $row,string $template): void
    {
        if ($row['owner_user_id']===null) { return; }
        $this->enqueue((string)$row['owner_user_id'],$template,'case:'.$row['id'].':'.$row['version'].':'.$template.':'.$row['owner_user_id'],
            $this->config->url.'/#/applications/'.$row['id'],$row['id']);
    }
    public function decode(string $payload): array
    {
        $bytes=base64_decode($payload,true);
        if ($bytes===false || strlen($bytes)<29) { throw new \RuntimeException('Invalid notification.'); }
        $plain=openssl_decrypt(substr($bytes,28),'aes-256-gcm',$this->key(),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16));
        if ($plain===false) { throw new \RuntimeException('Invalid notification.'); }
        return json_decode($plain,true,32,JSON_THROW_ON_ERROR);
    }
    private function key(): string { return hash_hkdf('sha256',$this->config->key,32,'notification-outbox-v1'); }
}
