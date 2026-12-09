# Databáze

Toto je zachované schéma původní aplikace. Ve větvi dev je aktivní pouze přihlašovací a session základ; přítomnost tabulek neznamená implementované funkce. Existující data ani aplikované migrace se v této fázi nemažou.

Vygenerováno ze všech verzovaných migrací do izolované DB. Produkční číselné FK jsou BIGINT UNSIGNED, PK AUTO_INCREMENT; všechny produkční tabulky InnoDB utf8mb4. SQLite je pouze testovací dialekt. Přesná definice a indexy viz database/migrations.

## activity_logs

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| actor_id | INTEGER | ano | NULL |  |
| action | VARCHAR(80) | ano | NULL |  |
| entity_type | VARCHAR(40) | ano | NULL |  |
| entity_id | INTEGER | ano | NULL |  |
| summary | VARCHAR(255) | ano | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- actor_id → users.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## api_tokens

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| user_id | INTEGER | ano | NULL |  |
| name | VARCHAR(80) | ano | NULL |  |
| token_hash | VARCHAR(64) | ano | NULL |  |
| session_version | INTEGER | ano | NULL |  |
| expires_at | DATETIME | ano | NULL |  |
| created_at | DATETIME | ano | NULL |  |
| last_used_at | DATETIME | ne | NULL |  |
| revoked_at | DATETIME | ne | NULL |  |

Vazby:

- user_id → users.id, ON DELETE CASCADE.

## application_settings

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| user_id | INTEGER | ano | NULL |  |
| setting_key | VARCHAR(80) | ano | NULL |  |
| value | TEXT | ano | NULL |  |

Vazby:

- user_id → users.id, ON DELETE CASCADE.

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

## billing_item_allocations

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| billing_item_id | INTEGER | ano | NULL |  |
| invoice_id | INTEGER | ano | NULL |  |
| position | INTEGER | ano | NULL |  |
| item_snapshot | TEXT | ano | NULL |  |
| released_at | DATETIME | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- invoice_id → invoices.id, ON DELETE RESTRICT.
- billing_item_id → billing_items.id, ON DELETE RESTRICT.

## billing_items

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| project_id | INTEGER | ano | NULL |  |
| task_id | INTEGER | ne | NULL |  |
| title | VARCHAR(500) | ano | NULL |  |
| description | TEXT | ano | NULL |  |
| quantity_milli | BIGINT | ano | NULL |  |
| unit | VARCHAR(30) | ano | NULL |  |
| unit_price_minor | BIGINT | ano | NULL |  |
| discount_bp | INTEGER | ano | NULL |  |
| vat_bp | INTEGER | ano | NULL |  |
| base_minor | BIGINT | ano | NULL |  |
| tax_minor | BIGINT | ano | NULL |  |
| total_minor | BIGINT | ano | NULL |  |
| currency | VARCHAR(3) | ano | NULL |  |
| state | VARCHAR(20) | ano | 'planned' |  |
| current_invoice_id | INTEGER | ne | NULL |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |

Vazby:

- current_invoice_id → invoices.id, ON DELETE RESTRICT.
- task_id → tasks.id, ON DELETE RESTRICT.
- project_id → projects.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## calendar_events

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| description | TEXT | ano | NULL |  |
| project_id | INTEGER | ne | NULL |  |
| subject_id | INTEGER | ne | NULL |  |
| all_day | INTEGER | ano | 1 |  |
| starts_on | DATE | ne | NULL |  |
| ends_on | DATE | ne | NULL |  |
| starts_at | DATETIME | ne | NULL |  |
| ends_at | DATETIME | ne | NULL |  |
| status | VARCHAR(20) | ano | 'active' |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |

Vazby:

- subject_id → subjects.id, ON DELETE RESTRICT.
- project_id → projects.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## calendar_feeds

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| sources | TEXT | ano | NULL |  |
| token_hash | VARCHAR(64) | ano | NULL |  |
| revoked_at | DATETIME | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.

