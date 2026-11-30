-- 1.8.0 : coffre à identifiants des connexions externes (Google Search Console…).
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
