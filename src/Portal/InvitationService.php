<?php
declare(strict_types=1);
namespace App\Portal;
use App\Core\{Database,HttpError,Validator as V};
use App\Notifications\QueueService;
use App\Workspace\WorkspaceService;

final class InvitationService
{
    public function __construct(private Database $db,private array $config){}
    private function lock():string{return $this->db->isMysql()?' FOR UPDATE':'';}
    private function mode(mixed $value):string
    {
        $mode=V::choice($value??'link',['link','email'],'delivery');
        if($mode==='email'&&!$this->config['smtp']['enabled'])throw new HttpError(422,'E-mail je vypnutý v privátní konfiguraci. Zvolte jednorázový odkaz.');
        return $mode;
    }
    private function account(int $user,int $owner,bool $activeClient=true):array
    {
        return $this->db->one("SELECT u.id,u.email,u.username,u.full_name,u.active,cu.client_id,cu.onboarding_status FROM users u JOIN client_users cu ON cu.user_id=u.id JOIN clients c ON c.id=cu.client_id WHERE u.id=? AND c.owner_id=? AND u.role='client'".($activeClient?" AND c.status='active'":'').$this->lock(),[$user,$owner])??throw new HttpError(404,'Klientský účet nebyl nalezen.');
    }
    public function list(int $client,array $user,?array $input=null):array
    {
        $owner=WorkspaceService::requireOwner($user);
        if(!$this->db->one('SELECT id FROM clients WHERE id=? AND owner_id=?',[$client,$owner]))throw new HttpError(404,'Klient nebyl nalezen.');
        $result=\App\Core\Pagination::query($this->db,'i.id,i.user_id,i.email,i.delivery,i.expires_at,i.used_at,i.revoked_at,i.created_at,u.full_name,cu.onboarding_status,j.status AS job_status,j.last_error','FROM client_invitations i JOIN users u ON u.id=i.user_id JOIN client_users cu ON cu.user_id=u.id LEFT JOIN notification_jobs j ON j.id=i.job_id WHERE i.client_id=? AND i.owner_id=?',[$client,$owner],'i.id DESC',$input??[]);return $input===null?$result['data']:$result;
    }
    public function create(int $client,array $input,array $user):array
    {
        $owner=WorkspaceService::requireOwner($user);$mode=$this->mode($input['delivery']??null);
        return $this->db->transaction(function()use($client,$input,$user,$owner,$mode){
            if(!$this->db->one("SELECT id FROM clients WHERE id=? AND owner_id=? AND status='active'".$this->lock(),[$client,$owner]))throw new HttpError(404,'Aktivní klient nebyl nalezen.');
            $portal=new PortalService($this->db,new QueueService($this->db,$this->config),$this->config);
            $account=$portal->createAccount($client,array_replace($input,['password'=>bin2hex(random_bytes(32))]),$user);
            $this->db->run('UPDATE users SET active=0 WHERE id=?',[$account['id']]);$this->db->run("UPDATE client_users SET onboarding_status='pending' WHERE user_id=?",[$account['id']]);
            return $this->issue($this->account((int)$account['id'],$owner),$owner,$mode);
        });
    }
    private function issue(array $account,int $owner,string $mode):array
    {
        if($account['onboarding_status']!=='pending'||$account['active'])throw new HttpError(409,'Účet již byl aktivován. Použijte běžnou obnovu hesla.');
        $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$expires=gmdate('Y-m-d H:i:s',time()+72*3600);
        $this->db->run('INSERT INTO client_invitations(client_id,user_id,owner_id,token_hash,email,delivery,expires_at,created_at) VALUES(?,?,?,?,?,?,?,?)',[$account['client_id'],$account['id'],$owner,$hash,$account['email'],$mode,$expires,Database::now()]);$id=(int)$this->db->pdo->lastInsertId();
        if($mode==='email'){
            $job=(new QueueService($this->db,$this->config))->enqueue((int)$account['id'],'email','client_invitation',['invitation_id'=>$id,'token'=>$token],'client-invitation:'.$id,50);
            $this->db->run('UPDATE client_invitations SET job_id=? WHERE id=?',[$job,$id]);
        }
        $this->audit($owner,'client.invitation_created');
        return ['id'=>$id,'user_id'=>(int)$account['id'],'delivery'=>$mode,'expires_at'=>$expires]+($mode==='link'?['url'=>$this->url($token)]:[]);
    }
    public function control(int $id,string $action,array $input,array $user):?array
    {
        $owner=WorkspaceService::requireOwner($user);V::choice($action,['revoke','resend'],'action');$mode=$action==='resend'?$this->mode($input['delivery']??null):'link';
        return $this->db->transaction(function()use($id,$action,$owner,$mode){
            $row=$this->db->one('SELECT user_id FROM client_invitations WHERE id=? AND owner_id=?',[$id,$owner])??throw new HttpError(404,'Pozvánka nebyla nalezena.');
            $account=$this->account((int)$row['user_id'],$owner,$action==='resend');
            $invite=$this->db->one('SELECT * FROM client_invitations WHERE id=?'.$this->lock(),[$id]);
            if($invite['used_at'])throw new HttpError(409,'Pozvánka už byla přijata.');
            if($action==='resend'){
                $latest=$this->db->one('SELECT created_at FROM client_invitations WHERE user_id=? ORDER BY id DESC LIMIT 1',[$account['id']]);
                if($latest&&$latest['created_at']>gmdate('Y-m-d H:i:s',time()-60))throw new HttpError(429,'Novou pozvánku lze vytvořit nejdříve za minutu.');
                $this->revokePending((int)$account['id']);return $this->issue($account,$owner,$mode);
            }
            if(!$invite['revoked_at']){
                $this->db->run('UPDATE client_invitations SET revoked_at=? WHERE id=?',[Database::now(),$id]);$this->cancelJob($invite['job_id']);$this->audit($owner,'client.invitation_revoked');
            }
            return null;
        });
    }
    private function cancelJob(mixed $job):void
    {
        if($job)$this->db->run("UPDATE notification_jobs SET status='cancelled',finished_at=?,lease_token=NULL,locked_until=NULL WHERE id=? AND status IN ('pending','retry','processing')",[Database::now(),$job]);
    }
    public function revokePending(int $user):void
    {
        foreach($this->db->all('SELECT id,job_id FROM client_invitations WHERE user_id=? AND used_at IS NULL AND revoked_at IS NULL',[$user])as$r){$this->db->run('UPDATE client_invitations SET revoked_at=? WHERE id=?',[Database::now(),$r['id']]);$this->cancelJob($r['job_id']);}
    }
    private function url(string $token):string{return rtrim($this->config['app']['base_url'],'/').'/accept-invitation?token='.$token;}
    private function valid(string $token,bool $lock=false):array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new HttpError(422,'Pozvánka není platná nebo její platnost skončila.');
        $r=$this->db->one("SELECT i.*,u.username,u.full_name FROM client_invitations i JOIN users u ON u.id=i.user_id AND u.role='client' AND u.active=0 AND u.email=i.email JOIN client_users cu ON cu.user_id=u.id AND cu.client_id=i.client_id AND cu.onboarding_status='pending' JOIN clients c ON c.id=i.client_id AND c.owner_id=i.owner_id AND c.status='active' JOIN users o ON o.id=i.owner_id AND o.role='owner' AND o.active=1 WHERE i.token_hash=? AND i.used_at IS NULL AND i.revoked_at IS NULL AND i.expires_at>?".($lock?$this->lock():''),[hash('sha256',$token),Database::now()]);
        if(!$r)throw new HttpError(422,'Pozvánka není platná nebo její platnost skončila.');return $r;
    }
    public function preview(string $token):array
    {
        $r=$this->valid($token);return ['username'=>$r['username'],'full_name'=>$r['full_name'],'expires_at'=>$r['expires_at']];
    }
    private function limit(string $ip):void
    {
        $key=hash_hmac('sha256','invite-accept:'.$ip,$this->config['app']['key']);$this->db->transaction(function()use($key){
            $prefix=$this->db->isMysql()?'INSERT IGNORE':'INSERT OR IGNORE';$this->db->run("$prefix INTO login_attempts(id,attempts,window_start) VALUES(?,0,?)",[$key,Database::now()]);
            $row=$this->db->one('SELECT * FROM login_attempts WHERE id=?'.$this->lock(),[$key]);$expired=$row['window_start']<gmdate('Y-m-d H:i:s',time()-900);
            if(!$expired&&(int)$row['attempts']>=20)throw new HttpError(429,'Příliš mnoho pokusů. Zkuste to za 15 minut.');
            $this->db->run('UPDATE login_attempts SET attempts=?,window_start=? WHERE id=?',[$expired?1:(int)$row['attempts']+1,$expired?Database::now():$row['window_start'],$key]);
        });
    }
    public function accept(string $token,string $password,string $ip):void
    {
        $this->limit($ip);
        if(mb_strlen($password)<14||strlen($password)>72||str_contains($password,"\0"))throw new HttpError(422,'Heslo musí mít alespoň 14 znaků a nejvýše 72 bajtů.');
        $this->db->transaction(function()use($token,$password){
            $initial=$this->valid($token);$this->account((int)$initial['user_id'],(int)$initial['owner_id']);
            $this->db->one('SELECT id FROM client_invitations WHERE id=?'.$this->lock(),[$initial['id']]);$r=$this->valid($token,true);
            $this->db->run('UPDATE users SET password_hash=?,active=1,must_change_password=0,session_version=session_version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$r['user_id']]);
            $this->db->run("UPDATE client_users SET onboarding_status='active' WHERE user_id=?",[$r['user_id']]);
            $this->db->run('UPDATE client_invitations SET used_at=? WHERE id=?',[Database::now(),$r['id']]);$this->cancelJob($r['job_id']);$this->revokePending((int)$r['user_id']);
            $this->db->run('DELETE FROM user_sessions WHERE user_id=?',[$r['user_id']]);$this->db->run('DELETE FROM password_reset_tokens WHERE user_id=?',[$r['user_id']]);$this->audit((int)$r['user_id'],'client.invitation_accepted');
        });
    }
    public function delivery(array $payload,int $recipient,string $channel):?array
    {
        if($channel!=='email'||!$this->config['smtp']['enabled'])return null;
        try{$r=$this->valid((string)($payload['token']??''));}catch(HttpError){return null;}
        if((int)$r['id']!==($payload['invitation_id']??null)||(int)$r['user_id']!==$recipient)return null;
        $user=$this->db->one('SELECT email FROM users WHERE id=?',[$recipient]);if($user['email']!==$r['email'])return null;
        return ['recipient'=>$r['email'],'title'=>'Pozvánka do klientského portálu · jeX by DjDevs.eu','message'=>"Dobrý den,\nbyl vám připraven přístup do klientského portálu. Uživatelské jméno: ".$r['username']."\nZvolte si vlastní heslo pomocí odkazu (platí do ".$r['expires_at']." UTC):\n".$this->url($payload['token'])."\nPokud pozvánku neočekáváte, můžete ji ignorovat.",'expires_at'=>$r['expires_at']];
    }
    private function audit(int $user,string $action):void{$this->db->run('INSERT INTO audit_logs(user_id,action,request_id,created_at) VALUES(?,?,?,?)',[$user,$action,bin2hex(random_bytes(8)),Database::now()]);}
}
