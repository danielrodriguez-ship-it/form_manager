<?php
declare(strict_types=1);
namespace M17\Notifications;
use M17\Config;

final class Settings
{
    public static function enabled(): bool
    { return Config::env('MAIL_ENABLED') === '1' && Config::env('MAIL_WORKER_CONFIRMED') === '1'; }

    public static function smtp(): array
    {
        $host=Config::env('SMTP_HOST'); $port=Config::env('SMTP_PORT') ?: '587';
        $tls=Config::env('SMTP_TLS') ?: 'starttls'; $from=Config::env('SMTP_FROM');
        $local=Config::env('M17_MAIL_TEST')==='1' && $host==='127.0.0.1' && $tls==='none';
        if (!preg_match('/^[a-zA-Z0-9.-]+$/D',$host) || !ctype_digit($port) || (int)$port<1 || (int)$port>65535
            || (!$local && !in_array($tls,['starttls','smtps'],true)) || !filter_var($from,FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Invalid SMTP configuration.');
        }
        $reply=Config::env('SMTP_REPLY_TO');
        if ($reply!=='' && !filter_var($reply,FILTER_VALIDATE_EMAIL)) { throw new \RuntimeException('Invalid reply address.'); }
        return ['host'=>$host,'port'=>(int)$port,'tls'=>$tls,'from'=>$from,'reply'=>$reply,
            'username'=>Config::env('SMTP_USERNAME'),'password'=>Config::env('SMTP_PASSWORD')];
    }
}
