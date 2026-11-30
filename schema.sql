CREATE DATABASE IF NOT EXISTS sbfp_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sbfp_tracker;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(80) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    display_name VARCHAR(100) DEFAULT NULL,
    role ENUM('admin','clinic') NOT NULL
) ENGINE=InnoDB;

ALTER TABLE users ADD COLUMN IF NOT EXISTS display_name VARCHAR(100) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS learners (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id VARCHAR(40) NOT NULL UNIQUE,
    full_name VARCHAR(160) NOT NULL,
    grade_section VARCHAR(80) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    learner_id INT UNSIGNED NOT NULL,
    assessment_date DATE NOT NULL,
    height_cm DECIMAL(5,2) NOT NULL CHECK (height_cm > 0),
    weight_kg DECIMAL(5,2) NOT NULL CHECK (weight_kg > 0),
    nutritional_status VARCHAR(80) NOT NULL,
    recorded_by INT UNSIGNED NOT NULL,
    UNIQUE (learner_id, assessment_date),
    FOREIGN KEY (learner_id) REFERENCES learners(id),
    FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feeding_cycles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    school_year VARCHAR(9) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL CHECK (end_date >= start_date),
    UNIQUE (school_year, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS beneficiaries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    learner_id INT UNSIGNED NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    enrolled_on DATE NOT NULL,
    UNIQUE (learner_id, cycle_id),
    FOREIGN KEY (learner_id) REFERENCES learners(id),
    FOREIGN KEY (cycle_id) REFERENCES feeding_cycles(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feeding_records (
    beneficiary_id INT UNSIGNED NOT NULL,
    feeding_date DATE NOT NULL,
    received BOOLEAN NULL CHECK (received IN (0, 1)),
    recorded_by INT UNSIGNED NOT NULL,
    PRIMARY KEY (beneficiary_id, feeding_date),
    FOREIGN KEY (beneficiary_id) REFERENCES beneficiaries(id),
    FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB;

ALTER TABLE feeding_records
    MODIFY COLUMN received BOOLEAN NULL CHECK (received IN (0, 1)),
    ADD COLUMN IF NOT EXISTS meal_outcome ENUM('received', 'absent', 'present_no_meal') DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS milk_outcome ENUM('received', 'absent', 'present_no_meal') DEFAULT NULL;

CREATE TABLE IF NOT EXISTS meal_sets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    staple VARCHAR(120) NOT NULL,
    protein VARCHAR(120) NOT NULL,
    produce VARCHAR(160) NOT NULL,
    portion_label VARCHAR(160) DEFAULT NULL,
    UNIQUE (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feeding_sessions (
    cycle_id INT UNSIGNED NOT NULL,
    feeding_date DATE NOT NULL,
    meal_set_id INT UNSIGNED DEFAULT NULL,
    actual_meal VARCHAR(500) DEFAULT NULL,
    substitutions VARCHAR(500) DEFAULT NULL,
    milk_served VARCHAR(160) DEFAULT NULL,
    confirmed_by INT UNSIGNED DEFAULT NULL,
    PRIMARY KEY (cycle_id, feeding_date),
    FOREIGN KEY (cycle_id) REFERENCES feeding_cycles(id),
    FOREIGN KEY (meal_set_id) REFERENCES meal_sets(id),
    FOREIGN KEY (confirmed_by) REFERENCES users(id)
) ENGINE=InnoDB;

INSERT INTO meal_sets (name, staple, protein, produce) VALUES
    ('Ginisang monggo with rice and banana', 'Rice', 'Monggo', 'Malunggay and banana'),
    ('Chicken tinola with rice', 'Rice', 'Chicken', 'Sayote and dahon ng sili'),
    ('Fish, rice, and sautéed vegetables', 'Rice', 'Fish', 'Kalabasa and sitaw'),
    ('Chicken arroz caldo with boiled egg and papaya', 'Rice cooked in the porridge', 'Chicken and egg', 'Papaya'),
    ('Ginisang tokwa at pechay with rice and banana', 'Rice', 'Tokwa', 'Pechay and banana')
ON DUPLICATE KEY UPDATE id = id;

ALTER TABLE learners
    ADD COLUMN IF NOT EXISTS food_restriction VARCHAR(255) DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS next_assessment_date DATE DEFAULT NULL;

ALTER TABLE beneficiaries
    ADD COLUMN IF NOT EXISTS ended_on DATE DEFAULT NULL;

ALTER TABLE feeding_sessions
    ADD COLUMN IF NOT EXISTS portions_prepared INT UNSIGNED DEFAULT NULL;

ALTER TABLE feeding_records
    ADD COLUMN IF NOT EXISTS meal_substitution VARCHAR(255) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS page_images (
    placement ENUM('sign_in', 'feeding_dashboard', 'clinic_dashboard') PRIMARY KEY,
    image_type VARCHAR(20) NOT NULL,
    image_data MEDIUMBLOB NOT NULL,
    description VARCHAR(160) NOT NULL DEFAULT ''
) ENGINE=InnoDB;

