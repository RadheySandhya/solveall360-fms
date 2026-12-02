-- SolveAll360 Flow Management System (FMS) — Normalized InnoDB Schema with Fast Composite Indexes

CREATE TABLE IF NOT EXISTS `fms_companies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_code` VARCHAR(32) NOT NULL,
  `company_name` VARCHAR(160) NOT NULL,
  `status` ENUM('active','suspended') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_companies_code` (`company_code`),
  KEY `idx_companies_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fms_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_id` INT UNSIGNED NOT NULL,
  `user_code` VARCHAR(32) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `mobile` VARCHAR(32) DEFAULT NULL,
  `department` VARCHAR(80) NOT NULL DEFAULT 'Operations',
  `designation` VARCHAR(100) NOT NULL DEFAULT 'Executive',
  `role` ENUM('admin','manager','member') NOT NULL DEFAULT 'member',
  `photo_path` VARCHAR(255) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL DEFAULT '',
  `google_id` VARCHAR(128) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `password_changed_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_code` (`company_id`, `user_code`),
  UNIQUE KEY `uq_users_email` (`company_id`, `email`),
  KEY `idx_users_dept` (`company_id`, `department`, `is_active`),
  KEY `idx_users_role` (`company_id`, `role`, `is_active`),
  KEY `idx_users_google` (`google_id`),
  CONSTRAINT `fk_users_company` FOREIGN KEY (`company_id`) REFERENCES `fms_companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fms_flows` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_id` INT UNSIGNED NOT NULL,
  `flow_code` VARCHAR(64) NOT NULL,
  `name` VARCHAR(180) NOT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT 'Operations',
  `description` TEXT DEFAULT NULL,
  `is_subflow` TINYINT(1) NOT NULL DEFAULT 0,
  `execution_rule_json` LONGTEXT DEFAULT NULL,
  `input_schema_json` LONGTEXT DEFAULT NULL,
  `canvas_state_json` LONGTEXT NOT NULL,
  `status` ENUM('draft','active','archived') NOT NULL DEFAULT 'active',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_flows_code` (`company_id`, `flow_code`),
  KEY `idx_flows_sub_status` (`company_id`, `is_subflow`, `status`, `updated_at`),
  KEY `idx_flows_cat` (`company_id`, `category`, `status`),
  CONSTRAINT `fk_flows_company` FOREIGN KEY (`company_id`) REFERENCES `fms_companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fms_flow_nodes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `flow_id` INT UNSIGNED NOT NULL,
  `node_uid` VARCHAR(64) NOT NULL,
  `node_type` ENUM('input','step','decision','subflow','output') NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `step_order` INT NOT NULL DEFAULT 1,
  `department` VARCHAR(80) NOT NULL DEFAULT 'General',
  `assigned_user_ids_json` TEXT DEFAULT NULL,
  `target_subflow_code` VARCHAR(64) DEFAULT NULL,
  `subflow_mode` ENUM('sync_wait','parallel') NOT NULL DEFAULT 'sync_wait',
  `form_schema_json` LONGTEXT DEFAULT NULL,
  `condition_config_json` TEXT DEFAULT NULL,
  `sla_hours` INT NOT NULL DEFAULT 24,
  `pos_x` INT NOT NULL DEFAULT 120,
  `pos_y` INT NOT NULL DEFAULT 120,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_nodes_uid` (`flow_id`, `node_uid`),
  KEY `idx_nodes_type` (`flow_id`, `node_type`, `step_order`),
  KEY `idx_nodes_subflow` (`target_subflow_code`),
  CONSTRAINT `fk_nodes_flow` FOREIGN KEY (`flow_id`) REFERENCES `fms_flows` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fms_flow_edges` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `flow_id` INT UNSIGNED NOT NULL,
  `source_node_uid` VARCHAR(64) NOT NULL,
  `source_port` VARCHAR(64) NOT NULL DEFAULT 'default',
  `target_node_uid` VARCHAR(64) NOT NULL,
  `condition_label` VARCHAR(120) DEFAULT NULL,
  `condition_expr_json` TEXT DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_edges_src` (`flow_id`, `source_node_uid`, `source_port`),
  KEY `idx_edges_tgt` (`flow_id`, `target_node_uid`),
  CONSTRAINT `fk_edges_flow` FOREIGN KEY (`flow_id`) REFERENCES `fms_flows` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fms_runs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_id` INT UNSIGNED NOT NULL,
  `run_code` VARCHAR(48) NOT NULL,
  `flow_id` INT UNSIGNED NOT NULL,
  `flow_code` VARCHAR(64) NOT NULL,
  `root_run_id` INT UNSIGNED DEFAULT NULL,
  `parent_run_id` INT UNSIGNED DEFAULT NULL,
  `parent_node_uid` VARCHAR(64) DEFAULT NULL,
  `input_summary` VARCHAR(255) NOT NULL DEFAULT '',
  `input_payload_json` LONGTEXT DEFAULT NULL,
  `output_summary` VARCHAR(255) DEFAULT NULL,
  `output_payload_json` LONGTEXT DEFAULT NULL,
  `current_node_uid` VARCHAR(64) DEFAULT NULL,
  `status` ENUM('in_progress','waiting_subflow','completed','rejected','cancelled') NOT NULL DEFAULT 'in_progress',
  `started_by` INT UNSIGNED DEFAULT NULL,
  `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_runs_code` (`company_id`, `run_code`),
  KEY `idx_runs_dash` (`company_id`, `status`, `started_at`),
  KEY `idx_runs_root` (`root_run_id`, `id`),
  KEY `idx_runs_parent` (`parent_run_id`),
  KEY `idx_runs_flow` (`flow_id`, `status`),
  CONSTRAINT `fk_runs_company` FOREIGN KEY (`company_id`) REFERENCES `fms_companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_runs_flow` FOREIGN KEY (`flow_id`) REFERENCES `fms_flows` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fms_task_runs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_id` INT UNSIGNED NOT NULL,
  `run_id` INT UNSIGNED NOT NULL,
  `flow_id` INT UNSIGNED NOT NULL,
  `node_id` INT UNSIGNED NOT NULL,
  `node_uid` VARCHAR(64) NOT NULL,
  `assigned_user_id` INT UNSIGNED NOT NULL,
  `task_title` VARCHAR(180) NOT NULL,
  `department` VARCHAR(80) NOT NULL DEFAULT 'General',
  `decision_taken` VARCHAR(80) DEFAULT NULL,
  `step_input_json` LONGTEXT DEFAULT NULL,
  `step_output_json` LONGTEXT DEFAULT NULL,
  `status` ENUM('pending','in_progress','completed','returned','skipped') NOT NULL DEFAULT 'pending',
  `due_at` DATETIME DEFAULT NULL,
  `completed_by` INT UNSIGNED DEFAULT NULL,
  `completed_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tasks_user_dash` (`company_id`, `assigned_user_id`, `status`, `due_at`),
  KEY `idx_tasks_run` (`run_id`, `id`),
  KEY `idx_tasks_sla` (`company_id`, `status`, `due_at`),
  KEY `idx_tasks_flow_node` (`flow_id`, `node_uid`),
  CONSTRAINT `fk_tasks_run` FOREIGN KEY (`run_id`) REFERENCES `fms_runs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tasks_user` FOREIGN KEY (`assigned_user_id`) REFERENCES `fms_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fms_audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `target_type` VARCHAR(48) DEFAULT NULL,
  `target_id` INT UNSIGNED DEFAULT NULL,
  `ip_address` VARCHAR(64) DEFAULT NULL,
  `meta_json` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_comp_time` (`company_id`, `created_at`),
  KEY `idx_audit_action` (`company_id`, `action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fms_auth_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `account_key` CHAR(64) NOT NULL,
  `ip` VARCHAR(64) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_auth_acct` (`account_key`, `created_at`),
  KEY `idx_auth_ip` (`ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
