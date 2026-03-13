-- Create database (run once, or use your own DB name)
CREATE DATABASE IF NOT EXISTS buywise
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE buywise;

-- Table to store search history
CREATE TABLE IF NOT EXISTS search_logs (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_name VARCHAR(255) NOT NULL,
    searched_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_product_name (product_name)
);

