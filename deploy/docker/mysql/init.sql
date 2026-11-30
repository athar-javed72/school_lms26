-- Local development only
CREATE DATABASE IF NOT EXISTS `darsora` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE IF NOT EXISTS `darsora_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
GRANT ALL PRIVILEGES ON `darsora`.* TO 'darsora'@'%';
GRANT ALL PRIVILEGES ON `darsora_test`.* TO 'darsora'@'%';
FLUSH PRIVILEGES;
