<?php
declare(strict_types=1);
namespace App\Notifications;
use PHPMailer\PHPMailer\PHPMailer;
final class SmtpTransport implements Transport
{
    public function __construct(private array $config,private ?\Closure $factory=null){}
    public function send(array $payload):void
    {
        if(!$this->config['enabled'])throw new DeliveryError('SMTP_DISABLED',false);
        if(!filter_var($payload['recipient']??'',FILTER_VALIDATE_EMAIL))throw new DeliveryError('INVALID_RECIPIENT',false);
        try {
            $mail=$this->factory?($this->factory)():new PHPMailer(true);$mail->isSMTP();$mail->Host=$this->config['host'];$mail->Port=$this->config['port'];
            $mail->SMTPAuth=$this->config['auth'];$mail->Username=$this->config['username'];$mail->Password=$this->config['password'];
            $mail->SMTPSecure=$this->config['encryption']==='ssl'?PHPMailer::ENCRYPTION_SMTPS:PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Timeout=$this->config['timeout'];$mail->CharSet='UTF-8';$mail->SMTPDebug=0;
            $mail->setFrom($this->config['from_email'],$this->config['from_name']);$mail->addReplyTo($this->config['reply_to']);$mail->addAddress($payload['recipient']);
            $mail->Subject=mb_substr((string)($payload['title']??'jeX by DjDevs.eu'),0,190);
            $body=(string)($payload['message']??'');$safe=nl2br(htmlspecialchars($body,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'));
            $mail->isHTML();$mail->Body='<html lang="cs"><meta charset="utf-8"><body style="font-family:Arial,sans-serif;background:#f7f6fb;padding:25px"><div style="max-width:600px;margin:auto;background:white;padding:30px;border-radius:12px"><h2>jeX by DjDevs.eu</h2><p style="line-height:1.8">'.$safe.'</p></div></body></html>';
            $mail->AltBody=$body;
            if(isset($payload['attachment_bytes'],$payload['attachment_name']))$mail->addStringAttachment($payload['attachment_bytes'],$payload['attachment_name'],'base64','application/pdf');
            $mail->send();
        }catch(\PHPMailer\PHPMailer\Exception){throw new DeliveryError('SMTP_DELIVERY_FAILED');}
    }
}
