CREATE TABLE course_certificates (
  id TEXT PRIMARY KEY,
  course_id TEXT NOT NULL,
  learner_id TEXT NOT NULL,
  version INTEGER NOT NULL,
  learner_name TEXT NOT NULL,
  course_title TEXT NOT NULL,
  issued_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE(course_id, learner_id, version),
  FOREIGN KEY(course_id, learner_id) REFERENCES enrollments(course_id, learner_id) ON DELETE CASCADE,
  FOREIGN KEY(course_id, version) REFERENCES course_versions(course_id, version)
);
