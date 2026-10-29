-- sam_v3: mentorship stages of character power (29.10). Run once on the site database (jymf), after sql_mentorship.sql.
-- The student's power when it asked: a stage of power alone counts only above it (like start_level for levels).
-- Without it such stages count from 0 (the student_max_power limit still applies at the request).
ALTER TABLE mentorships ADD COLUMN start_power BIGINT NOT NULL DEFAULT 0;
