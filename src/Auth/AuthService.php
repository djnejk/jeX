<?php
declare(strict_types=1);
namespace App\Auth;

use App\Core\{Database,HttpError,Validator};

final class AuthService
{
    private bool $bearerAuthenticated=false;
    private bool $bearerResolved=false;
    private ?array $bearerUser=null;
    public function __construct(private Database $db, private array $config) {}
    public function seed(string $password): int
    {
        $existing = $this->db->one("SELECT id FROM users WHERE role='owner' ORDER BY id LIMIT 1");
        if ($existing) { $this->ensureCategories((int)$existing['id']); return (int)$existing['id']; }
        if(strlen($password)>72||str_contains($password,"\0"))throw new \RuntimeException('Password exceeds the supported length.');
        if ($this->config['app']['production'] && mb_strlen($password) < 14) throw new \RuntimeException('Production requires a password of at least 14 characters.');
        $identity=$this->config['owner']??['username'=>'admin','email'=>'owner@example.com','full_name'=>'Správce aplikace'];
        $username=Validator::text($identity['username']??'','username',80);$email=Validator::text($identity['email']??'','email',190);$name=Validator::text($identity['full_name']??'','full_name',190);
        if(!preg_match('/\A[a-zA-Z0-9._-]{3,80}\z/D',$username)||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \RuntimeException('Configure a valid owner username and email before seeding.');
        $this->db->run('INSERT INTO users (username,email,full_name,password_hash,role,must_change_password,created_at) VALUES (?,?,?,?,?,?,?)', [$username,$email,$name,password_hash($password,PASSWORD_DEFAULT),'owner',mb_strlen($password)<14 ? 1:0,Database::now()]);
        $id = (int)$this->db->pdo->lastInsertId();
        $this->ensureCategories($id);
        return $id;
    }
    public function ensureCategories(int $id): void
    {
        if (!$this->db->one('SELECT id FROM note_categories WHERE owner_id=? AND system_key=?',[$id,'quick'])) {
            $this->db->run('INSERT INTO note_categories (owner_id,title,system_key) VALUES (?,?,?)',[$id,'Rychlá myšlenka','quick']);
        }
    }
    public function attempt(string $identifier, string $password, string $ip): array
    {
        if (strlen($identifier)>190 || strlen($password)>72) throw new HttpError(422,'Příliš dlouhé přihlašovací údaje.');
        $identifier = mb_strtolower(trim($identifier));
        $this->limit('ip:' . $ip, 40);
        $user = $this->db->one('SELECT * FROM users WHERE username=? OR email=?', [$identifier,$identifier]);
        $this->limit('account:' . ($user ? 'id:'.$user['id'] : $identifier), 10);
        // A fixed valid cost hash prevents a cheaper nonexistent-user path.
        $valid = password_verify($password,$user['password_hash'] ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        if (!$user || !$valid || !(int)$user['active']) throw new HttpError(401,'Uživatelské jméno nebo heslo není správné.');
        if ($this->config['app']['production'] && (int)$user['must_change_password']) throw new HttpError(403,'Před produkčním přihlášením nastavte bezpečné heslo pomocí CLI.');
        if (password_needs_rehash($user['password_hash'],PASSWORD_DEFAULT)) $this->db->run('UPDATE users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$user['id']]);
        $this->db->run('UPDATE users SET last_login_at=? WHERE id=?',[Database::now(),$user['id']]);
        return $user;
    }
    private function limit(string $key, int $max): void
    {
        $key = hash_hmac('sha256',$key,$this->config['app']['key']);
        $this->db->transaction(function () use ($key,$max): void {
            $prefix = $this->db->isMysql() ? 'INSERT IGNORE' : 'INSERT OR IGNORE';
            $this->db->run("$prefix INTO login_attempts (id,attempts,window_start) VALUES (?,0,?)",[$key,Database::now()]);
            $row = $this->db->one('SELECT * FROM login_attempts WHERE id=?' . ($this->db->isMysql()?' FOR UPDATE':''),[$key]);
            $expired = $row['window_start'] < gmdate('Y-m-d H:i:s',time()-900);
            if (!$expired && (int)$row['attempts'] >= $max) throw new HttpError(429,'Příliš mnoho pokusů. Zkuste to za 15 minut.');
            $this->db->run('UPDATE login_attempts SET attempts=?,window_start=? WHERE id=?',[$expired?1:(int)$row['attempts']+1,$expired?Database::now():$row['window_start'],$key]);
        });
    }
    public function startSession(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION = ['user_id'=>(int)$user['id'],'csrf'=>bin2hex(random_bytes(32))];
        $this->db->run('INSERT INTO user_sessions (id,user_id,session_version,expires_at,created_at) VALUES (?,?,?,?,?)',[hash('sha256',session_id()),$user['id'],$user['session_version'],gmdate('Y-m-d H:i:s',time()+$this->config['session']['lifetime']),Database::now()]);
        $this->audit((int)$user['id'],'auth.login');
    }
    public function current(): ?array
    {
        $header=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';$path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)?:'';
        if(str_starts_with($path,'/api/v1/')&&strncasecmp($header,'Bearer ',7)===0){
            if(!$this->bearerResolved){$this->bearerResolved=true;if(!$this->config['app']['production']||($_SERVER['HTTPS']??'')==='on'||(int)($_SERVER['SERVER_PORT']??0)===443)$this->bearerUser=(new ApiTokenService($this->db))->resolve(substr($header,7));$this->bearerAuthenticated=$this->bearerUser!==null;}
            return $this->bearerUser;
        }
        if (empty($_SESSION['user_id'])) return null;
        return $this->db->one('SELECT u.id,u.username,u.email,u.full_name,u.role,u.must_change_password FROM users u JOIN user_sessions s ON s.user_id=u.id AND s.session_version=u.session_version WHERE s.id=? AND s.expires_at>? AND u.active=1',[hash('sha256',session_id()),Database::now()]);
    }
    public function bearerAuthenticated():bool{return $this->bearerAuthenticated;}
    public function logout(): void
    {
        $this->db->run('DELETE FROM user_sessions WHERE id=?',[hash('sha256',session_id())]);
        $_SESSION=[];
        session_regenerate_id(true);
    }
    public function changePassword(int $userId, string $current, string $password): void
    {
        if (mb_strlen($password)<14 || strlen($password)>72) throw new HttpError(422,'Nové heslo musí mít alespoň 14 znaků a nejvýše 72 bajtů.');
        $user=$this->db->one('SELECT * FROM users WHERE id=?',[$userId]);
        if (!$user || !password_verify($current,$user['password_hash'])) throw new HttpError(422,'Současné heslo není správné.');
        $this->setPassword($userId,$password);
    }
    public function setPassword(int $userId, string $password): void
    {
        if (mb_strlen($password)<14 || strlen($password)>72) throw new \InvalidArgumentException('Password must contain at least 14 characters and at most 72 bytes.');
        $this->db->transaction(function () use($userId,$password) {
            $this->db->run('UPDATE users SET password_hash=?,must_change_password=0,session_version=session_version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$userId]);
            $this->db->run('DELETE FROM user_sessions WHERE user_id=?',[$userId]);
            $this->db->run('DELETE FROM password_reset_tokens WHERE user_id=?',[$userId]);
            $this->audit($userId,'auth.password_changed');
        });
    }
    private function audit(int $userId,string $action): void
    {
        $this->db->run('INSERT INTO audit_logs (user_id,action,request_id,created_at) VALUES (?,?,?,?)',[$userId,$action,bin2hex(random_bytes(8)),Database::now()]);
        \App\Core\Logger::write(dirname(__DIR__,2),'security','info','Authentication action',['user_id'=>$userId,'action'=>$action]);
    }
}
