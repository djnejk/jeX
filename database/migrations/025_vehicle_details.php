<?php
declare(strict_types=1);

use App\Core\Database;

return static function (Database $db): void {
    $existing = array_column(
        $db->all($db->isMysql() ? 'SHOW COLUMNS FROM vehicle_plates' : 'PRAGMA table_info(vehicle_plates)'),
        $db->isMysql() ? 'Field' : 'name'
    );
    $columns = [
        'vin' => 'VARCHAR(17)',
        'make' => 'VARCHAR(80)',
        'model' => 'VARCHAR(80)',
        'model_year' => 'SMALLINT',
        'fuel' => 'VARCHAR(24)',
        'engine_liters' => 'DECIMAL(5,3)',
        'power_kw' => 'DECIMAL(6,2)',
    ];
    foreach ($columns as $column => $type) {
        if (!in_array($column, $existing, true)) {
            $db->run("ALTER TABLE vehicle_plates ADD COLUMN $column $type NULL");
        }
    }
};
