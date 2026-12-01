-- DEC-190: Database privilege separation template for MySQL 8.4.
-- Parameterised for substitution with envsubst from the server secret store.
-- Never store real usernames, hosts, or passwords in the repository.

CREATE USER IF NOT EXISTS '${DB_APP_USER}'@'${DB_APP_HOST}' IDENTIFIED BY '${DB_APP_PASSWORD}';
CREATE USER IF NOT EXISTS '${DB_MIGRATION_USER}'@'${DB_MIGRATION_HOST}' IDENTIFIED BY '${DB_MIGRATION_PASSWORD}';
CREATE USER IF NOT EXISTS '${DB_READONLY_USER}'@'${DB_READONLY_HOST}' IDENTIFIED BY '${DB_READONLY_PASSWORD}';

-- Migration user: DDL + DML for schema migrations and catalog seeders on ${DB_DATABASE} only.
GRANT
    SELECT, INSERT, UPDATE, DELETE,
    CREATE, DROP, REFERENCES, INDEX, ALTER,
    CREATE TEMPORARY TABLES, LOCK TABLES, EXECUTE,
    CREATE VIEW, SHOW VIEW, CREATE ROUTINE, ALTER ROUTINE, EVENT, TRIGGER
ON `${DB_DATABASE}`.* TO '${DB_MIGRATION_USER}'@'${DB_MIGRATION_HOST}';

-- Read-only user: reporting and export queries (replica / read connection).
GRANT SELECT, SHOW VIEW ON `${DB_DATABASE}`.* TO '${DB_READONLY_USER}'@'${DB_READONLY_HOST}';

-- App user: DML only on application tables, and INSERT + SELECT only on
-- append-only audit tables (audit_logs, login_events) once they exist (P01.2+).
DROP PROCEDURE IF EXISTS `${DB_DATABASE}`.`darsora_apply_app_grants`;

DELIMITER $$

CREATE PROCEDURE `${DB_DATABASE}`.`darsora_apply_app_grants`()
BEGIN
    DECLARE v_audit_tables_exist INT DEFAULT 0;
    DECLARE v_done INT DEFAULT 0;
    DECLARE v_table_name VARCHAR(64);
    DECLARE cur_tables CURSOR FOR
        SELECT TABLE_NAME
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = '${DB_DATABASE}'
          AND TABLE_TYPE = 'BASE TABLE';
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

    SELECT COUNT(*)
    INTO v_audit_tables_exist
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = '${DB_DATABASE}'
      AND TABLE_NAME IN ('audit_logs', 'login_events');

    -- Clear any schema-wide grant safely (error 1141 when no schema grant exists yet).
    BEGIN
        DECLARE CONTINUE HANDLER FOR 1141, 1147 BEGIN END;
        REVOKE ALL PRIVILEGES ON `${DB_DATABASE}`.* FROM '${DB_APP_USER}'@'${DB_APP_HOST}';
    END;

    -- Clear any existing per-table grants safely (error 1147 for tables without grants).
    SET v_done = 0;
    OPEN cur_tables;
    revoke_loop: LOOP
        FETCH cur_tables INTO v_table_name;
        IF v_done = 1 THEN
            LEAVE revoke_loop;
        END IF;

        SET @revoke_sql = CONCAT(
            'REVOKE ALL PRIVILEGES ON `${DB_DATABASE}`.`',
            REPLACE(v_table_name, '`', '``'),
            '` FROM \'${DB_APP_USER}\'@\'${DB_APP_HOST}\''
        );
        PREPARE stmt_rev FROM @revoke_sql;
        BEGIN
            DECLARE CONTINUE HANDLER FOR 1141, 1147 BEGIN END;
            EXECUTE stmt_rev;
        END;
        DEALLOCATE PREPARE stmt_rev;
    END LOOP;
    CLOSE cur_tables;

    IF v_audit_tables_exist = 0 THEN
        GRANT SELECT, INSERT, UPDATE, DELETE ON `${DB_DATABASE}`.* TO '${DB_APP_USER}'@'${DB_APP_HOST}';
    ELSE
        SET v_done = 0;
        OPEN cur_tables;
        grant_loop: LOOP
            FETCH cur_tables INTO v_table_name;
            IF v_done = 1 THEN
                LEAVE grant_loop;
            END IF;

            IF v_table_name IN ('audit_logs', 'login_events') THEN
                SET @grant_sql = CONCAT(
                    'GRANT SELECT, INSERT ON `${DB_DATABASE}`.`',
                    REPLACE(v_table_name, '`', '``'),
                    '` TO \'${DB_APP_USER}\'@\'${DB_APP_HOST}\''
                );
            ELSE
                SET @grant_sql = CONCAT(
                    'GRANT SELECT, INSERT, UPDATE, DELETE ON `${DB_DATABASE}`.`',
                    REPLACE(v_table_name, '`', '``'),
                    '` TO \'${DB_APP_USER}\'@\'${DB_APP_HOST}\''
                );
            END IF;

            PREPARE stmt FROM @grant_sql;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        END LOOP;
        CLOSE cur_tables;
    END IF;
END$$

DELIMITER ;

CALL `${DB_DATABASE}`.`darsora_apply_app_grants`();
DROP PROCEDURE IF EXISTS `${DB_DATABASE}`.`darsora_apply_app_grants`;

FLUSH PRIVILEGES;
