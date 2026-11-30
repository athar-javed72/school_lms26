-- Local development only
CREATE DATABASE IF NOT EXISTS `darsgah` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE IF NOT EXISTS `darsgah_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
GRANT ALL PRIVILEGES ON `darsgah`.* TO 'darsgah'@'%';
GRANT ALL PRIVILEGES ON `darsgah_test`.* TO 'darsgah'@'%';
FLUSH PRIVILEGES;
