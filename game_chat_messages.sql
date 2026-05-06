-- À exécuter une fois sur la base RushData (phpMyAdmin ou client MySQL).
CREATE TABLE IF NOT EXISTS game_chat_messages (
  ID INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ID_Game INT UNSIGNED NOT NULL,
  Sender_ID INT UNSIGNED NOT NULL,
  Message_Text VARCHAR(300) NOT NULL,
  Created_At DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (ID),
  KEY idx_game_id (ID_Game, ID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
