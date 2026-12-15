# SPESIFIKASI FINAL MODUL 11
# NOTIFIKASI, AUDIT TRAIL, WORKFLOW, DAN INTEGRASI SISTEM

**Proyek:** SalamPOS 2.0  
**Status:** DIKUNCI — BASELINE RESMI  
**Arsitektur:** Modular Monolith, Multi-Tenant, Event-Driven Shared Services  
**Teknologi:** Laravel 11+, MySQL 8.0+, Redis Queue, Transactional Outbox  

---

# BAGIAN I — TUJUAN, PRINSIP, DAN TATA KELOLA ARSITEKTUR

## 1. Tujuan Modul

Modul 11 merupakan fondasi infrastruktur dan *shared services* bersama (*cross-cutting concern*) bagi seluruh modul bisnis SalamPOS 2.0 (Modul 1 hingga Modul 10). 

Modul ini bertanggung jawab atas:
1. **Notification Hub:** Pengiriman notifikasi multi-kanal (*in-app*, WhatsApp, email, browser push) dengan manajemen templat dan preferensi pengguna.
2. **Audit Trail & Immutability:** Pencatatan perubahan data kritis (*before/after snapshot*) secara *append-only* untuk kepatuhan regulasi, audit forensik, dan investigasi fraud.
3. **Activity Log:** Pencatatan kronologis aktivitas operasional pengguna dalam bahasa bisnis (*human-readable activity narrative*).
4. **Unified Workflow Engine:** Definisi alur persetujuan bertingkat (*multi-step approvals*) dan orkestrasi matriks otorisasi lintas modul.
5. **Event-Driven Automation Engine:** Penilaian kondisi bisnis (*Event-Condition-Action*) dan eksekusi aksi otomatis yang aman (*whitelisted safe actions*).
6. **Transactional Outbound Webhook:** Pengiriman event perubahan data ke sistem eksternal dengan jaminan *at-least-once delivery*, idempotency, tanda tangan kriptografis HMAC, dan proteksi anti-SSRF.
7. **Secure Credential Vault:** Pengelolaan API Keys eksternal (terenkripsi *at rest*) dan penerbitan API keys mitra (disimpan dalam bentuk *salted cryptographic hash*).
8. **Transactional Outbox & Error Resilience:** Menghindari *dual-write anomaly* antara database dan antrean message broker, serta memantau kesehatan integrasi sistem.

---

## 2. Prinsip Arsitektur Utama

1. **Shared Infrastructure, Not Business Duplication:**  
   Modul 11 tidak membuat ulang tabel permohonan persetujuan. Tabel `approval_requests` tetap menjadi infrastruktur permohonan bersama yang diinisiasi di Modul 3. Modul 11 menyediakan mesin definisi alur (`workflow_definitions`, `workflow_steps`) dan pencatatan riwayat persetujuan audit (`approval_logs`).
2. **Append-Only Immutability:**  
   Tabel `audit_logs` dan `activity_logs` bersifat murni *write-only* / *append-only*. Tidak ada perintah `UPDATE` atau `DELETE` yang diizinkan melalui API aplikasi, dan dilindungi kebijakan retensi data berbasis cold-storage.
3. **Sensitive Data Sanitization & Zero Knowledge:**  
   Data sensitif seperti password hash, PIN supervisor, token WhatsApp, API Secret, CVV, dan informasi kartu perbankan wajib disanitasi (*redacted* menjadi `[REDACTED]`) sebelum snapshot JSON ditulis ke tabel audit.
4. **Decoupled Asynchronous Processing via Transactional Outbox:**  
   Operasi pengiriman notifikasi eksternal (WA, email) dan webhook tidak pernah dijalankan langsung di thread HTTP request transaksi kasir/penjualan. Event dicatat di `integration_outbox` dalam transaksi database yang sama, lalu diproses oleh background worker via Redis.
5. **Whitelisted Safe Automation Actions:**  
   Engine otomatisasi (*ECA*) hanya diperbolehkan mengeksekusi daftar aksi terdaftar (*whitelisted actions*) seperti mengirim notifikasi, membuat permohonan approval, memicu alert reorder stok, atau menandai tag pelanggan. Dilarang mengeksekusi *arbitrary code* atau *eval*.
6. **Robust Webhook Security & Anti-SSRF:**  
   Webhook keluar wajib ditandatangani dengan HMAC-SHA256 pada header HTTP, menyertakan timestamp, payload idempotency key, serta memvalidasi alamat IP target guna mencegah serangan *Server-Side Request Forgery* (SSRF) ke jaringan privat/lokal.

