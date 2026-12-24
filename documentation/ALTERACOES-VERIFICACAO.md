# Actualização: verificação de contas por código (manual)

Ficheiros alterados e novos em relação à versão anterior (etapa 8):

- alterado: .env.example
- alterado: README.md
- alterado: android/app/build.gradle.kts
- alterado: android/app/src/main/java/mz/mozchat/Extras.kt
- alterado: android/app/src/main/java/mz/mozchat/MainActivity.kt
- alterado: android/app/src/main/java/mz/mozchat/Onboarding.kt
- alterado: bin/criar-admin.php
- alterado: bin/websocket.php
- alterado: config/config.example.php
- alterado: docker-compose.yml
- alterado: public/admin/admin.css
- alterado: public/admin/admin.js
- alterado: public/assets/actions.js
- alterado: public/assets/app.css
- alterado: public/assets/app.js
- alterado: public/assets/media.js
- alterado: public/assets/views.js
- alterado: public/index.php
- alterado: src/admin.php
- alterado: src/api.php
- alterado: src/bootstrap.php
- alterado: src/helpers.php
- alterado: src/push.php
- alterado: src/safety.php
- alterado: src/social.php
- alterado: src/web.php
- alterado: tests/common.php
- alterado: tests/seguranca.php
- alterado: tests/teste.php
- alterado: tests/unit.php
- novo: android/app/src/main/java/mz/mozchat/Auth.kt
- novo: android/app/src/test/java/mz/mozchat/OtpParseTest.kt
- novo: database/009.sql
- novo: public/assets/countries.js
- novo: public/assets/otp.js
- novo: src/otp.php
- novo: src/session.php

## Alterações SQL (database/009.sql, aplicada por database/install.php)

```sql
CREATE TABLE IF NOT EXISTS otp_verifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL,
  phone VARCHAR(20) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  code_enc VARCHAR(200) NULL,
  client VARCHAR(10) NOT NULL DEFAULT 'web',
  decision ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ip VARCHAR(45) NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  superseded TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_otp_phone (phone, created_at),
  INDEX idx_otp_state (used_at, superseded, expires_at),
  CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_otp_admin FOREIGN KEY (decided_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS verification_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  verification_id BIGINT UNSIGNED NULL,
  phone VARCHAR(20) NOT NULL,
  action VARCHAR(30) NOT NULL,
  admin_id BIGINT UNSIGNED NULL,
  ip VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_vlog_time (created_at),
  CONSTRAINT fk_vlog_otp FOREIGN KEY (verification_id) REFERENCES otp_verifications(id) ON DELETE SET NULL,
  CONSTRAINT fk_vlog_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE users ADD COLUMN IF NOT EXISTS password_set TINYINT(1) NOT NULL DEFAULT 1;
CREATE OR REPLACE VIEW admin_users AS SELECT id, email, password_hash, role_id, created_at FROM admins;
INSERT IGNORE INTO admin_roles(name) VALUES('verifier');
INSERT IGNORE INTO admin_permissions(role_id,permission) SELECT r.id,p.perm FROM admin_roles r JOIN (SELECT 'otp.view' perm UNION ALL SELECT 'otp.share') p WHERE r.name IN ('superadmin','verifier');
INSERT IGNORE INTO admin_permissions(role_id,permission) SELECT r.id,'stats.view' FROM admin_roles r WHERE r.name='verifier'

```

Instruções: README, secção 27.7.
