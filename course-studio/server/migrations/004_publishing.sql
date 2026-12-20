ALTER TABLE courses ADD COLUMN scheduled_at INTEGER;
ALTER TABLE courses ADD COLUMN scheduled_by TEXT REFERENCES users(id);
CREATE INDEX courses_scheduled ON courses(scheduled_at) WHERE scheduled_at IS NOT NULL;