## client_invitations

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| client_id | INTEGER | ano | NULL |  |
| user_id | INTEGER | ano | NULL |  |
| owner_id | INTEGER | ano | NULL |  |
| token_hash | VARCHAR(64) | ano | NULL |  |
| email | VARCHAR(190) | ano | NULL |  |
| delivery | VARCHAR(20) | ano | NULL |  |
| expires_at | DATETIME | ano | NULL |  |
| used_at | DATETIME | ne | NULL |  |
| revoked_at | DATETIME | ne | NULL |  |
| job_id | INTEGER | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- job_id → notification_jobs.id, ON DELETE SET NULL.
- owner_id → users.id, ON DELETE RESTRICT.
- user_id → users.id, ON DELETE RESTRICT.
- client_id → clients.id, ON DELETE RESTRICT.

## client_requests

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| project_id | INTEGER | ano | NULL |  |
| author_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| body | TEXT | ano | NULL |  |
| status | VARCHAR(20) | ano | 'pending' |  |
| response | TEXT | ano | NULL |  |
| converted_task_id | INTEGER | ne | NULL |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| reviewed_at | DATETIME | ne | NULL |  |

Vazby:

- converted_task_id → tasks.id, ON DELETE RESTRICT.
- author_id → users.id, ON DELETE RESTRICT.
- project_id → projects.id, ON DELETE RESTRICT.

## client_users

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| client_id | INTEGER | ano | NULL | ano |
| user_id | INTEGER | ano | NULL | ano |
| created_at | DATETIME | ano | NULL |  |
| invoice_access | INTEGER | ano | 0 |  |
| onboarding_status | VARCHAR(20) | ano | 'active' |  |

Vazby:

- user_id → users.id, ON DELETE RESTRICT.
- client_id → clients.id, ON DELETE RESTRICT.

## clients

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| type | VARCHAR(30) | ano | 'company' |  |
| contact_name | VARCHAR(190) | ano | '' |  |
| email | VARCHAR(190) | ano | '' |  |
| billing_email | VARCHAR(190) | ano | '' |  |
| phone | VARCHAR(50) | ano | '' |  |
| website | VARCHAR(255) | ano | '' |  |
| street | VARCHAR(190) | ano | '' |  |
| city | VARCHAR(100) | ano | '' |  |
| postal_code | VARCHAR(20) | ano | '' |  |
| country | VARCHAR(2) | ano | 'CZ' |  |
| company_id | VARCHAR(30) | ano | '' |  |
| vat_id | VARCHAR(30) | ano | '' |  |
| description | TEXT | ano | NULL |  |
| status | VARCHAR(30) | ano | 'active' |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |
| vat_payer | INTEGER | ano | 0 |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.

## comments

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| project_id | INTEGER | ano | NULL |  |
| task_id | INTEGER | ne | NULL |  |
| author_id | INTEGER | ano | NULL |  |
| body | TEXT | ano | NULL |  |
| visibility | VARCHAR(20) | ano | 'internal' |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |
| version | INTEGER | ano | 1 |  |

Vazby:

- author_id → users.id, ON DELETE RESTRICT.
- task_id → tasks.id, ON DELETE RESTRICT.
- project_id → projects.id, ON DELETE RESTRICT.

## cron_execution_logs

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| command | VARCHAR(80) | ano | NULL |  |
| started_at | DATETIME | ano | NULL |  |
| finished_at | DATETIME | ne | NULL |  |
| duration_ms | INTEGER | ne | NULL |  |
| status | VARCHAR(20) | ano | NULL |  |
| error_code | VARCHAR(100) | ne | NULL |  |

## database_migrations

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| version | VARCHAR(100) | ne | NULL | ano |
| checksum | VARCHAR(64) | ano | NULL |  |
| applied_at | DATETIME | ano | NULL |  |

## inbox_items

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| user_id | INTEGER | ano | NULL |  |
| event_key | VARCHAR(190) | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| body | TEXT | ano | NULL |  |
| target_path | VARCHAR(190) | ne | NULL |  |
| is_read | INTEGER | ano | 0 |  |
| status | VARCHAR(20) | ano | 'open' |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- user_id → users.id, ON DELETE CASCADE.

## invoice_correction_items

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| correction_id | INTEGER | ano | NULL |  |
| original_item_id | INTEGER | ano | NULL |  |
| base_minor | BIGINT | ano | NULL |  |
| tax_minor | BIGINT | ano | NULL |  |
| tax_czk_minor | BIGINT | ne | NULL |  |

Vazby:

- original_item_id → invoice_items.id, ON DELETE RESTRICT.
- correction_id → invoice_corrections.id, ON DELETE RESTRICT.