---

# BAGIAN II — DAFTAR RESMI 16 TABEL MODUL 11

| No. | Nama Tabel | Klasifikasi | Tanggung Jawab Utama |
|---|---|---|---|
| 1 | `system_notifications` | Notifikasi | Salinan notifikasi per pengguna dengan status baca dan kanal pengiriman |
| 2 | `notification_templates` | Notifikasi | Templat pesan dinamis berbasis slug dengan placeholder variabel |
| 3 | `user_notification_preferences` | Notifikasi | Preferensi opt-in/opt-out per pengguna dan kanal komunikasi |
| 4 | `audit_logs` | Audit Trail | Log rekaman mutasi data kritis (*before vs after diff*), append-only |
| 5 | `activity_logs` | Audit Trail | Narasi kronologis aktivitas bisnis pengguna (*user action audit*) |
| 6 | `workflow_definitions` | Workflow | Definisi master alur kerja persetujuan per tipe dokumen |
| 7 | `workflow_steps` | Workflow | Tahapan hirarkis persetujuan (*approval chain*), SLA, dan approver |
| 8 | `approval_logs` | Workflow | Jejak riwayat audit setiap aksi persetujuan/penolakan approval |
| 9 | `automation_rules` | Otomasi | Aturan Event-Condition-Action (ECA) berbasis trigger sistem |
| 10 | `automation_execution_logs` | Otomasi | Riwayat eksekusi aturan otomatisasi, status, dan waktu eksekusi |
| 11 | `outbound_webhooks` | Integrasi | Registrasi endpoint webhook eksternal, event filter, dan secret HMAC |
| 12 | `webhook_deliveries` | Integrasi | Log pengiriman webhook, payload, response code, dan retry count |
| 13 | `api_keys` | Integrasi | Manajemen API key internal tenant untuk integrasi pihak ketiga |
| 14 | `external_service_credentials` | Integrasi | Vault kredensial terenkripsi untuk gateway WA, email SMTP, dan kurir |
| 15 | `system_error_logs` | Observabilitas | Pencatatan error sistem level tinggi, integrasi pihak ketiga, dan DLQ alert |
| 16 | `integration_outbox` | Reliabilitas | Transactional Outbox pattern untuk menjamin reliabilitas event keluar |

---

# BAGIAN III — DETAIL STRUKTUR SKEMA DAN SPESIFIKASI TABEL

### 1. `system_notifications`
Menyimpan notifikasi yang ditujukan kepada pengguna spesifik di aplikasi, serta status pengiriman ke kanal eksternal.
```sql
CREATE TABLE system_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    template_id BIGINT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    body TEXT NOT NULL,
    category ENUM('sales', 'inventory', 'finance', 'approval', 'security', 'system') NOT NULL,
    channel ENUM('in_app', 'email', 'whatsapp', 'push') NOT NULL DEFAULT 'in_app',
    action_url VARCHAR(255) NULL,
    source_type VARCHAR(100) NULL,
    source_id BIGINT UNSIGNED NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    read_at TIMESTAMP NULL,
    delivery_status ENUM('pending', 'sent', 'delivered', 'failed') NOT NULL DEFAULT 'pending',
    sent_at TIMESTAMP NULL,
    external_message_id VARCHAR(191) NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_sys_notif_tenant_user_read (tenant_id, user_id, is_read),
    INDEX idx_sys_notif_created (tenant_id, created_at),
    INDEX idx_sys_notif_delivery (delivery_status, channel),
    CONSTRAINT fk_sys_notif_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_sys_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 2. `notification_templates`
Katalog templat pesan standar dengan variabel dinamis (misal: `{{customer_name}}`, `{{invoice_no}}`).
```sql
CREATE TABLE notification_templates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    slug VARCHAR(100) NOT NULL,
    name VARCHAR(150) NOT NULL,
    channel ENUM('in_app', 'email', 'whatsapp', 'push') NOT NULL,
    subject VARCHAR(255) NULL,
    content_template TEXT NOT NULL,
    available_variables JSON NULL,
    is_system_standard BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_notif_tpl_tenant_slug_channel (tenant_id, slug, channel),
    INDEX idx_notif_tpl_tenant (tenant_id, is_active),
    CONSTRAINT fk_notif_tpl_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 3. `user_notification_preferences`
