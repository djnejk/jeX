<?php
declare(strict_types=1);

namespace App\Vehicles;

use App\Core\{Database,HttpError,Validator};
use App\Files\CdnFiles;

final class VehiclePlates
{
    public const PHOTO_BYTES = 10 * 1024 * 1024;
    public const KW_TO_HP = 1.3596216173;
    public const FUELS = [
        'petrol'=>'Benzín', 'diesel'=>'Diesel', 'hybrid'=>'Hybrid', 'plug-in-hybrid'=>'Plug-in hybrid',
        'electric'=>'Elektro', 'cng'=>'CNG', 'lpg'=>'LPG', 'hydrogen'=>'Vodík', 'other'=>'Jiné',
    ];
    public const FORM_FIELDS = ['label','registration','vin','make','model','model_year','fuel','engine_liters','power_kw'];
    private const PHOTO_TYPES = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];

    public function __construct(private Database $db, private int $ownerId, private CdnFiles $files)
    {
    }

    public function listing(): array
    {
        return $this->db->all('SELECT * FROM vehicle_plates WHERE owner_id=? ORDER BY id DESC', [$this->ownerId]);
    }

    public function save(array $input, array $photo, ?int $id = null): void
    {
        if ($id !== null && $this->db->one('SELECT id FROM vehicle_plates WHERE id=? AND owner_id=?', [$id,$this->ownerId]) === null) {
            throw new HttpError(404, 'Vozidlo nebylo nalezeno.');
        }
        $label = Validator::text($input['label'] ?? '', 'label', 100);
        $registration = Validator::text($input['registration'] ?? '', 'registration', 24);
        $registration = mb_strtoupper(preg_replace('/\s+/u', ' ', $registration) ?? '');
        if (!preg_match('/^[A-Z0-9][A-Z0-9 -]{0,23}$/D', $registration)) {
            throw new HttpError(422, 'Zadejte značku pomocí písmen A–Z, číslic, mezer nebo pomlček.');
        }
        $vin = strtoupper(Validator::text($input['vin'] ?? '', 'vin', 17, false));
        if ($vin !== '' && !preg_match('/^[A-HJ-NPR-Z0-9]{17}$/D', $vin)) {
            throw new HttpError(422, 'VIN musí mít 17 znaků bez písmen I, O a Q.');
        }
        $make = Validator::text($input['make'] ?? '', 'make', 80, false);
        $model = Validator::text($input['model'] ?? '', 'model', 80, false);
        $year = Validator::text($input['model_year'] ?? '', 'model_year', 4, false);
        $maxYear = (int) (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Prague')))->format('Y') + 1;
        if ($year !== '' && (!ctype_digit($year) || (int) $year < 1886 || (int) $year > $maxYear)) {
            throw new HttpError(422, "Zadejte ročník od 1886 do $maxYear.");
        }
        $fuel = Validator::text($input['fuel'] ?? '', 'fuel', 24, false);
        if ($fuel !== '' && !isset(self::FUELS[$fuel])) {
            throw new HttpError(422, 'Vyberte některý z nabízených druhů paliva.');
        }
        $engine = $this->optionalDecimal($input['engine_liters'] ?? '', 'engine_liters', 2, 3, 'Objem motoru');
        $power = $this->optionalDecimal($input['power_kw'] ?? '', 'power_kw', 4, 2, 'Výkon');
        $fields = [$label,$registration,$vin ?: null,$make !== '' ? $make : null,$model !== '' ? $model : null,
            $year === '' ? null : (int) $year,$fuel ?: null,$engine,$power,$this->uploadPhoto($photo)];
        if ($id !== null) {
            $this->db->run(
                'UPDATE vehicle_plates SET label=?,registration=?,vin=?,make=?,model=?,model_year=?,fuel=?,engine_liters=?,power_kw=?,
                 photo_file_id=COALESCE(?,photo_file_id) WHERE id=? AND owner_id=?',
                [...$fields,$id,$this->ownerId]
            );
            return;
        }
        $this->db->run(
            'INSERT INTO vehicle_plates (label,registration,vin,make,model,model_year,fuel,engine_liters,power_kw,photo_file_id,owner_id,created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [...$fields,$this->ownerId,Database::now()]
        );
    }

    private function optionalDecimal(mixed $value, string $field, int $whole, int $fraction, string $label): ?string
    {
        $text = str_replace(',', '.', Validator::text($value, $field, 12, false));
        if ($text === '') {
            return null;
        }
        if (!preg_match('/^[0-9]{1,' . $whole . '}(?:\.[0-9]{1,' . $fraction . '})?$/D', $text) || (float) $text <= 0) {
            throw new HttpError(422, "$label musí být kladné číslo s nejvýše $whole číslicemi před a $fraction za desetinnou čárkou.");
        }
        return $text;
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
