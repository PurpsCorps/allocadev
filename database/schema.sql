-- =====================================================================
-- SIALOKASI - Sistem Alokasi Sumber Daya Multi-Proyek dan
-- Perencanaan Kapasitas Kemampuan Developer
-- Skema basis data MySQL 8 (Kelompok 4 SIBIL 5B)
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS ai_summary_cache;
DROP TABLE IF EXISTS alerts;
DROP TABLE IF EXISTS recommendation_logs;
DROP TABLE IF EXISTS allocations;
DROP TABLE IF EXISTS project_skills;
DROP TABLE IF EXISTS projects;
DROP TABLE IF EXISTS engineer_skills;
DROP TABLE IF EXISTS skills;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS engineers;
DROP TABLE IF EXISTS settings;
SET FOREIGN_KEY_CHECKS = 1;

-- Data induk engineer (FR-02)
CREATE TABLE engineers (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    position    VARCHAR(100) NULL,
    email       VARCHAR(120) NULL,
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Akun pengguna + peran RBAC 4 aktor (FR-01)
CREATE TABLE users (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(100) NOT NULL,
    email          VARCHAR(120) NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    role           ENUM('pm','admin','engineer','manajemen') NOT NULL,
    engineer_id    INT UNSIGNED NULL,
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_engineer FOREIGN KEY (engineer_id) REFERENCES engineers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Master skill + relasi multi-tag (FR-02)
CREATE TABLE skills (
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(60) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE engineer_skills (
    engineer_id  INT UNSIGNED NOT NULL,
    skill_id     INT UNSIGNED NOT NULL,
    PRIMARY KEY (engineer_id, skill_id),
    CONSTRAINT fk_es_engineer FOREIGN KEY (engineer_id) REFERENCES engineers(id) ON DELETE CASCADE,
    CONSTRAINT fk_es_skill FOREIGN KEY (skill_id) REFERENCES skills(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Proyek dan kebutuhan skill proyek
CREATE TABLE projects (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    client      VARCHAR(150) NULL,
    pm_user_id  INT UNSIGNED NULL,
    start_date  DATE NULL,
    end_date    DATE NULL,
    status      ENUM('aktif','ditunda','selesai') NOT NULL DEFAULT 'aktif',
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_projects_pm FOREIGN KEY (pm_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE project_skills (
    project_id  INT UNSIGNED NOT NULL,
    skill_id    INT UNSIGNED NOT NULL,
    PRIMARY KEY (project_id, skill_id),
    CONSTRAINT fk_ps_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_ps_skill FOREIGN KEY (skill_id) REFERENCES skills(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alokasi jam kerja mingguan developer per proyek (FR-03)
CREATE TABLE allocations (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id   INT UNSIGNED NOT NULL,
    engineer_id  INT UNSIGNED NOT NULL,
    week_start   DATE NOT NULL,
    hours        DECIMAL(5,1) NOT NULL,
    notes        VARCHAR(255) NULL,
    created_by   INT UNSIGNED NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_alloc (project_id, engineer_id, week_start),
    KEY idx_alloc_week (week_start, engineer_id),
    CONSTRAINT fk_alloc_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_alloc_engineer FOREIGN KEY (engineer_id) REFERENCES engineers(id) ON DELETE CASCADE,
    CONSTRAINT fk_alloc_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pengaturan sistem (ambang batas threshold, dsb.)
CREATE TABLE settings (
    setting_key    VARCHAR(50) PRIMARY KEY,
    setting_value  VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Riwayat rekomendasi Top-3 untuk audit keputusan (FR-09)
CREATE TABLE recommendation_logs (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id          INT UNSIGNED NULL,
    week_start          DATE NOT NULL,
    required_skills     VARCHAR(255) NULL,
    hours               DECIMAL(5,1) NOT NULL,
    results             TEXT NOT NULL,
    chosen_engineer_id  INT UNSIGNED NULL,
    chosen_in_top3      TINYINT(1) NOT NULL DEFAULT 0,
    created_by          INT UNSIGNED NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_rl_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
    CONSTRAINT fk_rl_engineer FOREIGN KEY (chosen_engineer_id) REFERENCES engineers(id) ON DELETE SET NULL,
    CONSTRAINT fk_rl_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log peringatan threshold overbooked (FR-05)
CREATE TABLE alerts (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    engineer_id   INT UNSIGNED NOT NULL,
    week_start    DATE NOT NULL,
    total_hours   DECIMAL(5,1) NOT NULL,
    threshold     DECIMAL(5,1) NOT NULL,
    project_id    INT UNSIGNED NULL,
    triggered_by  INT UNSIGNED NULL,
    is_read       TINYINT(1) NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_alert_engineer FOREIGN KEY (engineer_id) REFERENCES engineers(id) ON DELETE CASCADE,
    CONSTRAINT fk_alert_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
    CONSTRAINT fk_alert_user FOREIGN KEY (triggered_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache ringkasan naratif AI (FR-08, FR-09)
CREATE TABLE ai_summary_cache (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    week_start  DATE NOT NULL,
    data_hash   CHAR(64) NOT NULL,
    summary     TEXT NOT NULL,
    source      ENUM('llm','template') NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cache (week_start, data_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
