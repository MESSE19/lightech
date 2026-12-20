-- The Moodle course a teacher opened the studio from; new studio courses are added there when published.
ALTER TABLE users ADD COLUMN moodle_course INTEGER;
ALTER TABLE courses ADD COLUMN moodle_course INTEGER;
