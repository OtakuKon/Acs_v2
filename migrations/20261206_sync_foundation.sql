-- ACS ERP synchronization foundation.
-- Run once on the central database and on every future offline database.
-- This migration is additive and does not alter or delete business data.

CREATE TABLE IF NOT EXISTS erp_sync_devices (
    device_id CHAR(36) NOT NULL PRIMARY KEY,
    branch_id INT NOT NULL DEFAULT 1,
    device_name VARCHAR(120) NOT NULL DEFAULT '',
    device_mode ENUM('online','offline','hybrid') NOT NULL DEFAULT 'hybrid',
    last_seen_at DATETIME NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_sync_devices_branch (branch_id,is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_sync_local_config (
    config_key VARCHAR(80) NOT NULL PRIMARY KEY,
    config_value TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_sync_changes (
    sequence_no BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_id CHAR(36) NOT NULL,
    entity_id CHAR(36) NOT NULL,
    origin_device_id CHAR(36) NOT NULL,
    branch_id INT NOT NULL DEFAULT 1,
    table_name VARCHAR(80) NOT NULL,
    record_key VARCHAR(160) NOT NULL,
    operation ENUM('create','update','delete') NOT NULL,
    payload JSON NULL,
    base_version BIGINT UNSIGNED NULL,
    row_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
    occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sync_status ENUM('pending','sent','failed','conflict') NOT NULL DEFAULT 'pending',
    attempt_count INT NOT NULL DEFAULT 0,
    last_attempt_at DATETIME NULL,
    last_error VARCHAR(500) DEFAULT NULL,
    UNIQUE KEY uq_sync_changes_event (event_id),
    INDEX idx_sync_changes_pull (sync_status,sequence_no),
    INDEX idx_sync_changes_entity (entity_id,row_version),
    INDEX idx_sync_changes_branch (branch_id,sequence_no),
    CONSTRAINT fk_sync_changes_device FOREIGN KEY (origin_device_id) REFERENCES erp_sync_devices(device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_sync_cursors (
    consumer_id CHAR(36) NOT NULL,
    stream_name VARCHAR(80) NOT NULL,
    last_sequence_no BIGINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (consumer_id,stream_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_sync_idempotency (
    idempotency_key CHAR(36) NOT NULL PRIMARY KEY,
    origin_device_id CHAR(36) NOT NULL,
    operation_name VARCHAR(100) NOT NULL,
    result_payload JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sync_idempotency_device FOREIGN KEY (origin_device_id) REFERENCES erp_sync_devices(device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS erp_sync_conflicts (
    conflict_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    event_id CHAR(36) NOT NULL,
    entity_id CHAR(36) NOT NULL,
    table_name VARCHAR(80) NOT NULL,
    record_key VARCHAR(160) NOT NULL,
    local_payload JSON NULL,
    incoming_payload JSON NULL,
    local_version BIGINT UNSIGNED NULL,
    incoming_version BIGINT UNSIGNED NULL,
    conflict_status ENUM('open','resolved_local','resolved_remote','merged') NOT NULL DEFAULT 'open',
    resolution_note VARCHAR(500) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    INDEX idx_sync_conflicts_status (conflict_status,created_at),
    UNIQUE KEY uq_sync_conflicts_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
