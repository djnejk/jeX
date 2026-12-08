<?php
declare(strict_types=1);
namespace Tests;
use App\Notifications\{DeliveryError,HttpClient,SmtpTransport,WirePusherTransport};
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class TransportTest extends TestCase
{
    private function config():array{return require dirname(__DIR__).'/config.example.php';}
    public function testSmtpBuildsRealMimeWithCzechTextEscapingAndPrivatePdfAttachment():void
    {
        $config=$this->config()['smtp'];$config['enabled']=true;$config['host']='smtp.test.invalid';$config['username']='fixture-user';$config['password']='fixture-secret';
        $mail=new class(true) extends PHPMailer{public string $captured='';public function send(){if(!$this->preSend())throw new \RuntimeException('MIME generation failed');$this->captured=$this->getSentMIMEMessage();return true;}};
        (new SmtpTransport($config,fn()=>$mail))->send(['recipient'=>'recipient@example.com','title'=>'Žluťoučký kůň','message'=>'Česká zpráva <script>alert(1)</script>', 'attachment_bytes'=>'%PDF-1.4 fixture','attachment_name'=>'faktura.pdf']);
        self::assertSame('smtp',$mail->Mailer);self::assertSame('UTF-8',$mail->CharSet);self::assertSame('smtp.test.invalid',$mail->Host);self::assertSame(PHPMailer::ENCRYPTION_SMTPS,$mail->SMTPSecure);self::assertSame(30,$mail->Timeout);self::assertSame(0,$mail->SMTPDebug);self::assertTrue($mail->SMTPAuth);self::assertSame('Žluťoučký kůň',$mail->Subject);self::assertStringContainsString('&lt;script&gt;',$mail->Body);self::assertStringNotContainsString('<script>',$mail->Body);self::assertSame('Česká zpráva <script>alert(1)</script>',$mail->AltBody);self::assertSame('recipient@example.com',$mail->getToAddresses()[0][0]);self::assertCount(1,$mail->getReplyToAddresses());self::assertStringContainsString('Content-Type: multipart/mixed',$mail->captured);self::assertStringContainsString('Content-Type: application/pdf',$mail->captured);self::assertStringContainsString('faktura.pdf',$mail->captured);self::assertStringContainsString(base64_encode('%PDF-1.4 fixture'),$mail->captured);self::assertStringNotContainsString('fixture-secret',$mail->captured);
    }
    public function testStartTlsAndSafeSmtpFailureCodes():void
    {
        $config=$this->config()['smtp'];$config['enabled']=true;$config['encryption']='tls';$config['port']=587;
        $mail=new class(true) extends PHPMailer{public function send(){throw new \PHPMailer\PHPMailer\Exception('Sensitive provider failure with credentials');}};
        try{(new SmtpTransport($config,fn()=>$mail))->send(['recipient'=>'recipient@example.com','message'=>'Body']);self::fail('Expected SMTP error');}catch(DeliveryError $e){self::assertSame('SMTP_DELIVERY_FAILED',$e->safeCode);self::assertTrue($e->retryable);self::assertStringNotContainsString('credentials',$e->getMessage());}self::assertSame(PHPMailer::ENCRYPTION_STARTTLS,$mail->SMTPSecure);self::assertSame(587,$mail->Port);
        $factory=fn()=>throw new \LogicException('Must not construct mailer for disabled or invalid input');$config['enabled']=false;
        try{(new SmtpTransport($config,$factory))->send(['recipient'=>'recipient@example.com']);self::fail('Disabled transport');}catch(DeliveryError $e){self::assertSame('SMTP_DISABLED',$e->safeCode);self::assertFalse($e->retryable);}
        $config['enabled']=true;try{(new SmtpTransport($config,$factory))->send(['recipient'=>"bad\r\nBcc: other@example.com"]);self::fail('Recipient injection');}catch(DeliveryError $e){self::assertSame('INVALID_RECIPIENT',$e->safeCode);self::assertFalse($e->retryable);}
    }
    public function testPushUsesHttpsRfc3986AndBoundedUnicodeContent():void
    {
        $config=$this->config()['wirepusher'];$config['enabled']=true;$config['id']='fixture-id';
        $http=new class implements HttpClient{public string $url='';public int $timeout=0;public function get(string $url,int $timeout):array{$this->url=$url;$this->timeout=$timeout;return ['status'=>200,'body'=>'OK'];}};
        (new WirePusherTransport($config,$http))->send(['title'=>str_repeat('Ž',110),'message'=>'A&B + otázka? '.str_repeat('č',1100)]);self::assertStringStartsWith('https://wirepusher.com/send?',$http->url);self::assertStringContainsString('%26',$http->url);self::assertStringContainsString('%20',$http->url);self::assertStringNotContainsString('+',$http->url);parse_str(parse_url($http->url,PHP_URL_QUERY),$query);self::assertSame('fixture-id',$query['id']);self::assertSame(100,mb_strlen($query['title']));self::assertSame(1000,mb_strlen($query['message']));self::assertSame(15,$http->timeout);self::assertSame('jex',$query['type']);
    }
    public static function pushFailures():array{return [[false,0,'PUSH_NETWORK_ERROR',true],['rate limited',429,'PUSH_HTTP_429',true],['failure',503,'PUSH_HTTP_503',true],['bad request',400,'PUSH_HTTP_400',false],['unauthorized',401,'PUSH_HTTP_401',false],['redirect',302,'PUSH_HTTP_302',false],['',200,'PUSH_EMPTY_RESPONSE',true]];}
    #[DataProvider('pushFailures')]
    public function testPushFailureClassification(string|false $body,int $status,string $code,bool $retry):void
    {
        $config=$this->config()['wirepusher'];$config['enabled']=true;$http=new class($body,$status) implements HttpClient{public function __construct(private string|false $body,private int $status){}public function get(string $url,int $timeout):array{return ['body'=>$this->body,'status'=>$this->status];}};
        try{(new WirePusherTransport($config,$http))->send(['message'=>'Private body']);self::fail('Expected error');}catch(DeliveryError $e){self::assertSame($code,$e->safeCode);self::assertSame($retry,$e->retryable);self::assertStringNotContainsString('Private body',$e->getMessage());}
    }
    public function testPushDisabledAndEndpointRestrictionPreventHttpCalls():void
    {
        $http=new class implements HttpClient{public function get(string $url,int $timeout):array{throw new \LogicException('No HTTP allowed');}};$config=$this->config()['wirepusher'];
        try{(new WirePusherTransport($config,$http))->send([]);self::fail('Disabled');}catch(DeliveryError $e){self::assertSame('PUSH_DISABLED',$e->safeCode);self::assertFalse($e->retryable);}
        $config['enabled']=true;$config['endpoint']='http://127.0.0.1/private';try{(new WirePusherTransport($config,$http))->send([]);self::fail('Endpoint');}catch(DeliveryError $e){self::assertSame('PUSH_ENDPOINT_INVALID',$e->safeCode);self::assertFalse($e->retryable);}
    }
    public function testCurlErrorsBecomeSafeActionableCodesWithoutLeakingDeviceUrl():void
    {
        $config=$this->config()['wirepusher'];$config['enabled']=true;
        foreach([[60,'PUSH_TLS_CERTIFICATE_ERROR',false],[77,'PUSH_TLS_CERTIFICATE_ERROR',false],[6,'PUSH_DNS_ERROR',true],[28,'PUSH_TIMEOUT',true],[7,'PUSH_CONNECT_ERROR',true],[35,'PUSH_TLS_HANDSHAKE_ERROR',true]]as[$errno,$code,$retry]){
            $http=new class($errno) implements HttpClient{public function __construct(private int $errno){}public function get(string $url,int $timeout):array{return ['status'=>0,'body'=>false,'errno'=>$this->errno];}};
            try{(new WirePusherTransport($config,$http))->send(['message'=>'PRIVATE']);self::fail('Expected network failure');}catch(DeliveryError $e){self::assertSame($code,$e->safeCode);self::assertSame($retry,$e->retryable);self::assertStringNotContainsString('https://',$e->getMessage());}
        }
    }
}
