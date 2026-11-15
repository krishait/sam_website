-- sam_v3 chat: unread group messages, e-mail about new messages, shared support inbox. Run once on the site database
-- (jymf); running it again changes nothing. The old site's chat tables (messages, chat_groups, chat_group_members) are
-- not changed.

-- Up to which message each member has read a group (the unread counter). Existing members start as "all read".
CREATE TABLE IF NOT EXISTS chat_group_reads (
    user_id INT NOT NULL,
    group_id INT NOT NULL,
    last_read INT NOT NULL DEFAULT 0,
    PRIMARY KEY (user_id, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO chat_group_reads (user_id, group_id, last_read)
SELECT m.user_id, m.group_id, COALESCE((SELECT MAX(x.message_id) FROM messages x WHERE x.group_id = m.group_id), 0) FROM chat_group_members m;

-- E-mail about new chat messages: on/off per account (off unless the player turns it on) and the unsubscribe token.
CREATE TABLE IF NOT EXISTS chat_email_prefs (
    user_id INT NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    token CHAR(32) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One waiting letter per account and conversation (cron/chat_mail.php sends it when the message is still unread).
CREATE TABLE IF NOT EXISTS chat_email_queue (
    user_id INT NOT NULL,
    conv VARCHAR(20) NOT NULL,
    message_id INT NOT NULL,
    due_at DATETIME NOT NULL,
    PRIMARY KEY (user_id, conv),
    KEY due (due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- When the last letter about a conversation went out (at most one per conversation per 30 minutes).
CREATE TABLE IF NOT EXISTS chat_email_sent (
    user_id INT NOT NULL,
    conv VARCHAR(20) NOT NULL,
    sent_at DATETIME NOT NULL,
    PRIMARY KEY (user_id, conv)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Support answers: the message is from the support account, this keeps which staff member wrote it.
CREATE TABLE IF NOT EXISTS chat_support_replies (
    message_id INT NOT NULL,
    staff_id INT NOT NULL,
    PRIMARY KEY (message_id),
    KEY staff (staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