## invoice_corrections

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| invoice_id | INTEGER | ano | NULL |  |
| owner_id | INTEGER | ano | NULL |  |
| number | VARCHAR(120) | ano | NULL |  |
| reason | TEXT | ano | NULL |  |
| reason_date | DATE | ano | NULL |  |
| issue_date | DATE | ano | NULL |  |
| currency | VARCHAR(3) | ano | NULL |  |
| total_minor | BIGINT | ano | NULL |  |
| snapshot | TEXT | ano | NULL |  |
| snapshot_hash | VARCHAR(64) | ano | NULL |  |
| pdf_key | VARCHAR(48) | ano | NULL |  |
| pdf_hash | VARCHAR(64) | ano | NULL |  |
| request_key | VARCHAR(64) | ano | NULL |  |
| created_at | DATETIME | ano | NULL |  |
| kind | VARCHAR(20) | ano | 'full' |  |
| request_hash | VARCHAR(64) | ne | NULL |  |
| tax_czk_minor | BIGINT | ne | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.
- invoice_id → invoices.id, ON DELETE RESTRICT.

## invoice_items

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| invoice_id | INTEGER | ano | NULL |  |
| position | INTEGER | ano | NULL |  |
| title | VARCHAR(500) | ano | NULL |  |
| quantity_milli | BIGINT | ano | NULL |  |
| unit | VARCHAR(30) | ano | NULL |  |
| unit_price_minor | BIGINT | ano | NULL |  |
| discount_bp | INTEGER | ano | NULL |  |
| vat_bp | INTEGER | ano | NULL |  |
| base_minor | BIGINT | ano | NULL |  |
| tax_minor | BIGINT | ano | NULL |  |
| total_minor | BIGINT | ano | NULL |  |
| tax_czk_minor | BIGINT | ne | NULL |  |

Vazby:

- invoice_id → invoices.id, ON DELETE CASCADE.

## invoice_number_sequences

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| owner_id | INTEGER | ano | NULL | ano |
| sequence_year | INTEGER | ano | NULL | ano |
| next_number | INTEGER | ano | 1 |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.

## invoice_payments

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| invoice_id | INTEGER | ano | NULL |  |
| owner_id | INTEGER | ano | NULL |  |
| amount_minor | BIGINT | ano | NULL |  |
| paid_on | DATE | ano | NULL |  |
| method | VARCHAR(30) | ano | NULL |  |
| note | TEXT | ano | NULL |  |
| idempotency_key | VARCHAR(64) | ano | NULL |  |
| reversed_at | DATETIME | ne | NULL |  |
| reversal_reason | TEXT | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.
- invoice_id → invoices.id, ON DELETE RESTRICT.

## invoice_refunds

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| invoice_id | INTEGER | ano | NULL |  |
| owner_id | INTEGER | ano | NULL |  |
| amount_minor | BIGINT | ano | NULL |  |
| paid_on | DATE | ano | NULL |  |
| method | VARCHAR(30) | ano | NULL |  |
| note | TEXT | ano | NULL |  |
| idempotency_key | VARCHAR(64) | ano | NULL |  |
| reversed_at | DATETIME | ne | NULL |  |
| reversal_reason | TEXT | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.
- invoice_id → invoices.id, ON DELETE RESTRICT.

## invoices

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| client_id | INTEGER | ne | NULL |  |
| project_id | INTEGER | ne | NULL |  |
| number | VARCHAR(60) | ne | NULL |  |
| state | VARCHAR(20) | ano | 'draft' |  |
| issue_date | DATE | ano | NULL |  |
| due_date | DATE | ano | NULL |  |
| taxable_date | DATE | ne | NULL |  |
| currency | VARCHAR(3) | ano | NULL |  |
| supplier_snapshot | TEXT | ano | NULL |  |
| customer_snapshot | TEXT | ano | NULL |  |
| billing_snapshot | TEXT | ano | NULL |  |
| subtotal_minor | BIGINT | ano | NULL |  |
| tax_minor | BIGINT | ano | NULL |  |
| total_minor | BIGINT | ano | NULL |  |
| issued_snapshot | TEXT | ne | NULL |  |
| snapshot_hash | VARCHAR(64) | ne | NULL |  |
| pdf_key | VARCHAR(64) | ne | NULL |  |
| pdf_hash | VARCHAR(64) | ne | NULL |  |
| void_reason | TEXT | ne | NULL |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |
| issued_at | DATETIME | ne | NULL |  |
| corrected_minor | BIGINT | ano | 0 |  |
| tax_czk_minor | BIGINT | ne | NULL |  |