Preferensi notifikasi per pengguna untuk setiap kategori event bisnis dan kanal komunikasi.
```sql
CREATE TABLE user_notification_preferences (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    category ENUM('sales', 'inventory', 'finance', 'approval', 'security', 'system') NOT NULL,
    channel ENUM('in_app', 'email', 'whatsapp', 'push') NOT NULL,
    is_enabled BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_notif_pref (tenant_id, user_id, category, channel),
    INDEX idx_user_notif_pref_user (user_id),
    CONSTRAINT fk_user_notif_pref_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_user_notif_pref_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 4. `audit_logs`
Catatan mutasi data tingkat rendah (*data integrity audit*). Bersifat **append-only** dan data sensitif wajib disanitasi.
```sql
CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    impersonator_id BIGINT UNSIGNED NULL,
    source ENUM('web', 'pos', 'api', 'mobile', 'system', 'automation') NOT NULL DEFAULT 'web',
    event ENUM('created', 'updated', 'deleted', 'restored', 'force_deleted') NOT NULL,
    auditable_type VARCHAR(100) NOT NULL,
    auditable_id BIGINT UNSIGNED NOT NULL,
    old_values JSON NULL,
    new_values JSON NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    request_id VARCHAR(64) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_tenant_auditable (tenant_id, auditable_type, auditable_id),
    INDEX idx_audit_tenant_user (tenant_id, user_id),
    INDEX idx_audit_tenant_created (tenant_id, created_at),
    INDEX idx_audit_request (request_id),
    CONSTRAINT fk_audit_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 5. `activity_logs`
Riwayat aktivitas bisnis tingkat tinggi yang mudah dibaca oleh pemilik usaha atau manajer.
```sql
CREATE TABLE activity_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    branch_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NULL,
    module VARCHAR(50) NOT NULL,
    action VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    subject_type VARCHAR(100) NULL,
    subject_id BIGINT UNSIGNED NULL,
    properties JSON NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_act_tenant_module (tenant_id, module, created_at),
    INDEX idx_act_tenant_subject (tenant_id, subject_type, subject_id),
    INDEX idx_act_tenant_user (tenant_id, user_id),
    CONSTRAINT fk_act_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_act_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
) ENGINE=InnoDB;
```

