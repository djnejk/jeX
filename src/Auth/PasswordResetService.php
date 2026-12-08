<?php
declare(strict_types=1);
namespace App\Auth;
use App\Core\{Database,HttpError};
use App\Notifications\QueueService;
final class PasswordResetService
{
    public function __construct(private Database $db,private QueueService $queue,private array $config){}
    public function request(string $email,string $ip):void
    {
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190)return;
        $key=hash_hmac('sha256','reset:'.$ip,$this->config['app']['key']);
        $prefix=$this->db->isMysql()?'INSERT IGNORE':'INSERT OR IGNORE';
        $this->db->transaction(function()use($email,$key,$prefix){
            $this->db->run("$prefix INTO login_attempts(id,attempts,window_start) VALUES(?,0,?)",[$key,Database::now()]);
            $limit=$this->db->one('SELECT * FROM login_attempts WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$key]);
            if($limit['window_start']>gmdate('Y-m-d H:i:s',time()-900)&&(int)$limit['attempts']>=5)throw new HttpError(429,'Příliš mnoho žádostí. Zkuste to za 15 minut.');
            $expired=$limit['window_start']<gmdate('Y-m-d H:i:s',time()-900);
            $this->db->run('UPDATE login_attempts SET attempts=?,window_start=? WHERE id=?',[$expired?1:(int)$limit['attempts']+1,$expired?Database::now():$limit['window_start'],$key]);
            $user=$this->db->one('SELECT id,email FROM users WHERE email=? AND active=1',[$email]);
            if(!$user)return;
            $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$expires=gmdate('Y-m-d H:i:s',time()+1800);
            $this->db->run('INSERT INTO password_reset_tokens(user_id,token_hash,expires_at) VALUES(?,?,?)',[$user['id'],$hash,$expires]);
            $this->queue->enqueue((int)$user['id'],'email','password_reset',['recipient'=>$user['email'],'title'=>'Obnova hesla · jeX by DjDevs.eu','message'=>"Požádali jste o obnovu hesla. Odkaz platí 30 minut:\n".rtrim($this->config['app']['base_url'],'/').'/reset-password?token='.$token,'expires_at'=>$expires],'reset:'.$hash,100);
        });
    }
    public function reset(string $token,string $password):void
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new HttpError(422,'Odkaz není platný.');
        if(mb_strlen($password)<14||strlen($password)>72)throw new HttpError(422,'Heslo musí mít alespoň 14 znaků a nejvýše 72 bajtů.');
        $this->db->transaction(function()use($token,$password){
            $row=$this->db->one('SELECT * FROM password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>?'.($this->db->isMysql()?' FOR UPDATE':''),[hash('sha256',$token),Database::now()])??throw new HttpError(422,'Odkaz vypršel nebo již byl použit.');
            $this->db->run('UPDATE users SET password_hash=?,must_change_password=0,session_version=session_version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$row['user_id']]);
            $this->db->run('DELETE FROM user_sessions WHERE user_id=?',[$row['user_id']]);
            $this->db->run('DELETE FROM password_reset_tokens WHERE user_id=?',[$row['user_id']]);
        });
    }
}