Vazby:

- project_id → projects.id, ON DELETE RESTRICT.
- client_id → clients.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## login_attempts

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | VARCHAR(64) | ne | NULL | ano |
| attempts | INTEGER | ano | NULL |  |
| window_start | DATETIME | ano | NULL |  |

## note_categories

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(100) | ano | NULL |  |
| system_key | VARCHAR(40) | ne | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.

## note_tags

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| note_id | INTEGER | ano | NULL | ano |
| tag_id | INTEGER | ano | NULL | ano |

Vazby:

- tag_id → tags.id, ON DELETE CASCADE.
- note_id → notes.id, ON DELETE CASCADE.

## notes

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | '' |  |
| description | TEXT | ano | NULL |  |
| category_id | INTEGER | ne | NULL |  |
| project_id | INTEGER | ne | NULL |  |
| subject_id | INTEGER | ne | NULL |  |
| task_id | INTEGER | ne | NULL |  |
| client_id | INTEGER | ne | NULL |  |
| period_id | INTEGER | ne | NULL |  |
| pinned | INTEGER | ano | 0 |  |
| processed | INTEGER | ano | 0 |  |
| status | VARCHAR(30) | ano | 'active' |  |
| converted_task_id | INTEGER | ne | NULL |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |
| client_visible | INTEGER | ano | 0 |  |

Vazby:

- converted_task_id → tasks.id, ON DELETE RESTRICT.
- period_id → study_periods.id, ON DELETE RESTRICT.
- client_id → clients.id, ON DELETE RESTRICT.
- task_id → tasks.id, ON DELETE RESTRICT.
- subject_id → subjects.id, ON DELETE RESTRICT.
- project_id → projects.id, ON DELETE RESTRICT.
- category_id → note_categories.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## notification_delivery_attempts

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| job_id | INTEGER | ano | NULL |  |
| attempt | INTEGER | ano | NULL |  |
| result | VARCHAR(30) | ano | NULL |  |
| error_code | VARCHAR(100) | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- job_id → notification_jobs.id, ON DELETE CASCADE.

## notification_events

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| user_id | INTEGER | ano | NULL | ano |
| event_key | VARCHAR(190) | ano | NULL | ano |
| event_type | VARCHAR(60) | ano | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- user_id → users.id, ON DELETE CASCADE.

## notification_jobs

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| user_id | INTEGER | ano | NULL |  |
| channel | VARCHAR(30) | ano | NULL |  |
| type | VARCHAR(80) | ano | NULL |  |
| payload | TEXT | ano | NULL |  |
| dedupe_key | VARCHAR(190) | ano | NULL |  |
| priority | INTEGER | ano | 0 |  |
| status | VARCHAR(20) | ano | 'pending' |  |
| attempts | INTEGER | ano | 0 |  |
| max_attempts | INTEGER | ano | NULL |  |
| available_at | DATETIME | ano | NULL |  |
| lease_token | VARCHAR(64) | ne | NULL |  |
| locked_until | DATETIME | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |
| finished_at | DATETIME | ne | NULL |  |
| last_error | VARCHAR(100) | ne | NULL |  |

Vazby:

- user_id → users.id, ON DELETE RESTRICT.

## notification_preferences

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| user_id | INTEGER | ano | NULL | ano |
| event_type | VARCHAR(60) | ano | NULL | ano |
| inbox_enabled | INTEGER | ano | NULL |  |
| email_enabled | INTEGER | ano | NULL |  |
| push_enabled | INTEGER | ano | NULL |  |
| version | INTEGER | ano | 1 |  |
| updated_at | DATETIME | ano | NULL |  |

Vazby:

- user_id → users.id, ON DELETE CASCADE.

## operational_alerts

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| alert_key | VARCHAR(100) | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| body | TEXT | ano | NULL |  |
| active | INTEGER | ano | 1 |  |
| generation | INTEGER | ano | 1 |  |
| opened_at | DATETIME | ano | NULL |  |
| observed_at | DATETIME | ano | NULL |  |
| resolved_at | DATETIME | ne | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.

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

