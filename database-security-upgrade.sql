USE sigap_cwe;

CREATE TABLE IF NOT EXISTS login_attempt (
  id_attempt BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identifier VARCHAR(50) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_attempt),
  KEY idx_login_attempt_lookup (identifier, ip_address, attempted_at)
) ENGINE=InnoDB;

DELETE FROM login_attempt
WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 30 DAY);
