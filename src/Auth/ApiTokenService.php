<?php
declare(strict_types=1);
namespace App\Auth;
use App\Core\{AuditService,Database,HttpError,Validator as V};
use App\Workspace\WorkspaceService;
final class ApiTokenService
{
    public function __construct(private Database $db){}
    public function issue(array $input,array $user):array
    {
        $id=WorkspaceService::requireOwner($user);$name=V::text($input['name']??'','name',80);$days=V::integer($input['days']??30,'days',1,90);$password=V::secret($input['current_password']??'','current_password',72);
        return $this->db->transaction(function()use($id,$name,$days,$password){
            $u=$this->db->one('SELECT id,password_hash,role,active,must_change_password,session_version FROM users WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$id]);
            if(!$u||$u['role']!=='owner'||!$u['active']||$u['must_change_password'])throw new HttpError(403,'Před vytvořením tokenu nastavte vlastní bezpečné heslo.');
            if(!password_verify($password,$u['password_hash']))throw new HttpError(422,'Současné heslo není správné.');
            if((int)$this->db->run('SELECT COUNT(*) FROM api_tokens WHERE user_id=? AND session_version=? AND revoked_at IS NULL AND expires_at>?',[$id,$u['session_version'],Database::now()])->fetchColumn()>=20)throw new HttpError(422,'Nejvýše 20 aktivních tokenů.');
            $token='jex_'.bin2hex(random_bytes(32));$expires=gmdate('Y-m-d H:i:s',time()+$days*86400);$this->db->run('INSERT INTO api_tokens(user_id,name,token_hash,session_version,expires_at,created_at) VALUES(?,?,?,?,?,?)',[$id,$name,hash('sha256',$token),$u['session_version'],$expires,Database::now()]);$tokenId=(int)$this->db->pdo->lastInsertId();(new AuditService($this->db))->record($id,'api_token.created','api_tokens',$tokenId);
            return ['id'=>$tokenId,'name'=>$name,'token'=>$token,'expires_at'=>$expires];
        });
    }
    public function resolve(string $token):?array
    {
        if(!preg_match('/\Ajex_[a-f0-9]{64}\z/D',$token))return null;
        $u=$this->db->one("SELECT u.id,u.username,u.email,u.full_name,u.role,u.must_change_password,t.id AS token_id FROM api_tokens t JOIN users u ON u.id=t.user_id AND u.session_version=t.session_version WHERE t.token_hash=? AND t.revoked_at IS NULL AND t.expires_at>? AND u.active=1 AND u.must_change_password=0",[hash('sha256',$token),Database::now()]);if(!$u)return null;$this->db->run('UPDATE api_tokens SET last_used_at=? WHERE id=?',[Database::now(),$u['token_id']]);unset($u['token_id']);return $u;
    }
    public function list(array $input,array $user):array
    {
        $id=WorkspaceService::requireOwner($user);$all=V::integer($input['all']??0,'all',0,1);$args=[$id];$where='t.user_id=?';if(!$all){$where.=' AND t.revoked_at IS NULL AND t.expires_at>? AND t.session_version=u.session_version AND u.active=1 AND u.must_change_password=0';$args[]=Database::now();}
        $total=(int)$this->db->run('SELECT COUNT(*) FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE '.$where,$args)->fetchColumn();$pages=(int)ceil($total/50);$page=min(V::integer($input['page']??1,'page',1,1000000),max(1,$pages));$offset=($page-1)*50;
        $rows=$this->db->all("SELECT t.id,t.name,t.created_at,t.expires_at,t.last_used_at,t.revoked_at,CASE WHEN t.revoked_at IS NULL AND t.expires_at>? AND t.session_version=u.session_version AND u.active=1 AND u.must_change_password=0 THEN 1 ELSE 0 END AS active FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE $where ORDER BY t.id DESC LIMIT 50 OFFSET $offset",[Database::now(),...$args]);return ['data'=>$rows,'meta'=>['total'=>$total,'page'=>$page,'pages'=>$pages,'per_page'=>50]];
    }
    public function revoke(int $token,array $user):void
    {
        $id=WorkspaceService::requireOwner($user);$this->db->transaction(function()use($id,$token){if(!$this->db->one('SELECT id FROM api_tokens WHERE id=? AND user_id=?',[$token,$id]))throw new HttpError(404,'Token nebyl nalezen.');$this->db->run('UPDATE api_tokens SET revoked_at=COALESCE(revoked_at,?) WHERE id=? AND user_id=?',[Database::now(),$token,$id]);(new AuditService($this->db))->record($id,'api_token.revoked','api_tokens',$token);});
    }
}