## project_backlog_items

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| project_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| description | TEXT | ano | NULL |  |
| priority | INTEGER | ano | 2 |  |
| position | INTEGER | ano | 0 |  |
| status | VARCHAR(30) | ano | 'active' |  |
| converted_task_id | INTEGER | ne | NULL |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- converted_task_id → tasks.id, ON DELETE RESTRICT.
- project_id → projects.id, ON DELETE CASCADE.

## project_costs

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| project_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| description | TEXT | ano | NULL |  |
| amount_minor | BIGINT | ano | NULL |  |
| currency | VARCHAR(3) | ano | NULL |  |
| state | VARCHAR(20) | ano | NULL |  |
| incurred_on | DATE | ne | NULL |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |

Vazby:

- project_id → projects.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## project_permissions

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| project_id | INTEGER | ano | NULL | ano |
| user_id | INTEGER | ano | NULL | ano |
| view_tasks | INTEGER | ano | 0 |  |
| can_comment | INTEGER | ano | 0 |  |
| request_task | INTEGER | ano | 0 |  |
| created_at | DATETIME | ano | NULL |  |
| view_finance | INTEGER | ano | 0 |  |
| view_invoices | INTEGER | ano | 0 |  |

Vazby:

- user_id → users.id, ON DELETE CASCADE.
- project_id → projects.id, ON DELETE CASCADE.

## project_tags

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| project_id | INTEGER | ano | NULL | ano |
| tag_id | INTEGER | ano | NULL | ano |

Vazby:

- tag_id → tags.id, ON DELETE CASCADE.
- project_id → projects.id, ON DELETE CASCADE.

## projects

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| description | TEXT | ano | NULL |  |
| type | VARCHAR(20) | ano | 'personal' |  |
| status | VARCHAR(30) | ano | 'idea' |  |
| priority | INTEGER | ano | 2 |  |
| color | VARCHAR(7) | ano | '#7367f0' |  |
| subject_id | INTEGER | ne | NULL |  |
| client_id | INTEGER | ne | NULL |  |
| start_date | DATE | ne | NULL |  |
| due_date | DATE | ne | NULL |  |
| completed_at | DATETIME | ne | NULL |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |
| client_description | TEXT | ano | '' |  |
| summary | VARCHAR(500) | ano | '' |  |
| icon | VARCHAR(30) | ano | 'projects' |  |

Vazby:

- client_id → clients.id, ON DELETE RESTRICT.
- subject_id → subjects.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## recurring_occurrences

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| service_id | INTEGER | ano | NULL |  |
| period_start | DATE | ano | NULL |  |
| period_end | DATE | ano | NULL |  |
| amount_minor | BIGINT | ano | NULL |  |
| currency | VARCHAR(3) | ano | NULL |  |
| snapshot | TEXT | ano | NULL |  |
| status | VARCHAR(20) | ano | NULL |  |
| invoice_id | INTEGER | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- invoice_id → invoices.id, ON DELETE RESTRICT.
- service_id → recurring_services.id, ON DELETE RESTRICT.

## recurring_pauses

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| service_id | INTEGER | ano | NULL |  |
| starts_on | DATE | ano | NULL |  |
| ends_on | DATE | ne | NULL |  |

Vazby:

- service_id → recurring_services.id, ON DELETE RESTRICT.

## recurring_services

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| project_id | INTEGER | ano | NULL |  |
| client_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| description | TEXT | ano | NULL |  |
| amount_minor | BIGINT | ano | NULL |  |
| currency | VARCHAR(3) | ano | NULL |  |
| vat_bp | INTEGER | ano | 0 |  |
| start_date | DATE | ano | NULL |  |
| anchor_date | DATE | ano | NULL |  |
| interval_unit | VARCHAR(10) | ano | NULL |  |
| interval_count | INTEGER | ano | NULL |  |
| next_index | INTEGER | ano | 0 |  |
| next_bill_on | DATE | ano | NULL |  |
| end_date | DATE | ne | NULL |  |
| status | VARCHAR(20) | ano | 'active' |  |
| mode | VARCHAR(20) | ano | 'draft' |  |
| allow_auto_issue | INTEGER | ano | 0 |  |
| due_days | INTEGER | ano | 14 |  |
| last_error | VARCHAR(100) | ne | NULL |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |
| exchange_settings | TEXT | ne | NULL |  |

