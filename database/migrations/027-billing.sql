CREATE TABLE IF NOT EXISTS snb_billing_cycles (
 plan_id BIGINT UNSIGNED NOT NULL, months TINYINT UNSIGNED NOT NULL,
 price DECIMAL(12,2) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'ARS',
 discount DECIMAL(5,2) NOT NULL DEFAULT 0, enabled TINYINT NOT NULL DEFAULT 0,
 PRIMARY KEY(plan_id,months), FOREIGN KEY(plan_id) REFERENCES plans(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO snb_billing_cycles(plan_id,months,price,currency,discount,enabled)
 SELECT id,months,price,'ARS',0,enabled FROM plans WHERE months IN (1,3,6,12);
CREATE TABLE IF NOT EXISTS snb_mp_credentials (
 owner_id BIGINT UNSIGNED NOT NULL, environment VARCHAR(12) NOT NULL,
 public_key TEXT NULL, access_token TEXT NULL, application_id TEXT NULL,
 client_id TEXT NULL, client_secret TEXT NULL, webhook_secret TEXT NULL,
 enabled TINYINT NOT NULL DEFAULT 0, validated_at DATETIME NULL,
 PRIMARY KEY(owner_id,environment)
) ENGINE=InnoDB;
INSERT IGNORE INTO snb_mp_credentials(owner_id,environment,access_token,webhook_secret,enabled)
 SELECT owner_id,'production',mp_token,mp_webhook_secret,0 FROM payment_settings WHERE owner_id=0;
CREATE TABLE IF NOT EXISTS snb_mp_plan_links (
 plan_id BIGINT UNSIGNED NOT NULL, months TINYINT UNSIGNED NOT NULL, environment VARCHAR(12) NOT NULL,
 external_reference VARCHAR(80) NOT NULL, remote_id VARCHAR(100) NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'new', synced_at DATETIME NULL,
 PRIMARY KEY(plan_id,months,environment), UNIQUE(external_reference), UNIQUE(environment,remote_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS snb_mp_contracts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL,
 active_tenant BIGINT UNSIGNED NULL UNIQUE, payment_id BIGINT UNSIGNED NOT NULL UNIQUE,
 plan_id BIGINT UNSIGNED NOT NULL,payer_user_id BIGINT UNSIGNED NOT NULL,
 months TINYINT UNSIGNED NOT NULL, amount DECIMAL(12,2) NOT NULL, currency CHAR(3) NOT NULL,
 environment VARCHAR(12) NOT NULL, external_reference VARCHAR(80) NOT NULL UNIQUE,
 remote_id VARCHAR(100) NULL, checkout_url TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'creating',
 payment_status VARCHAR(24) NOT NULL DEFAULT 'pending',
 last_paid_at DATETIME NULL, next_debit_at DATETIME NULL, last_credited_end DATE NULL,
 payer_email TEXT NOT NULL, start_on DATE NULL, creation_attempted_at DATETIME NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE(environment,remote_id),
 INDEX contract_tenant(tenant_id), FOREIGN KEY(tenant_id) REFERENCES tenants(id),
 FOREIGN KEY(plan_id) REFERENCES plans(id), FOREIGN KEY(payment_id) REFERENCES payments(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS snb_mp_charges (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contract_id BIGINT UNSIGNED NOT NULL,
 invoice_id VARCHAR(100) NOT NULL, payment_remote_id VARCHAR(100) NULL,
 amount DECIMAL(12,2) NOT NULL, currency CHAR(3) NOT NULL, debit_date DATE NULL,
 invoice_status VARCHAR(20) NOT NULL, payment_status VARCHAR(30) NOT NULL,
 credited_at DATETIME NULL, entitlement_applied TINYINT NOT NULL DEFAULT 0, coverage_end DATE NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE(contract_id,invoice_id), UNIQUE(contract_id,payment_remote_id),
 FOREIGN KEY(contract_id) REFERENCES snb_mp_contracts(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS snb_mp_webhooks (
 event_key CHAR(64) PRIMARY KEY, environment VARCHAR(12) NOT NULL, topic VARCHAR(50) NOT NULL,
 resource_id VARCHAR(100) NOT NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0,
 completed_at DATETIME NULL, last_error VARCHAR(60) NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS snb_billing_alerts (
 event_key CHAR(64) PRIMARY KEY, tenant_id BIGINT UNSIGNED NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
