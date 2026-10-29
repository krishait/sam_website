-- sam_v3: mentorship anti-abuse (29.10). Run once on the site database (jymf), after sql_mentorship.sql.
-- Claims get a status: 'given' (rewards paid - every existing claim), 'review' (mentor and student used the same IP:
-- nothing paid until an admin approves in Admin → Наставництво) or 'rejected'; the rewards are kept with the claim.
-- A mentorship keeps why it was flagged or cancelled. Without this file flagged claims are simply refused.
ALTER TABLE mentorship_claims
    ADD COLUMN status ENUM('given', 'review', 'rejected') NOT NULL DEFAULT 'given',
    ADD COLUMN rewards VARCHAR(300) NOT NULL DEFAULT '',
    ADD COLUMN reviewed_by VARCHAR(64) NOT NULL DEFAULT '';

ALTER TABLE mentorships
    ADD COLUMN flag VARCHAR(120) NOT NULL DEFAULT '';