Vazby:

- client_id → clients.id, ON DELETE RESTRICT.
- project_id → projects.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## sharing_tokens

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| project_id | INTEGER | ano | NULL |  |
| token_hash | VARCHAR(64) | ano | NULL |  |
| expires_at | DATETIME | ne | NULL |  |
| revoked_at | DATETIME | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |

Vazby:

- project_id → projects.id, ON DELETE CASCADE.

## study_periods

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| description | TEXT | ano | NULL |  |
| start_date | DATE | ne | NULL |  |
| end_date | DATE | ne | NULL |  |
| status | VARCHAR(30) | ano | 'active' |  |
| is_current | INTEGER | ano | 0 |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.

## subjects

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| period_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| abbreviation | VARCHAR(30) | ano | '' |  |
| teacher | VARCHAR(190) | ano | '' |  |
| color | VARCHAR(7) | ano | '#7367f0' |  |
| description | TEXT | ano | NULL |  |
| status | VARCHAR(30) | ano | 'active' |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |

Vazby:

- period_id → study_periods.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

## tags

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(60) | ano | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE CASCADE.

## task_checklist_items

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| task_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| position | INTEGER | ano | 0 |  |
| completed | INTEGER | ano | 0 |  |

Vazby:

- task_id → tasks.id, ON DELETE CASCADE.

## task_reminder_jobs

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| job_id | INTEGER | ne | NULL | ano |
| reminder_id | INTEGER | ano | NULL |  |
| generation | INTEGER | ano | NULL |  |

Vazby:

- reminder_id → task_reminders.id, ON DELETE CASCADE.
- job_id → notification_jobs.id, ON DELETE CASCADE.

## task_reminders

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| task_id | INTEGER | ano | NULL |  |
| owner_id | INTEGER | ano | NULL |  |
| kind | VARCHAR(20) | ano | NULL |  |
| offset_minutes | INTEGER | ne | NULL |  |
| absolute_at | DATETIME | ne | NULL |  |
| scheduled_at | DATETIME | ne | NULL |  |
| email_enabled | INTEGER | ano | 0 |  |
| push_enabled | INTEGER | ano | 0 |  |
| enabled | INTEGER | ano | 1 |  |
| status | VARCHAR(20) | ano | NULL |  |
| generation | INTEGER | ano | 1 |  |
| version | INTEGER | ano | 1 |  |
| dispatched_at | DATETIME | ne | NULL |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |

Vazby:

- owner_id → users.id, ON DELETE RESTRICT.
- task_id → tasks.id, ON DELETE CASCADE.

## task_tags

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| task_id | INTEGER | ano | NULL | ano |
| tag_id | INTEGER | ano | NULL | ano |

Vazby:

- tag_id → tags.id, ON DELETE CASCADE.
- task_id → tasks.id, ON DELETE CASCADE.

## tasks

| Sloupec | Typ | Povinný | Výchozí | PK |
|---|---|---|---|---|
| id | INTEGER | ne | NULL | ano |
| owner_id | INTEGER | ano | NULL |  |
| title | VARCHAR(190) | ano | NULL |  |
| description | TEXT | ano | NULL |  |
| project_id | INTEGER | ne | NULL |  |
| subject_id | INTEGER | ne | NULL |  |
| status | VARCHAR(30) | ano | 'new' |  |
| priority | INTEGER | ano | 2 |  |
| start_date | DATE | ne | NULL |  |
| due_date | DATE | ne | NULL |  |
| due_at | DATETIME | ne | NULL |  |
| completed_at | DATETIME | ne | NULL |  |
| estimated_minutes | INTEGER | ne | NULL |  |
| client_visible | INTEGER | ano | 0 |  |
| version | INTEGER | ano | 1 |  |
| created_at | DATETIME | ano | NULL |  |
| updated_at | DATETIME | ano | NULL |  |
| client_description | TEXT | ano | '' |  |

Vazby:

- subject_id → subjects.id, ON DELETE RESTRICT.
- project_id → projects.id, ON DELETE RESTRICT.
- owner_id → users.id, ON DELETE RESTRICT.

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
