<?php
declare(strict_types=1);

namespace App\Vehicles;

use App\Core\{Database,HttpError,Validator};
use App\Files\CdnFiles;

final class VehiclePlates
{
    public const PHOTO_BYTES = 10 * 1024 * 1024;
    private const PHOTO_TYPES = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];

    public function __construct(private Database $db, private int $ownerId, private CdnFiles $files)
    {
    }

    public function listing(): array
    {
        return $this->db->all('SELECT id,label,registration,photo_file_id FROM vehicle_plates WHERE owner_id=? ORDER BY id DESC', [$this->ownerId]);
    }

    public function add(array $input, array $photo): void
    {
        $label = Validator::text($input['label'] ?? '', 'label', 100);
        $registration = Validator::text($input['registration'] ?? '', 'registration', 24);
        $registration = mb_strtoupper(preg_replace('/\s+/u', ' ', $registration) ?? '');
        if (!preg_match('/^[A-Z0-9][A-Z0-9 -]{0,23}$/D', $registration)) {
            throw new HttpError(422, 'Zadejte značku pomocí písmen A–Z, číslic, mezer nebo pomlček.');
        }
        $fileId = $this->uploadPhoto($photo);
        $this->db->run(
            'INSERT INTO vehicle_plates (owner_id,label,registration,photo_file_id,created_at) VALUES (?,?,?,?,?)',
            [$this->ownerId,$label,$registration,$fileId,Database::now()]
        );
    }

    public function photo(int $id): array
    {
        $plate = $this->db->one('SELECT photo_file_id FROM vehicle_plates WHERE id=? AND owner_id=?', [$id,$this->ownerId]);
        $fileId = $plate['photo_file_id'] ?? null;
        if ($fileId === null) {
            throw new HttpError(404, 'Fotka nebyla nalezena.');
        }
        try {
            $image = $this->files->thumbnail((int) $fileId);
        } catch (\RuntimeException) {
            throw new HttpError(502, 'Fotku se nepodařilo načíst.');
        }
        return $image ?? throw new HttpError(404, 'Fotka nebyla nalezena.');
    }

    private function uploadPhoto(array $photo): ?int
    {
        $error = $photo['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ||
            (is_int($photo['size'] ?? null) && $photo['size'] > self::PHOTO_BYTES)) {
            throw new HttpError(413, 'Fotka může mít nejvýše 10 MB nebo méně podle nastavení PHP.');
        }
        $path = $photo['tmp_name'] ?? null;
        if ($error !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
            throw new HttpError(422, 'Fotku se nepodařilo přijmout.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = self::PHOTO_TYPES[$mime] ?? null;
        $dimensions = @getimagesize($path);
        if ($extension === null || $dimensions === false || $dimensions['mime'] !== $mime
            || $dimensions[0] * $dimensions[1] > 40000000) {
            throw new HttpError(422, 'Použijte fotku JPEG, PNG nebo WebP s nejvýše 40 megapixely.');
        }
        try {
            return $this->files->upload($path, $mime, 'vozidlo.' . $extension, 'vehicle-plates')['id'];
        } catch (\RuntimeException) {
            throw new HttpError(502, 'Fotku se nepodařilo uložit. Zkuste to znovu.');
        }
    }
}
