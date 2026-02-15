-- Migration: Add audit_log, rate_limits, roles/permissions tables
-- Created: 2026-02-08

-- Audit log table
CREATE TABLE IF NOT EXISTS audit_log (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NULL,
  username VARCHAR(100) NULL,
  action VARCHAR(100) NOT NULL,
  resource_type VARCHAR(100) NULL,
  resource_id INT NULL,
  ip VARCHAR(45) NULL,
  details TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id),
  INDEX (resource_type, resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Simple rate limit table (DB-backed, not Redis)
CREATE TABLE IF NOT EXISTS rate_limits (
  id INT PRIMARY KEY AUTO_INCREMENT,
  key_name VARCHAR(200) NOT NULL,
  window_start TIMESTAMP NOT NULL,
  count INT NOT NULL DEFAULT 0,
  UNIQUE KEY uk_key_window (key_name, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Optional permissions tables for RBAC (simple)
CREATE TABLE IF NOT EXISTS roles (
  id INT PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS permissions (
  id INT PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL UNIQUE,
  description VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id INT NOT NULL,
  permission_id INT NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed basic roles/permissions (idempotent inserts)
INSERT IGNORE INTO roles (name) VALUES ('user'), ('admin');
INSERT IGNORE INTO permissions (name, description) VALUES
  ('create_assessment','Create regulation assessment'),
  ('update_assessment','Update regulation assessment'),
  ('delete_assessment','Delete regulation assessment'),
  ('approve_assessment','Approve/complete assessment');

-- Link admin role to all permissions (assumes admin id exists)
INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.name = 'admin';
