# Databáze

Schéma vývojové větve. Obsahuje přihlašovací základ, složky, poznámky a registrační značky.

Vygenerováno ze všech verzovaných migrací do izolované DB. Produkční číselné FK jsou BIGINT UNSIGNED, PK AUTO_INCREMENT; všechny produkční tabulky InnoDB utf8mb4. SQLite je pouze testovací dialekt. Přesná definice a indexy viz database/migrations.

## audit_logs

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| user_id | INTEGER | ne | NULL |  |
| action | VARCHAR(80) | ano | NULL |  |
| request_id | VARCHAR(32) | ano | NULL |  |
| created_at | DATETIME | ano | NULL |  |
| entity_type | VARCHAR(40) | ne | NULL |  |
| entity_id | INTEGER | ne | NULL |  |
| context | TEXT | ne | NULL |  |

Vazby:

- user_id → users.id, ON DELETE SET NULL.

## database_migrations

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| version | VARCHAR(100) | ne | NULL | ano |
| checksum | VARCHAR(64) | ano | NULL |  |
| applied_at | DATETIME | ano | NULL |  |

## login_attempts

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | VARCHAR(64) | ne | NULL | ano |
| attempts | INTEGER | ano | NULL |  |
| window_start | DATETIME | ano | NULL |  |

## note_folders

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| name | VARCHAR(120) | ano | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE CASCADE.

## notes

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| folder_id | INTEGER | ne | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| body | TEXT | ano | NULL |  |
| kind | VARCHAR(16) | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |
| body_html | TEXT | ne | NULL |  |

Vazby:

- folder_id → note_folders.id, ON DELETE RESTRICT.
- owner_id → note_folders.owner_id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE CASCADE.

## password_reset_tokens

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| user_id | INTEGER | ano | NULL |  |
| token_hash | VARCHAR(64) | ano | NULL |  |
| expires_at | DATETIME | ano | NULL |  |
| used_at | DATETIME | ne | NULL |  |

Vazby:

- user_id → users.id, ON DELETE CASCADE.

## user_sessions

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | VARCHAR(64) | ne | NULL | ano |
| user_id | INTEGER | ano | NULL |  |
| session_version | INTEGER | ano | NULL |  |
| expires_at | DATETIME | ano | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- user_id → users.id, ON DELETE CASCADE.

## users

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| username | VARCHAR(80) | ano | NULL |  |
| email | VARCHAR(190) | ano | NULL |  |
| full_name | VARCHAR(190) | ano | NULL |  |
| password_hash | VARCHAR(255) | ano | NULL |  |
| role | VARCHAR(20) | ano | 'owner' |  |
| active | INTEGER | ano | 1 |  |
| must_change_password | INTEGER | ano | 0 |  |
| session_version | INTEGER | ano | 1 |  |
| last_login_at | DATETIME | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

## vehicle_plates

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| label | VARCHAR(100) | ano | NULL |  |
| registration | VARCHAR(24) | ano | NULL |  |
| photo_file_id | INTEGER | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |
| vin | VARCHAR(17) | ne | NULL |  |
| make | VARCHAR(80) | ne | NULL |  |
| model | VARCHAR(80) | ne | NULL |  |
| model_year | SMALLINT | ne | NULL |  |
| fuel | VARCHAR(24) | ne | NULL |  |
| engine_liters | DECIMAL(5,3) | ne | NULL |  |
| power_kw | DECIMAL(6,2) | ne | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE CASCADE.
