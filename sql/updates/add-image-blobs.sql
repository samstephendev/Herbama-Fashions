-- =============================================================================
-- Update: store admin-uploaded images in the database
-- =============================================================================
-- Render's free disk is wiped on every restart/deploy, so product and banner
-- photos uploaded from the admin panel are kept here and served by /media.php.
-- Safe to run more than once. Run it once on the live database (e.g. in DBeaver).
-- =============================================================================
CREATE TABLE IF NOT EXISTS `image_blobs` (
  `id`          BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `file_name`   VARCHAR(100)     NOT NULL COMMENT 'e.g. prod_ab12cd34.jpg — what product_images.image_path stores',
  `mime_type`   VARCHAR(50)      NOT NULL,
  `byte_size`   INT UNSIGNED     NOT NULL DEFAULT 0,
  `data`        MEDIUMBLOB       NOT NULL,
  `created_at`  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_image_blobs_file_name` (`file_name`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Admin-uploaded images (Render disk is not persistent)';
