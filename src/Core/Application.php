<?php
declare(strict_types=1);
namespace App\Core;

use App\Auth\AuthService;

final class Application
{
    public const PAGES=[
        'dashboard'=>'Přehled','inbox'=>'Inbox','tasks'=>'Úkoly','notes'=>'Poznámky',
        'calendar'=>'Kalendář','school'=>'Škola','projects'=>'Projekty','orders'=>'Zakázky',
        'clients'=>'Klienti','invoices'=>'Faktury','history'=>'Historie','settings'=>'Nastavení',
    ];
    private Database $db;
    private AuthService $auth;
    private Router $router;
    private string $requestId;
    public function __construct(private array $config,private string $root){$this->requestId=bin2hex(random_bytes(8));}
    public function handle():void
    {
        $this->headers();$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
        $api=str_starts_with($path,'/api/');$level=ob_get_level();ob_start();
        try{
            if((int)($_SERVER['CONTENT_LENGTH']??0)>262144)throw new HttpError(413,'Požadavek je příliš velký.');
            $this->db=new Database($this->config['database']);$this->auth=new AuthService($this->db,$this->config);$this->session();
            (new RateLimiter($this->db,$this->config['app']['key']))->request($_SERVER['REQUEST_METHOD']??'GET',$path,$this->auth->current(),$_SERVER['REMOTE_ADDR']??'unknown');
            $this->router=new Router();$this->routes();$this->router->dispatch($_SERVER['REQUEST_METHOD']??'GET',$path);
        }catch(\Throwable $exception){
            while(ob_get_level()>$level)ob_end_clean();
            $code=$exception instanceof HttpError?$exception->status:500;
            $error=$exception instanceof HttpError?$exception->getMessage():'Aplikace nyní není dostupná. Zkuste to později.';
            if(!$exception instanceof HttpError)Logger::write($this->root,'error','error','Request failed',['exception_type'=>$exception::class]);
            http_response_code($code);
            if($code===429)header('Retry-After: 60');
            if($api){header('Content-Type: application/json; charset=utf-8');echo json_encode(['error'=>['code'=>'HTTP_'.$code,'message'=>$error]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
            else require $this->root.'/templates/error.php';
        }finally{if(ob_get_level()>$level)ob_end_flush();}
    }
    private function routes():void
    {
        $this->router->add('GET','/',fn()=>header('Location: /dashboard',true,302));
        $this->router->add('GET','/login',function(){
            if($this->auth->current()){header('Location: /dashboard',true,302);return;}
            $error=null;$config=$this->config;require $this->root.'/templates/login.php';
        });
        $this->router->add('POST','/login',function(){
            $this->csrf();$error=null;$config=$this->config;
            try{
                $user=$this->auth->attempt(Validator::text($_POST['identifier']??'','identifier'),Validator::secret($_POST['password']??'','password'),$_SERVER['REMOTE_ADDR']??'unknown');
                if($user['role']!=='owner')throw new HttpError(403,'Tato vývojová verze je pouze pro vlastníka.');
                $this->auth->startSession($user);header('Location: /dashboard',true,303);
            }catch(HttpError $exception){http_response_code($exception->status);$error=$exception->getMessage();require $this->root.'/templates/login.php';}
        });
        $this->router->add('POST','/logout',function(){$this->csrf();$this->auth->logout();header('Location: /login',true,303);});
        foreach(self::PAGES as$key=>$title)$this->router->add('GET','/'.$key,function()use($key,$title){
            $user=$this->auth->current();if(!$user){header('Location: /login',true,302);return;}
            if($user['role']!=='owner')throw new HttpError(403,'Tato vývojová verze je pouze pro vlastníka.');
            $path='/'.$key;$config=$this->config;$pages=self::PAGES;require $this->root.'/templates/layout.php';
        });
    }
    public static function version():string
    {
        $version=trim(file_get_contents(dirname(__DIR__,2).'/VERSION'));
        if(!preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+(?:-[a-zA-Z0-9.-]+)?\z/D',$version))throw new \LogicException('Invalid application version.');
        return $version;
    }
    public static function assetUrl(string $name):string
    {
        if(!preg_match('/\A[a-z0-9-]+\.(?:css|js)\z/D',$name))throw new \LogicException('Invalid asset name.');
        $file=dirname(__DIR__,2).'/public/assets/'.$name;
        if(!is_file($file))throw new \LogicException('Missing asset.');
        return '/assets/'.$name.'?v='.self::version();
    }
    private function session(): void
    {
        ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
        session_name($this->config['session']['name']);
        session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$this->config['session']['secure']||$this->config['app']['production'],'httponly'=>true,'samesite'=>'Lax']);
        session_start();
        $_SESSION['csrf']??=bin2hex(random_bytes(32));
    }
    private function headers(): void
    {
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
        header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: strict-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');header('Cache-Control: no-store');
        header('X-Request-ID: '.$this->requestId);
        if($this->config['app']['production'])header('Strict-Transport-Security: max-age=31536000');
    }
    private function csrf(): void
    {
        $token=$_SERVER['HTTP_X_CSRF_TOKEN']??($_POST['_csrf']??'');
        if(!is_string($token)||!hash_equals($_SESSION['csrf'],$token))throw new HttpError(419,'Platnost formuláře vypršela. Obnovte stránku.');
        $origin=$_SERVER['HTTP_ORIGIN']??null;
        if($origin && $origin!==rtrim($this->config['app']['base_url'],'/'))throw new HttpError(403,'Nepovolený původ požadavku.');
    }
}
