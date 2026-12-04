-- Migration 010: helpdesk tickets and replies (round 49).
-- People who can make schedules (admin, teacher, student officer, student
-- mayor) can message the admins through the system; the admins get a
-- notification for each new message and each reply. Run once on an
-- existing database; a fresh import of database/rst_db.sql already
-- includes these tables.
CREATE TABLE IF NOT EXISTS tblHelpdeskTickets (
  ticket_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  subject    VARCHAR(150) NOT NULL,
  message    TEXT NOT NULL,
  status     VARCHAR(20) NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (ticket_id),
  KEY idx_tickets_user (user_id, status, created_at),
  CONSTRAINT fk_tickets_user FOREIGN KEY (user_id)
    REFERENCES tblUsers (user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT chk_tickets_status CHECK (status IN ('open', 'closed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tblHelpdeskReplies (
  reply_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id  INT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  message    TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (reply_id),
  KEY idx_replies_ticket (ticket_id, created_at),
  CONSTRAINT fk_replies_ticket FOREIGN KEY (ticket_id)
    REFERENCES tblHelpdeskTickets (ticket_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_replies_user FOREIGN KEY (user_id)
    REFERENCES tblUsers (user_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
