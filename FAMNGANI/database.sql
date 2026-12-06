CREATE DATABASE IF NOT EXISTS aling_mameng_hotel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE aling_mameng_hotel;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS employees (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NULL,
    employee_code VARCHAR(24) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(30) NULL,
    position VARCHAR(100) NOT NULL,
    hire_date DATE NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    deleted_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_employees_code (employee_code),
    UNIQUE KEY uq_employees_user (user_id),
    KEY idx_employees_active (active, deleted_at),
    CONSTRAINT fk_employees_user FOREIGN KEY (user_id) REFERENCES users (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS room_types (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(60) NOT NULL,
    description VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_room_types_name (name)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS rooms (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_number VARCHAR(20) NOT NULL,
    room_type_id BIGINT UNSIGNED NOT NULL,
    nightly_rate DECIMAL(12, 2) NOT NULL,
    status ENUM(
        'Available',
        'Occupied',
        'Under Maintenance',
        'Cleaning'
    ) NOT NULL DEFAULT 'Available',
    deleted_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rooms_number (room_number),
    KEY idx_rooms_status (status, deleted_at),
    CONSTRAINT fk_rooms_type FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_rooms_rate CHECK (nightly_rate >= 0)
) ENGINE = InnoDB;

INSERT INTO
    room_types (name, description)
VALUES (
        'Single',
        'Single occupancy room'
    ),
    (
        'Double',
        'Double occupancy room'
    ),
    ('Deluxe', 'Deluxe room'),
    ('Suite', 'Suite room')
ON DUPLICATE KEY UPDATE
    description = VALUES(description);

CREATE TABLE IF NOT EXISTS booking_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(30) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'employee', 'guest') NOT NULL DEFAULT 'guest',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_booking_users_email (email)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS booking_rooms (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_name VARCHAR(120) NOT NULL,
    room_type VARCHAR(60) NOT NULL,
    description VARCHAR(500) NULL,
    image_path VARCHAR(255) NULL,
    capacity TINYINT UNSIGNED NOT NULL DEFAULT 1,
    price_per_night DECIMAL(12, 2) NOT NULL,
    status ENUM(
        'available',
        'maintenance',
        'inactive'
    ) NOT NULL DEFAULT 'available',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_booking_rooms_name (room_name),
    KEY idx_booking_rooms_available (status, price_per_night)
) ENGINE = InnoDB;

SET
    @booking_room_image_path_exists = (
        SELECT COUNT(*)
        FROM information_schema.columns
        WHERE
            table_schema = DATABASE()
            AND table_name = 'booking_rooms'
            AND column_name = 'image_path'
    );

SET
    @booking_room_image_path_sql = IF(
        @booking_room_image_path_exists = 0,
        'ALTER TABLE booking_rooms ADD COLUMN image_path VARCHAR(255) NULL AFTER description',
        'SELECT 1'
    );

PREPARE booking_room_image_path_statement
FROM @booking_room_image_path_sql;

EXECUTE booking_room_image_path_statement;

DEALLOCATE PREPARE booking_room_image_path_statement;

CREATE TABLE IF NOT EXISTS facilities (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    facility_name VARCHAR(120) NOT NULL,
    description VARCHAR(500) NULL,
    opening_hours VARCHAR(120) NULL,
    status ENUM(
        'available',
        'maintenance',
        'inactive'
    ) NOT NULL DEFAULT 'available',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_facilities_status_name (status, facility_name)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS resort_employees (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    source_employee_id BIGINT UNSIGNED NULL,
    full_name VARCHAR(120) NOT NULL,
    position VARCHAR(100) NOT NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(190) NULL,
    employment_status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_resort_employees_source (source_employee_id)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS resort_bookings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_code VARCHAR(30) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    room_id BIGINT UNSIGNED NOT NULL,
    check_in DATE NOT NULL,
    check_out DATE NOT NULL,
    guests TINYINT UNSIGNED NOT NULL,
    nights SMALLINT UNSIGNED NOT NULL,
    total_amount DECIMAL(12, 2) NOT NULL,
    special_request TEXT NULL,
    status ENUM(
        'pending',
        'confirmed',
        'checked_in',
        'checked_out',
        'cancelled'
    ) NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_resort_bookings_code (booking_code),
    KEY idx_resort_bookings_room_dates_status (
        room_id,
        check_in,
        check_out,
        status
    ),
    KEY idx_resort_bookings_user_created (user_id, created_at),
    CONSTRAINT fk_resort_bookings_user FOREIGN KEY (user_id) REFERENCES booking_users (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_resort_bookings_room FOREIGN KEY (room_id) REFERENCES booking_rooms (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS booking_payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(12, 2) NOT NULL,
    payment_method ENUM(
        'cash',
        'gcash',
        'bank_transfer'
    ) NOT NULL DEFAULT 'cash',
    payment_status ENUM('unpaid', 'pending', 'paid') NOT NULL DEFAULT 'unpaid',
    reference_no VARCHAR(120) NULL,
    proof_image VARCHAR(255) NULL,
    paid_at DATETIME NULL,
    archived_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_booking_payments_booking (booking_id),
    KEY idx_booking_payments_status_created (payment_status, created_at),
    CONSTRAINT fk_booking_payments_booking FOREIGN KEY (booking_id) REFERENCES resort_bookings (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS booking_conflict_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id BIGINT UNSIGNED NOT NULL,
    room_name VARCHAR(120) NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    guest_name VARCHAR(150) NOT NULL,
    requested_check_in DATE NOT NULL,
    requested_check_out DATE NOT NULL,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_booking_conflict_attempts_created (attempted_at)
) ENGINE = InnoDB;

SET
    @booking_payment_archived_at_exists = (
        SELECT COUNT(*)
        FROM information_schema.columns
        WHERE
            table_schema = DATABASE()
            AND table_name = 'booking_payments'
            AND column_name = 'archived_at'
    );

SET
    @booking_payment_archived_at_sql = IF(
        @booking_payment_archived_at_exists = 0,
        'ALTER TABLE booking_payments ADD COLUMN archived_at DATETIME NULL AFTER paid_at',
        'SELECT 1'
    );

PREPARE booking_payment_archived_at_statement
FROM
    @booking_payment_archived_at_sql;

EXECUTE booking_payment_archived_at_statement;

DEALLOCATE PREPARE booking_payment_archived_at_statement;

INSERT INTO
    booking_users (
        full_name,
        email,
        password_hash,
        role,
        active,
        created_at,
        updated_at
    )
SELECT
    name,
    email,
    password_hash,
    CASE role
        WHEN 'admin' THEN 'admin'
        ELSE 'employee'
    END,
    active,
    created_at,
    updated_at
FROM users
WHERE
    role IN ('admin', 'staff')
ON DUPLICATE KEY UPDATE
    email = VALUES(email);

INSERT INTO
    booking_rooms (
        room_name,
        room_type,
        description,
        capacity,
        price_per_night,
        status,
        created_at,
        updated_at
    )
SELECT
    r.room_number,
    rt.name,
    rt.description,
    1,
    r.nightly_rate,
    CASE
        WHEN r.status = 'Available' THEN 'available'
        WHEN r.status = 'Under Maintenance' THEN 'maintenance'
        ELSE 'inactive'
    END,
    r.created_at,
    r.updated_at
FROM rooms r
    INNER JOIN room_types rt ON rt.id = r.room_type_id
ON DUPLICATE KEY UPDATE
    room_name = VALUES(room_name);

INSERT INTO
    resort_employees (
        source_employee_id,
        full_name,
        position,
        phone,
        email,
        employment_status,
        created_at
    )
SELECT
    id,
    full_name,
    position,
    phone,
    email,
    CASE
        WHEN active = 1 THEN 'active'
        ELSE 'inactive'
    END,
    created_at
FROM employees
ON DUPLICATE KEY UPDATE
    source_employee_id = VALUES(source_employee_id);

SET
    @initial_room_count = (
        SELECT COUNT(*)
        FROM booking_rooms
    );

INSERT INTO
    booking_rooms (
        room_name,
        room_type,
        description,
        capacity,
        price_per_night,
        status
    )
SELECT 'Seaside Room 1', 'Seaside Room', 'Sea-facing room for 2–3 guests. Downstairs videoke is available as a shared facility.', 3, 4000.00, 'available'
WHERE
    @initial_room_count = 0
UNION ALL
SELECT 'Seaside Room 2', 'Seaside Room', 'Sea-facing room for 2–3 guests. Downstairs videoke is available as a shared facility.', 3, 4000.00, 'available'
WHERE
    @initial_room_count = 0;

INSERT INTO
    facilities (
        facility_name,
        description,
        opening_hours,
        status
    )
SELECT 'Downstairs Videoke', 'Videoke is available downstairs for resort guests. Please confirm availability with resort staff.', 'Please inquire', 'available'
WHERE
    NOT EXISTS (
        SELECT 1
        FROM facilities
        WHERE
            facility_name = 'Downstairs Videoke'
    );