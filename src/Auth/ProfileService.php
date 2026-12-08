<?php
declare(strict_types=1);
namespace App\Auth;

use App\Core\{Database,HttpError,Validator};

final class ProfileService
{
    public function __construct(private Database $db) {}

    public function save(array $input, array $actor): array
    {
        if (($actor['role'] ?? '') !== 'owner') throw new HttpError(403,'Profil je dostupný pouze vlastníkovi.');
        $name=Validator::text($input['full_name']??'','full_name',190);
        $email=mb_strtolower(Validator::text($input['email']??'','email',190));
        $username=mb_strtolower(Validator::text($input['username']??$actor['username']??'','username',80));
        if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new HttpError(422,'Neplatná e-mailová adresa.');
        if (!preg_match('/\A[a-z0-9][a-z0-9._-]{2,79}\z/D',$username)) throw new HttpError(422,'Uživatelské jméno musí mít 3–80 znaků: písmena bez diakritiky, číslice, tečku, podtržítko nebo pomlčku.');
        try {
            return $this->db->transaction(function()use($actor,$input,$name,$email,$username):array {
                $user=$this->db->one('SELECT * FROM users WHERE id=?'.($this->db->isMysql()?' FOR UPDATE':''),[$actor['id']]);
                if (!$user || !(int)$user['active'] || $user['role']!=='owner') throw new HttpError(403,'Účet není dostupný.');
                $changed=$username!==$user['username'] || $email!==$user['email'];
                if ($changed) {
                    $password=Validator::secret($input['current_password']??'','current_password',72);
                    if (!password_verify($password,$user['password_hash'])) throw new HttpError(422,'Pro změnu přihlašovacích údajů zadejte správné současné heslo.');
                }
                // Login accepts either identifier: neither may collide across columns.
                if ($this->db->one('SELECT id FROM users WHERE id<>? AND (LOWER(username) IN (?,?) OR LOWER(email) IN (?,?))',[$user['id'],$username,$email,$username,$email])) throw new HttpError(409,'Tyto přihlašovací údaje již používá jiný účet.');
                $this->db->run('UPDATE users SET full_name=?,username=?,email=? WHERE id=?',[$name,$username,$email,$user['id']]);
                if ($changed) {
                    $this->db->run('UPDATE users SET session_version=session_version+1 WHERE id=?',[$user['id']]);
                    $this->db->run('DELETE FROM user_sessions WHERE user_id=?',[$user['id']]);
                    $this->db->run('DELETE FROM password_reset_tokens WHERE user_id=?',[$user['id']]);
                }
                $this->db->run('INSERT INTO audit_logs (user_id,action,request_id,created_at) VALUES (?,?,?,?)',[$user['id'],'profile.updated',bin2hex(random_bytes(8)),Database::now()]);
                return ['saved'=>true,'reauthenticate'=>$changed];
            });
        } catch (\PDOException $e) {
            if (in_array((string)$e->getCode(),['23000','23505'],true)) throw new HttpError(409,'Tyto přihlašovací údaje již používá jiný účet.');
            throw $e;
        }
    }
}