### 6. `workflow_definitions`
Konfigurasi master persetujuan (*approval matrix*) untuk berbagai dokumen operasional bisnis.
```sql
CREATE TABLE workflow_definitions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    document_type ENUM(
        'sales_void',
        'sales_discount_override',
        'purchase_order',
        'goods_receipt_variance',
        'inventory_adjustment',
        'stock_transfer',
        'expense_voucher',
        'customer_credit_override',
        'customer_merge'
    ) NOT NULL,
    description VARCHAR(255) NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wf_def_tenant_doc (tenant_id, document_type),
    CONSTRAINT fk_wf_def_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 7. `workflow_steps`
Rangkaian tahapan persetujuan hirarkis, batasan nilai nominal, role approver, dan batas waktu SLA.
```sql
CREATE TABLE workflow_steps (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workflow_definition_id BIGINT UNSIGNED NOT NULL,
    step_order INT UNSIGNED NOT NULL,
    step_name VARCHAR(100) NOT NULL,
    condition_expression JSON NULL,
    approver_type ENUM('role', 'user', 'branch_manager', 'direct_supervisor') NOT NULL,
    approver_role_id BIGINT UNSIGNED NULL,
    approver_user_id BIGINT UNSIGNED NULL,
    sla_hours INT UNSIGNED NOT NULL DEFAULT 24,
    escalation_user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wf_step_order (workflow_definition_id, step_order),
    CONSTRAINT fk_wf_step_definition FOREIGN KEY (workflow_definition_id) REFERENCES workflow_definitions(id) ON DELETE CASCADE,
    CONSTRAINT fk_wf_step_role FOREIGN KEY (approver_role_id) REFERENCES roles(id) ON DELETE SET NULL,
    CONSTRAINT fk_wf_step_user FOREIGN KEY (approver_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
```

### 8. `approval_logs`
Riwayat pencatatan setiap tindakan persetujuan (*approve* / *reject* / *escalate*) yang mengikat pada permohonan approval.
```sql
CREATE TABLE approval_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    approval_request_id BIGINT UNSIGNED NOT NULL,
    workflow_step_id BIGINT UNSIGNED NULL,
    action_by_user_id BIGINT UNSIGNED NOT NULL,
    action ENUM('requested', 'approved', 'rejected', 'escalated', 'cancelled') NOT NULL,
    notes TEXT NULL,
    metadata JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_appr_log_request (approval_request_id, created_at),
    INDEX idx_appr_log_user (action_by_user_id),
    CONSTRAINT fk_appr_log_request FOREIGN KEY (approval_request_id) REFERENCES approval_requests(id) ON DELETE CASCADE,
    CONSTRAINT fk_appr_log_step FOREIGN KEY (workflow_step_id) REFERENCES workflow_steps(id) ON DELETE SET NULL,
    CONSTRAINT fk_appr_log_user FOREIGN KEY (action_by_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 9. `automation_rules`
Definisi aturan otomasi berbasis *Event-Condition-Action* (ECA) yang aman dan terkontrol.
```sql
CREATE TABLE automation_rules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(255) NULL,
    trigger_event VARCHAR(100) NOT NULL,
    conditions_json JSON NOT NULL,
    actions_json JSON NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    execution_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_auto_rule_tenant_trigger (tenant_id, trigger_event, is_active),
    CONSTRAINT fk_auto_rule_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 10. `automation_execution_logs`
Audit eksekusi aturan otomasi untuk mendiagnosis kegagalan, waktu eksekusi, dan idempotency.
```sql
CREATE TABLE automation_execution_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    automation_rule_id BIGINT UNSIGNED NOT NULL,
    trigger_event VARCHAR(100) NOT NULL,
    source_type VARCHAR(100) NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    status ENUM('success', 'failed', 'skipped') NOT NULL,
    execution_time_ms INT UNSIGNED NOT NULL DEFAULT 0,
    log_details JSON NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_auto_exec_rule (automation_rule_id, created_at),
    INDEX idx_auto_exec_source (tenant_id, source_type, source_id),
    CONSTRAINT fk_auto_exec_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_auto_exec_rule FOREIGN KEY (automation_rule_id) REFERENCES automation_rules(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 11. `outbound_webhooks`
Registrasi endpoint URL eksternal yang didaftarkan oleh tenant atau sistem pihak ketiga.
```sql
CREATE TABLE outbound_webhooks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    target_url VARCHAR(500) NOT NULL,
    secret_key VARCHAR(100) NOT NULL,
    subscribed_events JSON NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    retry_limit TINYINT UNSIGNED NOT NULL DEFAULT 5,
    timeout_seconds TINYINT UNSIGNED NOT NULL DEFAULT 10,
    headers JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_outbound_wh_tenant (tenant_id, is_active),
    CONSTRAINT fk_outbound_wh_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 12. `webhook_deliveries`
Catatan rekaman pengiriman webhook keluar, response status HTTP, dan riwayat backoff retry.
```sql
CREATE TABLE webhook_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    outbound_webhook_id BIGINT UNSIGNED NOT NULL,
    event_name VARCHAR(100) NOT NULL,
    idempotency_key VARCHAR(64) NOT NULL,
    payload JSON NOT NULL,
    response_status INT NULL,
    response_body TEXT NULL,
    attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
    delivery_status ENUM('pending', 'success', 'failed', 'retrying') NOT NULL DEFAULT 'pending',
    next_retry_at TIMESTAMP NULL,
    last_error TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wh_delivery_idempotency (outbound_webhook_id, idempotency_key),
    INDEX idx_wh_delivery_retry (delivery_status, next_retry_at),
    INDEX idx_wh_delivery_tenant (tenant_id, created_at),
    CONSTRAINT fk_wh_deliv_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_wh_deliv_webhook FOREIGN KEY (outbound_webhook_id) REFERENCES outbound_webhooks(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 13. `api_keys`
Pengelolaan API Key untuk aplikasi pihak ketiga yang mengakses API publik SalamPOS atas izin tenant.
```sql
CREATE TABLE api_keys (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    key_prefix VARCHAR(16) NOT NULL,
    key_hash VARCHAR(128) NOT NULL,
    allowed_scopes JSON NOT NULL,
    ip_whitelist JSON NULL,
    expires_at TIMESTAMP NULL,
    last_used_at TIMESTAMP NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_api_key_hash (key_hash),
    INDEX idx_api_key_lookup (key_prefix, is_active),
    INDEX idx_api_key_tenant (tenant_id, is_active),
    CONSTRAINT fk_api_key_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_api_key_creator FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
```

### 14. `external_service_credentials`
Vault kredensial rahasia (token WA gateway, SMTP password, API secret kurir) yang dienkripsi secara simetris *at rest*.
```sql
CREATE TABLE external_service_credentials (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    service_type ENUM('whatsapp_gateway', 'smtp_email', 'sms_gateway', 'courier_aggregator', 'payment_gateway', 'accounting_external') NOT NULL,
    provider_name VARCHAR(100) NOT NULL,
    credential_payload_encrypted TEXT NOT NULL,
    settings JSON NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ext_cred_tenant_service (tenant_id, service_type),
    CONSTRAINT fk_ext_cred_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 15. `system_error_logs`
Pencatatan error sistem level tinggi, anomali sinkronisasi, dan kegagalan integrasi pihak ketiga.
```sql
CREATE TABLE system_error_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NULL,
    component VARCHAR(50) NOT NULL,
    error_level ENUM('warning', 'error', 'critical', 'fatal') NOT NULL DEFAULT 'error',
    message TEXT NOT NULL,
    exception_class VARCHAR(255) NULL,
    stack_trace MEDIUMTEXT NULL,
    context_data JSON NULL,
    is_resolved BOOLEAN NOT NULL DEFAULT FALSE,
    resolved_at TIMESTAMP NULL,
    resolved_by_user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sys_err_tenant_level (tenant_id, error_level, is_resolved),
    INDEX idx_sys_err_created (created_at),
    CONSTRAINT fk_sys_err_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

### 16. `integration_outbox`
Pola *Transactional Outbox* untuk menjamin konsistensi ACID antara mutasi database dan pengiriman event ke antrean asinkron.
```sql
CREATE TABLE integration_outbox (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(100) NOT NULL,
    aggregate_type VARCHAR(100) NOT NULL,
    aggregate_id BIGINT UNSIGNED NOT NULL,
    payload JSON NOT NULL,
    status ENUM('pending', 'processing', 'published', 'failed') NOT NULL DEFAULT 'pending',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    published_at TIMESTAMP NULL,
    error_message TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_outbox_publish (status, attempts, created_at),
    INDEX idx_outbox_aggregate (tenant_id, aggregate_type, aggregate_id),
    CONSTRAINT fk_outbox_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

---

# BAGIAN IV — ATURAN BISNIS DAN ALUR PROSES

### 1. Pola Transactional Outbox
1. Setiap kali terjadi transaksi domain penting (misal: `sales.completed`, `inventory.low_stock`, `po.approval_needed`), aplikasi wajib menulis event ke tabel `integration_outbox` dalam **transaksi database yang sama** (`DB::transaction`).
2. Proses background worker terjadwal atau cron daemon membaca baris `integration_outbox` bersatus `pending`, memasukkannya ke antrean Redis Queue, dan menandai status menjadi `published`.
3. Worker mengeksekusi pengiriman webhook atau pengiriman notifikasi tanpa risiko kehilangan event bila antrean sempat mati.

### 2. Mekanisme Sanitasi Audit Trail
Sebelum event mutasi ditulis ke `audit_logs`, interceptor/observer wajib memfilter seluruh array atribut:
- Kunci yang masuk daftar hitam (*blacklist*): `password`, `pin`, `api_key`, `secret`, `access_token`, `card_number`, `cvv`, `credential_payload_encrypted`.
- Seluruh nilai pada kunci tersebut wajib diganti dengan string literal `"[REDACTED]"`.

### 3. Keamanan Outbound Webhook & Proteksi SSRF
1. Sebelum memanggil `target_url`, engine wajib memvalidasi host tujuan menggunakan filter DNS / IP resolution.
2. Target yang merujuk pada `localhost`, `127.0.0.1`, range alamat IP privat RFC 1918 (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), atau link-local cloud metadata (`169.254.169.254`) wajib ditolak seketika (*fail-closed*).
3. Setiap request HTTP POST webhook wajib menyertakan header:
   - `X-SalamPOS-Signature: sha256=<HMAC_HASH>`
   - `X-SalamPOS-Event: <event_name>`
   - `X-SalamPOS-Delivery: <delivery_uuid>`
   - `X-SalamPOS-Timestamp: <unix_timestamp>`

---

# BAGIAN V — KESIAPAN EKSTENSIBILITAS (ADD-ON READY)

Fondasi 16 tabel Modul 11 telah dirancang agar modul ekspansi masa depan (*add-on modules*) dapat langsung memanfaatkan shared services ini tanpa migrasi struktural baru:
1. **HR & Payroll:** Menggunakan `workflow_definitions` untuk pengajuan cuti/reimbursement, serta `system_notifications` untuk slip gaji.
2. **Manufacturing (BOM):** Menggunakan `workflow_definitions` untuk approval jadwal produksi dan `activity_logs` untuk pelacakan batch produksi.
3. **Service Management & Teknisi:** Menggunakan `outbound_webhooks` untuk dispatch order dan `notification_templates` untuk status servis pelanggan.
4. **Delivery Management:** Menggunakan `integration_outbox` untuk koordinasi logistik ekspedisi pihak ketiga.
