<?php
declare(strict_types=1);
namespace App\Notes;

use App\Core\{Database,HttpError,Validator};
use PDOException;

final class Notes
{
    public function __construct(private Database $db, private int $owner) {}

    public function folders(): array
    {
        return $this->db->all('SELECT id, name FROM note_folders WHERE owner_id=? ORDER BY name,id', [$this->owner]);
    }

    public function folder(int $id): array
    {
        return $this->db->one('SELECT id,name FROM note_folders WHERE id=? AND owner_id=?', [$id,$this->owner])
            ?? throw new HttpError(404,'Složka nebyla nalezena.');
    }

    public function createFolder(mixed $name): int
    {
        $name = Validator::text($name,'name',120);
        try {
            $this->db->run('INSERT INTO note_folders(owner_id,name) VALUES (?,?)', [$this->owner,$name]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') throw new HttpError(409,'Složka s tímto názvem už existuje.');
            throw $error;
        }
        return (int)$this->db->pdo->lastInsertId();
    }

    public function listing(?int $folder): array
    {
        if ($folder !== null) {
            return $this->db->all('SELECT * FROM notes WHERE owner_id=? AND folder_id=? ORDER BY updated_at DESC,id DESC', [$this->owner,$folder]);
        }
        return $this->db->all('SELECT * FROM notes WHERE owner_id=? AND folder_id IS NULL ORDER BY updated_at DESC,id DESC', [$this->owner]);
    }

    public function thoughts(): array
    {
        return $this->db->all("SELECT * FROM notes WHERE owner_id=? AND kind='thought' ORDER BY updated_at DESC,id DESC", [$this->owner]);
    }

    public function find(int $id): array
    {
        return $this->db->one('SELECT * FROM notes WHERE id=? AND owner_id=?', [$id,$this->owner])
            ?? throw new HttpError(404,'Poznámka nebyla nalezena.');
    }

    public function save(array $input, ?array $existing, string $mode): int
    {
        $title = Validator::text($input['title'] ?? '', 'title', 190, false);
        $body = Validator::text($input['body'] ?? '', 'body', 10000, false);
        $bodyHtml = $body === '' ? null : NoteFormatting::clean($input['body_html'] ?? null);
        if ($title === '' && $body === '') throw new HttpError(422,'Vyplňte název nebo text poznámky.');

        $kind = $mode === 'assign' ? 'note' : ($existing['kind'] ?? ($mode === 'quick' ? 'thought' : 'note'));
        $folder = null;
        if ($kind === 'note' && ($input['folder'] ?? '') !== '') {
            $folder = Validator::integer($input['folder'],'folder',1,PHP_INT_MAX);
            $this->folder($folder);
        }
        if ($existing === null) {
            $this->db->run('INSERT INTO notes(owner_id,folder_id,title,body,body_html,kind,updated_at) VALUES (?,?,?,?,?,?,?)',
                [$this->owner,$folder,$title,$body,$bodyHtml,$kind,Database::now()]);
            return (int)$this->db->pdo->lastInsertId();
        }

        $this->db->run('UPDATE notes SET folder_id=?,title=?,body=?,body_html=?,kind=?,updated_at=? WHERE id=? AND owner_id=?',
            [$folder,$title,$body,$bodyHtml,$kind,Database::now(),$existing['id'],$this->owner]);
        return (int)$existing['id'];
    }
}
