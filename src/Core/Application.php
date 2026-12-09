<?php
declare(strict_types=1);
namespace App\Core;

use App\Auth\{AuthService,PasswordResetService};
use App\Notifications\QueueService;
use App\Workspace\{Schema,WorkspaceRepository,WorkspaceService,TaxonomyService};

final class Application
{
    use \App\Portal\PortalRoutes;
    use \App\Billing\BillingRoutes;
    use \App\Billing\ProjectFinanceRoutes;
    use \App\Calendar\CalendarRoutes;
    use \App\Notifications\ReminderRoutes;
    private Database $db;
    private AuthService $auth;
    private WorkspaceRepository $repo;
    private WorkspaceService $service;
    private Router $router;
    private QueueService $queue;
    private string $requestId;
    public function __construct(private array $config,private string $root,private ?\App\Notifications\HttpClient $aresHttp=null)
    {
        $this->requestId=bin2hex(random_bytes(8));
    }
    public function handle(): void
    {
        $this->headers();
        $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH) ?: '/';
        $api=str_starts_with($path,'/api/');
        $bufferLevel=ob_get_level();if(!$api)ob_start();
        try {
            if((int)($_SERVER['CONTENT_LENGTH']??0)>262144)throw new HttpError(413,'Požadavek je příliš velký.');
            $this->db=new Database($this->config['database']);
            $this->auth=new AuthService($this->db,$this->config);
            $this->repo=new WorkspaceRepository($this->db);
            $this->service=new WorkspaceService($this->repo);
            $this->queue=new QueueService($this->db,$this->config);
            $this->session();
            (new RateLimiter($this->db,$this->config['app']['key']))->request($_SERVER['REQUEST_METHOD']??'GET',$path,$this->auth->current(),$_SERVER['REMOTE_ADDR']??'unknown');
            $this->router=new Router();
            $this->routes();
            $this->router->dispatch($_SERVER['REQUEST_METHOD']??'GET',$path);
            Logger::write($this->root,'application','debug','Request completed',['request_id'=>$this->requestId,'http_status'=>http_response_code()?:200]);
        } catch(\Throwable $e) {
            if(!$api)while(ob_get_level()>$bufferLevel)ob_end_clean();
            $status=$e instanceof HttpError?$e->status:($e instanceof \PDOException?503:500);
            $message=$e instanceof HttpError?$e->getMessage():'Aplikace nyní není dostupná. Zkuste to později.';
            if(!$e instanceof HttpError)Logger::write($this->root,'error','error','Request failed',['request_id'=>$this->requestId,'exception_type'=>$e::class,'code'=>(string)$e->getCode()]);
            elseif(in_array($status,[401,403,419,429],true))Logger::write($this->root,'security','warning','Request denied',['request_id'=>$this->requestId,'http_status'=>$status]);
            http_response_code($status);
            if($status===429)header('Retry-After: '.($e instanceof HttpError?($e->fields['retry_after']??900):900));
            if($api)$this->json(['error'=>['code'=>'HTTP_'.$status,'message'=>$message,'fields'=>$e instanceof HttpError?$e->fields:[]],'request_id'=>$this->requestId],$status);
            else {$error=$message;$code=$status;require $this->root.'/templates/error.php';}
        } finally {if(!$api&&ob_get_level()>$bufferLevel)ob_end_flush();}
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
        if($this->auth->bearerAuthenticated())return;
        $token=$_SERVER['HTTP_X_CSRF_TOKEN']??($_POST['_csrf']??'');
        if(!is_string($token)||!hash_equals($_SESSION['csrf'],$token))throw new HttpError(419,'Platnost formuláře vypršela. Obnovte stránku.');
        $origin=$_SERVER['HTTP_ORIGIN']??null;
        if($origin && $origin!==rtrim($this->config['app']['base_url'],'/'))throw new HttpError(403,'Nepovolený původ požadavku.');
    }
    private function user(): array
    {
        return $this->auth->current()??throw new HttpError(401,'Přihlaste se prosím znovu.');
    }
    private function owner(): array { $u=$this->user();WorkspaceService::requireOwner($u);return $u; }
    private function input(): array
    {
        $this->csrf();
        $type=$_SERVER['CONTENT_TYPE']??'';
        if(!str_starts_with($type,'application/json'))return $_POST;
        try {$value=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);}
        catch(\JsonException){throw new HttpError(400,'Neplatný JSON.');}
        if(!is_array($value)||array_is_list($value)&&$value!==[])throw new HttpError(400,'Očekáván JSON objekt.');
        return $value;
    }
    private function json(array $data,int $status=200): void
    {
        http_response_code($status);header('Content-Type: application/json; charset=utf-8');
        echo json_encode(\App\Billing\Decimal::jsonMoney($data),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG);
    }
    private function routes(): void
    {
        $this->registerPortalRoutes();
        $this->registerBillingRoutes();
        $this->registerProjectFinanceRoutes();
        $this->registerCalendarRoutes();
        $this->registerReminderRoutes();
        $this->router->add('GET','/api/v1/system/operations',function(){$this->json(['data'=>(new OperationsService($this->db,$this->config))->report($this->owner())]);});
        $this->router->add('PATCH','/api/v1/settings/operations',function(){$u=$this->owner();$this->json(['data'=>(new OperationsService($this->db,$this->config))->configure($this->input(),$u)]);});
        $this->router->add('GET','/',fn()=>header('Location: /dashboard',true,302));
        $this->router->add('GET','/login',function(){
            if($u=$this->auth->current()){header('Location: '.($u['role']==='client'?'/portal':'/dashboard'));return;}
            $error=null;$config=$this->config;require $this->root.'/templates/login.php';
        });
        $this->router->add('POST','/login',function(){
            $this->csrf();$error=null;$config=$this->config;
            try {
                $u=$this->auth->attempt(Validator::text($_POST['identifier']??'','identifier'),Validator::secret($_POST['password']??'','password'),$_SERVER['REMOTE_ADDR']??'unknown');
                $this->auth->startSession($u);header('Location: '.($u['role']==='client'?'/portal':'/dashboard'),true,303);
            } catch(HttpError $e){http_response_code($e->status);$error=$e->getMessage();require $this->root.'/templates/login.php';}
        });
        $this->router->add('POST','/logout',function(){$this->csrf();$this->auth->logout();header('Location: /login',true,303);});
        foreach(['/forgot-password','/reset-password'] as $resetPath) {
            $this->router->add('GET',$resetPath,function()use($resetPath){$error=null;$sent=false;$reset=$resetPath==='/reset-password';$config=$this->config;require $this->root.'/templates/password.php';});
            $this->router->add('POST',$resetPath,function()use($resetPath){
                $this->csrf();$error=null;$sent=false;$reset=$resetPath==='/reset-password';$config=$this->config;
                try {
                    $service=new PasswordResetService($this->db,$this->queue,$this->config);
                    if($reset){$service->reset(Validator::text($_POST['token']??'','token',64),Validator::secret($_POST['password']??'','password',72));header('Location: /login',true,303);return;}
                    $service->request(Validator::text($_POST['email']??'','email',190),$_SERVER['REMOTE_ADDR']??'unknown');$sent=true;
                }catch(HttpError $e){http_response_code($e->status);$error=$e->getMessage();}
                require $this->root.'/templates/password.php';
            });
        }
        foreach(['/dashboard','/tasks','/notes','/projects','/orders','/school','/school/periods','/school/subjects','/clients','/settings','/inbox','/history'] as $path)$this->router->add('GET',$path,function()use($path){$this->page($path);});
        foreach(['/tasks/{id}','/notes/{id}','/projects/{id}','/clients/{id}','/school/periods/{id}','/school/subjects/{id}'] as $path)$this->router->add('GET',$path,function(){$this->page(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));});
        $this->router->add('GET','/api/v1/bootstrap',function(){
            $user=$this->owner();$lookups=[];
            foreach(WorkspaceRepository::TABLES as $table)$lookups[$table]=$this->db->all("SELECT id,title FROM $table WHERE owner_id=? ORDER BY title LIMIT 500",[$user['id']]);
            $lookups['note_categories']=$this->db->all('SELECT id,title,system_key FROM note_categories WHERE owner_id=? ORDER BY title',[$user['id']]);
            $lookups['tags']=$this->db->all('SELECT id,title FROM tags WHERE owner_id=? ORDER BY title',[$user['id']]);
            $unread=(int)$this->db->run("SELECT COUNT(*) FROM inbox_items WHERE user_id=? AND is_read=0 AND status='open'",[$user['id']])->fetchColumn();
            $this->json(['data'=>['schema'=>Schema::get(),'lookups'=>$lookups,'user'=>$user,'unread'=>$unread,'strings'=>require $this->root.'/resources/lang/cs.php']]);
        });
        $this->router->add('GET','/api/v1/settings/tokens',function(){$u=$this->owner();$this->json((new \App\Auth\ApiTokenService($this->db))->list($_GET,$u));});
        $this->router->add('POST','/api/v1/settings/tokens',function(){$u=$this->owner();$this->json(['data'=>(new \App\Auth\ApiTokenService($this->db))->issue($this->input(),$u)],201);});
        $this->router->add('DELETE','/api/v1/settings/tokens/{id}',function($p){$u=$this->owner();$this->input();(new \App\Auth\ApiTokenService($this->db))->revoke((int)$p['id'],$u);$this->json(['data'=>['revoked'=>true]]);});
        $this->router->add('POST','/api/v1/clients/ares',function(){
            $user=$this->owner();$input=$this->input();
            (new RateLimiter($this->db,$this->config['app']['key']))->hit('ares:'.$user['id'],20,60);
            $service=$this->aresHttp?new \App\Workspace\AresService($this->aresHttp):new \App\Workspace\AresService();
            $this->json(['data'=>$service->lookup($input['company_id']??null,$user)]);
        });
        $this->router->add('GET','/api/v1/clients/{id}/overview',function($p){$this->json(['data'=>(new \App\Workspace\ClientOverviewService($this->db))->get((int)$p['id'],$_GET,$this->owner())]);});
        $this->router->add('GET','/api/v1/history',function(){$this->json((new AuditService($this->db))->list($_GET,$this->owner()));});
        $this->router->add('GET','/api/v1/dashboard',function(){$this->json(['data'=>(new \App\Workspace\DashboardService($this->db))->snapshot($this->owner())]);});
        foreach(\App\Workspace\LookupService::TABLES as$lookupTable)$this->router->add('GET','/api/v1/lookups/'.$lookupTable,function()use($lookupTable){$this->json((new \App\Workspace\LookupService($this->db))->list($lookupTable,$_GET,$this->owner()));});
        foreach(WorkspaceRepository::TABLES as $table) {
            $path='/api/v1/'.str_replace('_','-',$table);
            $this->router->add('GET',$path,function()use($table){$user=$this->owner();$this->json($this->repo->list($table,(int)$user['id'],$_GET));});
            $this->router->add('POST',$path,function()use($table){$user=$this->owner();$this->json(['data'=>$this->service->save($table,$this->input(),$user)],201);});
            $this->router->add('GET',$path.'/{id}',function($p)use($table){$this->json($this->service->detail($table,(int)$p['id'],$this->owner(),$_GET));});
            $this->router->add('PATCH',$path.'/{id}',function($p)use($table){$user=$this->owner();$this->json(['data'=>$this->service->save($table,$this->input(),$user,(int)$p['id'])]);});
        }
        $this->router->add('POST','/api/v1/notes/{id}/convert',function($p){$u=$this->owner();$this->json(['data'=>$this->service->convert('notes',(int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('GET','/api/v1/projects/{id}/backlog',function($p){$this->json($this->service->backlogList((int)$p['id'],$_GET,$this->owner()));});
        $this->router->add('GET','/api/v1/projects/{id}/backlog/{item}',function($p){$this->json(['data'=>$this->service->backlogItem((int)$p['id'],(int)$p['item'],$this->owner())]);});
        $this->router->add('POST','/api/v1/projects/{id}/backlog',function($p){$u=$this->owner();$this->json(['data'=>$this->service->backlog((int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('PATCH','/api/v1/projects/{id}/backlog/{item}',function($p){$u=$this->owner();$this->json(['data'=>$this->service->backlog((int)$p['id'],$this->input(),$u,(int)$p['item'])]);});
        $this->router->add('POST','/api/v1/backlog/{id}/convert',function($p){$u=$this->owner();$this->json(['data'=>$this->service->convert('project_backlog_items',(int)$p['id'],$this->input(),$u)],201);});
        $this->router->add('POST','/api/v1/tasks/{id}/checklist',function($p){$u=$this->owner();$this->json(['data'=>$this->service->checklist((int)$p['id'],$this->input(),$u)],201);});
        foreach(['PATCH','DELETE'] as $method)$this->router->add($method,'/api/v1/tasks/{id}/checklist/{item}',function($p)use($method){$u=$this->owner();$this->json(['data'=>$this->service->checklist((int)$p['id'],$this->input(),$u,(int)$p['item'],$method==='DELETE')]);});
        $this->router->add('GET','/api/v1/search',function(){
            $u=$this->owner();$q=Validator::text($_GET['q']??'','q',150);$results=[];
            foreach(['tasks','notes','projects','subjects','clients'] as $table)foreach($this->repo->list($table,(int)$u['id'],['q'=>$q,'per_page'=>6])['data'] as $row)$results[]=['id'=>$row['id'],'title'=>$row['title']?:mb_substr($row['description'],0,80),'table'=>$table];
            foreach((new \App\Billing\InvoiceService($this->db,$this->config,$this->root))->list(['q'=>$q,'per_page'=>6],$u)['data']as$invoice)$results[]=['id'=>$invoice['id'],'title'=>($invoice['number']?:'Koncept #'.$invoice['id']).' · '.$invoice['customer']['name'],'table'=>'invoices'];
            $this->json(['data'=>$results]);
        });
        $this->router->add('GET','/api/v1/settings',function(){
            $u=$this->owner();$settings=$this->db->all('SELECT setting_key,value FROM application_settings WHERE user_id=?',[$u['id']]);
            $this->json(['data'=>['profile'=>$u,'settings'=>$settings,'system'=>['version'=>self::version(),'database'=>$this->db->isMysql()?'MariaDB / MySQL':'SQLite (vývoj)','status'=>'Připojeno']]]);
        });
        $this->router->add('GET','/api/v1/queue',function(){$u=$this->owner();$this->json($this->queue->page((int)$u['id'],$_GET));});
        foreach(['tags','note_categories']as$kind) {
            $base='/api/v1/'.str_replace('_','-',$kind);
            $this->router->add('GET',$base,function()use($kind){$this->json(['data'=>(new TaxonomyService($this->db))->list($kind,$this->owner())]);});
            $this->router->add('POST',$base,function()use($kind){$u=$this->owner();$this->json(['data'=>(new TaxonomyService($this->db))->save($kind,$this->input(),$u)],201);});
            $this->router->add('PATCH',$base.'/{id}',function($p)use($kind){$u=$this->owner();$this->json(['data'=>(new TaxonomyService($this->db))->save($kind,$this->input(),$u,(int)$p['id'])]);});
            $this->router->add('DELETE',$base.'/{id}',function($p)use($kind){$u=$this->owner();$this->input();(new TaxonomyService($this->db))->delete($kind,(int)$p['id'],$u);$this->json(['data'=>['deleted'=>true]]);});
        }
        $this->router->add('GET','/api/v1/queue/{id}/attempts',function($p){$u=$this->owner();$this->json($this->queue->attempts((int)$p['id'],(int)$u['id'],$_GET));});
        $this->router->add('POST','/api/v1/queue/{id}/control',function($p){$u=$this->owner();$i=$this->input();$this->queue->control((int)$p['id'],(int)$u['id'],Validator::choice($i['action']??'',['retry','cancel'],'action'));$this->json(['data'=>['saved'=>true]]);});
        $this->router->add('POST','/api/v1/notifications/test',function(){
            $u=$this->owner();$i=$this->input();$channel=Validator::choice($i['channel']??'',['email','push'],'channel');
            $enabled=$channel==='email'?$this->config['smtp']['enabled']:$this->config['wirepusher']['enabled'];
            if(!$enabled)throw new HttpError(422,'Tento kanál je vypnutý v privátní konfiguraci.');
            $job=$this->queue->enqueue((int)$u['id'],$channel,'test',['recipient'=>$u['email'],'title'=>'Test jeX by DjDevs.eu','message'=>'Testovací oznámení z pracovního prostoru.'],'test:'.bin2hex(random_bytes(16)));
            $this->json(['data'=>['job_id'=>$job]],201);
        });
        $this->router->add('GET','/api/v1/inbox',function(){
            $this->json((new \App\Notifications\InboxService($this->db))->list($_GET,$this->owner()));
        });
        $this->router->add('POST','/api/v1/inbox/bulk',function(){
            $u=$this->owner();$this->json(['data'=>['updated'=>(new \App\Notifications\InboxService($this->db))->bulk($this->input(),$u)]]);
        });
        $this->router->add('PATCH','/api/v1/inbox/{id}',function($p){
            $u=$this->owner();$i=$this->input();
            $row=$this->db->one('SELECT id,is_read,status FROM inbox_items WHERE id=? AND user_id=?',[$p['id'],$u['id']])??throw new HttpError(404,'Zpráva nebyla nalezena.');
            $status=Validator::choice($i['status']??$row['status'],['open','resolved','archived'],'status');
            $this->db->run('UPDATE inbox_items SET is_read=?,status=? WHERE id=? AND user_id=?',[isset($i['is_read'])?(int)(bool)$i['is_read']:$row['is_read'],$status,$p['id'],$u['id']]);$this->json(['data'=>['saved'=>true]]);
        });
        $this->router->add('PATCH','/api/v1/settings/profile',function(){
            $u=$this->owner();$result=(new \App\Auth\ProfileService($this->db))->save($this->input(),$u);
            if($result['reauthenticate']){$this->auth->logout();$result['redirect']='/login';}
            $this->json(['data'=>$result]);
        });
        $this->router->add('POST','/api/v1/settings/password',function(){
            $u=$this->owner();$i=$this->input();$this->auth->changePassword((int)$u['id'],Validator::secret($i['current_password']??'','current_password'),Validator::secret($i['password']??'','password',72));$this->auth->logout();$this->json(['data'=>['redirect'=>'/login']]);
        });
        $this->router->add('PATCH','/api/v1/settings/theme',function(){
            $u=$this->owner();$i=$this->input();$theme=Validator::choice($i['theme']??'',['light','dark','system'],'theme');
            $this->db->transaction(function()use($u,$theme){$old=$this->db->one('SELECT value FROM application_settings WHERE user_id=? AND setting_key=?',[$u['id'],'theme']);(new AuditService($this->db))->record((int)$u['id'],'settings.theme','users',(int)$u['id'],['theme'=>$old['value']??'system'],['theme'=>$theme]);$this->db->run('DELETE FROM application_settings WHERE user_id=? AND setting_key=?',[$u['id'],'theme']);$this->db->run('INSERT INTO application_settings (user_id,setting_key,value) VALUES (?,?,?)',[$u['id'],'theme',$theme]);});$this->json(['data'=>['theme'=>$theme]]);
        });
    }
    private function page(string $path): void
    {
        $user=$this->auth->current();if(!$user){header('Location: /login',true,302);return;}
        if($user['role']==='client'){header('Location: /portal',true,302);return;}
        WorkspaceService::requireOwner($user);$config=$this->config;
        $strings=require $this->root.'/resources/lang/cs.php';require $this->root.'/templates/layout.php';
    }
}
