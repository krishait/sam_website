-- sam_v3: mentorship (cabinet → Наставництво, Admin → Наставництво). Run once on the site database (jymf).
-- mentors: accounts that offer to mentor on a server (with which character).
CREATE TABLE IF NOT EXISTS mentors (
    user_id INT NOT NULL,
    server_id INT NOT NULL,
    character_id VARCHAR(32) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, server_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A student account has at most one mentorship that is not declined (student_once); start_level is the student's level
-- when it was asked, so only levels reached later count.
CREATE TABLE IF NOT EXISTS mentorships (
    id INT NOT NULL AUTO_INCREMENT,
    server_id INT NOT NULL,
    mentor_user_id INT NOT NULL,
    mentor_character_id VARCHAR(32) NOT NULL,
    student_user_id INT NOT NULL,
    student_character_id VARCHAR(32) NOT NULL,
    start_level INT NOT NULL,
    status ENUM('pending', 'active', 'declined', 'ended') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    accepted_at DATETIME NULL,
    ended_at DATETIME NULL,
    student_once INT GENERATED ALWAYS AS (IF(status = 'declined', NULL, student_user_id)) STORED,
    PRIMARY KEY (id),
    UNIQUE KEY student_once (student_once),
    KEY mentor (mentor_user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Milestone rewards: once per mentorship, milestone level and side.
CREATE TABLE IF NOT EXISTS mentorship_claims (
    mentorship_id INT NOT NULL,
    milestone INT NOT NULL,
    side ENUM('mentor', 'student') NOT NULL,
    user_id INT NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (mentorship_id, milestone, side)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
