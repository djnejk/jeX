<?php
declare(strict_types=1);
namespace App\Core;
final class RateLimiter
{
    public function __construct(private Database $db,private string $key){}
    public function hit(string $scope,int $max,int $seconds,?string $now=null):void
    {
        $now??=Database::now();$cutoff=(new \DateTimeImmutable($now,new \DateTimeZone('UTC')))->modify('-'.$seconds.' seconds')->format('Y-m-d H:i:s');$id=hash_hmac('sha256','action:'.$scope,$this->key);
        $this->db->transaction(function()use($id,$max,$now,$cutoff,$seconds){
            $prefix=$this->db->isMysql()?'INSERT IGNORE':'INSERT OR IGNORE';$this->db->run("$prefix INTO login_attempts(id,attempts,window_start) VALUES(?,0,?)",[$id,$now]);
            $row=$this->db->one('SELECT attempts,window_start FROM login_attempts WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$id]);$expired=$row['window_start']<=$cutoff;
            if(!$expired&&(int)$row['attempts']>=$max)throw new HttpError(429,'Příliš mnoho požadavků. Zkuste to později.',['retry_after'=>$seconds]);
            $this->db->run('UPDATE login_attempts SET attempts=?,window_start=? WHERE id=?',[$expired?1:(int)$row['attempts']+1,$expired?$now:$row['window_start'],$id]);
        });
    }
    public function request(string $method,string $path,?array $user,string $ip):void
    {
        if($method==='GET'&&($path==='/share'||$path==='/api/v1/share'||str_starts_with($path,'/calendar/feed/'))){$this->hit('public-read:'.$ip,120,60);return;}
        if($method==='GET'&&!$user&&str_starts_with($path,'/api/v1/')){$this->hit('anonymous-api:'.$ip,60,60);return;}
        if(!in_array($method,['POST','PATCH','DELETE'],true))return;
        $actor=$user?'user:'.$user['id']:'ip:'.$ip;$this->hit('write:'.$actor,$user?120:30,60);
        if($user&&preg_match('~/(?:settings/(?:profile|password|tokens)|portal/password)$~D',$path))$this->hit('identity:'.$actor,10,900);
        if($user&&$user['role']==='client'){
            if(str_contains($path,'/comments'))$this->hit('comment:'.$actor,30,60);
            if(str_ends_with($path,'/requests'))$this->hit('request:'.$actor,10,60);
        }
    }
}
