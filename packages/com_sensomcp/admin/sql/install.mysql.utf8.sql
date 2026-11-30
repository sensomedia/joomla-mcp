-- com_sensomcp — tables OAuth 2.1 (serveur d'autorisation MCP)

CREATE TABLE IF NOT EXISTS `#__sensomcp_oauth_clients` (
    `id`                         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `client_id`                  VARCHAR(100)  NOT NULL,
    `client_secret`              VARCHAR(255)  NULL DEFAULT NULL,
    `client_name`                VARCHAR(255)  NOT NULL DEFAULT '',
    `redirect_uris`              TEXT          NOT NULL,
    `grant_types`                VARCHAR(255)  NOT NULL DEFAULT 'authorization_code refresh_token',
    `token_endpoint_auth_method` VARCHAR(50)   NOT NULL DEFAULT 'none',
    `created`                    DATETIME      NOT NULL,
    `created_ip`                 VARCHAR(45)   NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_client_id` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__sensomcp_oauth_codes` (
    `id`                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code_hash`             CHAR(64)      NOT NULL,
    `client_id`             VARCHAR(100)  NOT NULL,
    `user_id`               INT           NOT NULL,
    `redirect_uri`          VARCHAR(1024) NOT NULL,
    `scope`                 VARCHAR(1024)  NOT NULL DEFAULT '',
    `resource`              VARCHAR(1024) NOT NULL DEFAULT '',
    `code_challenge`        VARCHAR(255)  NOT NULL DEFAULT '',
    `code_challenge_method` VARCHAR(10)   NOT NULL DEFAULT 'S256',
    `expires`               DATETIME      NOT NULL,
    `created`               DATETIME      NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_code_hash` (`code_hash`),
    KEY `idx_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__sensomcp_oauth_refresh` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `token_hash` CHAR(64)      NOT NULL,
    `client_id`  VARCHAR(100)  NOT NULL,
    `user_id`    INT           NOT NULL,
    `scope`      VARCHAR(1024)  NOT NULL DEFAULT '',
    `resource`   VARCHAR(1024) NOT NULL DEFAULT '',
    `expires`    DATETIME      NOT NULL,
    `revoked`    TINYINT(1)    NOT NULL DEFAULT 0,
    `consumed`   DATETIME      NULL DEFAULT NULL,
    `created`    DATETIME      NOT NULL,
    `origin`     DATETIME      NULL DEFAULT NULL,
    `family`     CHAR(32)      NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_token_hash` (`token_hash`),
    KEY `idx_user_client` (`user_id`, `client_id`),
    KEY `idx_family` (`family`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__sensomcp_log` (
    `id`        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `created`   DATETIME     NOT NULL,
    `user_id`   INT          NOT NULL DEFAULT 0,
    `ip`        VARCHAR(45)  NOT NULL DEFAULT '',
    `method`    VARCHAR(100) NOT NULL DEFAULT '',
    `tool`      VARCHAR(100) NULL DEFAULT NULL,
    `success`   TINYINT(1)   NOT NULL DEFAULT 1,
    `error`     VARCHAR(255) NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_created` (`created`),
    KEY `idx_tool` (`tool`),
    KEY `idx_method` (`method`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__sensomcp_tool_state` (
    `tool`    VARCHAR(100) NOT NULL,
    `enabled` TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (`tool`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__sensomcp_ratelimit` (
    `rl_key`       VARCHAR(191) NOT NULL,
    `window_start` INT          NOT NULL DEFAULT 0,
    `hits`         INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (`rl_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Empreinte du catalogue d'outils vue par chaque connexion MCP (1.4.0)
CREATE TABLE IF NOT EXISTS `#__sensomcp_catalog` (
    `conn_key`    VARCHAR(160)  NOT NULL,
    `user_id`     INT           NOT NULL,
    `client_id`   VARCHAR(100)  NOT NULL DEFAULT '',
    `scope`       VARCHAR(1024) NOT NULL DEFAULT '',
    `fingerprint` CHAR(40)      NOT NULL,
    `tool_count`  INT           NOT NULL DEFAULT 0,
    `listed`      DATETIME      NOT NULL,
    `assumed`     TINYINT(1)    NOT NULL DEFAULT 0,
    `notified`    DATETIME      NULL DEFAULT NULL,
    PRIMARY KEY (`conn_key`),
    KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jetons de confirmation des outils « à confirmer » (1.5.0) : usage unique, 5 min
CREATE TABLE IF NOT EXISTS `#__sensomcp_confirmations` (
    `token_hash` CHAR(64)     NOT NULL,
    `user_id`    INT          NOT NULL,
    `tool`       VARCHAR(100) NOT NULL,
    `args_hash`  CHAR(64)     NOT NULL,
    `expires`    INT          NOT NULL,
    PRIMARY KEY (`token_hash`),
    KEY `idx_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Coffre à identifiants des connexions externes (1.8.0) : secret chiffré (sodium, clé dérivée
-- de $secret), métadonnées NON secrètes en JSON. Une ligne par fournisseur (google_gsc…).
CREATE TABLE IF NOT EXISTS `#__sensomcp_credentials` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `provider`   VARCHAR(50)  NOT NULL,
    `ciphertext` MEDIUMTEXT   NOT NULL,
    `meta`       TEXT         NULL,
    `created_by` INT          NOT NULL DEFAULT 0,
    `created`    DATETIME     NOT NULL,
    `modified`   DATETIME     NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `idx_provider` (`provider`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
