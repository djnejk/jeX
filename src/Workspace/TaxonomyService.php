<?php
declare(strict_types=1);
namespace App\Workspace;
use App\Core\{Database,HttpError,Validator};
final class TaxonomyService
{
    public function __construct(private Database $db){}
    private function kind(string $kind):void{if(!in_array($kind,['tags','note_categories'],true))throw new HttpError(404,'Neznámý číselník.');}
    public function list(string $kind,array $user):array
    {
        $this->kind($kind);$owner=WorkspaceService::requireOwner($user);return $this->db->all("SELECT * FROM $kind WHERE owner_id=? ORDER BY title",[$owner]);
    }
    public function save(string $kind,array $input,array $user,?int $id=null):array
    {
        $this->kind($kind);$owner=WorkspaceService::requireOwner($user);$title=Validator::text($input['title']??'','title',$kind==='tags'?60:100);
        return $this->db->transaction(function()use($kind,$owner,$title,$id){
            if($id){$old=$this->db->one("SELECT * FROM $kind WHERE id=? AND owner_id=?",[$id,$owner])??throw new HttpError(404,'Záznam nebyl nalezen.');if(!empty($old['system_key']))throw new HttpError(409,'Systémovou kategorii nelze přejmenovat.');}
            if($this->db->one("SELECT id FROM $kind WHERE owner_id=? AND title=?".($id?' AND id<>?':''),$id?[$owner,$title,$id]:[$owner,$title]))throw new HttpError(409,'Tento název už existuje.');
            if($id)$this->db->run("UPDATE $kind SET title=? WHERE id=? AND owner_id=?",[$title,$id,$owner]);
            else{$this->db->run("INSERT INTO $kind(owner_id,title) VALUES(?,?)",[$owner,$title]);$id=(int)$this->db->pdo->lastInsertId();}
            return $this->db->one("SELECT * FROM $kind WHERE id=? AND owner_id=?",[$id,$owner]);
        });
    }
    public function delete(string $kind,int $id,array $user):void
    {
        $this->kind($kind);$owner=WorkspaceService::requireOwner($user);
        $this->db->transaction(function()use($kind,$owner,$id){
            $row=$this->db->one("SELECT * FROM $kind WHERE id=? AND owner_id=?".($this->db->isMysql()?' FOR UPDATE':''),[$id,$owner])??throw new HttpError(404,'Záznam nebyl nalezen.');
            if(!empty($row['system_key']))throw new HttpError(409,'Systémovou kategorii nelze odstranit.');
            if($kind==='note_categories'&&$this->db->one('SELECT id FROM notes WHERE category_id=? LIMIT 1',[$id]))throw new HttpError(409,'Kategorie se používá. Nejdříve přeřaďte její poznámky.');
            $this->db->run("DELETE FROM $kind WHERE id=? AND owner_id=?",[$id,$owner]);
        });
    }
    public function attach(string $table,int $id,int $owner,mixed $titles):void
    {
        $type=['tasks'=>'task','notes'=>'note','projects'=>'project'][$table]??null;if(!$type)return;
        $titles=Validator::text($titles,'tags',1200,false);
        $names=array_values(array_unique(array_filter(array_map('trim',explode(',',$titles)))));
        if(count($names)>20)throw new HttpError(422,'Zvolte nejvýše 20 štítků.');
        foreach($names as $title)Validator::text($title,'tags',60);
        $this->db->run("DELETE FROM {$type}_tags WHERE {$type}_id=?",[$id]);
        $seen=[];
        foreach($names as $title){
            $conflict=$this->db->isMysql()?' ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)':' ON CONFLICT(owner_id,title) DO NOTHING';
            $this->db->run("INSERT INTO tags(owner_id,title) VALUES(?,?)$conflict",[$owner,$title]);
            $tag=(int)$this->db->run('SELECT id FROM tags WHERE owner_id=? AND title=?',[$owner,$title])->fetchColumn();
            if(isset($seen[$tag]))continue;$seen[$tag]=true;
            $this->db->run("INSERT INTO {$type}_tags({$type}_id,tag_id) VALUES(?,?)",[$id,$tag]);
        }
    }
    public function names(string $table,int $id,int $owner):string
    {
        $type=['tasks'=>'task','notes'=>'note','projects'=>'project'][$table]??null;if(!$type)return '';
        return implode(', ',array_column($this->db->all("SELECT t.title FROM tags t JOIN {$type}_tags r ON r.tag_id=t.id WHERE r.{$type}_id=? AND t.owner_id=? ORDER BY t.title",[$id,$owner]),'title'));
    }
}
