CREATE TABLE service_subcategories (
    id INT NOT NULL AUTO_INCREMENT,
    category_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_service_subcategory_category_name (category_id, name),
    UNIQUE KEY uq_service_subcategory_id_category (id, category_id),
    CONSTRAINT fk_service_subcategories_category
        FOREIGN KEY (category_id)
        REFERENCES categories (id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE services
    ADD COLUMN subcategory_id INT NULL AFTER category_id,
    ADD KEY idx_services_subcategory_category (subcategory_id, category_id),
    ADD CONSTRAINT fk_services_subcategory_restrict
        FOREIGN KEY (subcategory_id, category_id)
        REFERENCES service_subcategories (id, category_id)
        ON DELETE RESTRICT
        ON UPDATE RESTRICT;
