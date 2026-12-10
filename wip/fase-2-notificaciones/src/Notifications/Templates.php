<?php
declare(strict_types=1);
namespace M17\Notifications;

final class Templates
{
    public const VERSION = 1;
    public static function render(string $template, string $brand, string $url): array
    {
        [$subject,$text,$button]=match($template) {
            'password_reset'=>['Reset your password','A password reset was requested for your account. This link expires in 30 minutes and can be used once. If you did not request this, you can ignore this email.','Reset password'],
            'password_changed'=>['Your password was changed','Your account password was changed and existing sessions were ended. If this was not you, contact your administrator immediately.','Open workspace'],
            'ready'=>['Your application is ready to sign','Your administrator has completed the review. Sign in to review your application and sign the declaration.','Review application'],
            'reopened'=>['Your application was reopened','Your application is available for further updates. Sign in to review it.','Open application'],
            'completed'=>['Your signed document is available','Your application has been signed. Sign in to download your document from the private workspace.','Open application'],
            default=>throw new \InvalidArgumentException('Unknown notification template.')
        };
        $escape=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return ['subject'=>$subject.' | '.$brand,'text'=>$brand."\n\n".$text."\n\n".$button.': '.$url,
            'html'=>'<!doctype html><html lang="en"><body><h1>'.$escape($brand).'</h1><p>'.$escape($text).'</p><p><a href="'.$escape($url).'">'.$escape($button).'</a></p></body></html>'];
    }
}
