CREATE TABLE enrollments (
  course_id TEXT NOT NULL REFERENCES courses(id) ON DELETE CASCADE,
  learner_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(course_id, learner_id)
);
CREATE INDEX enrollments_learner ON enrollments(learner_id, course_id);
CREATE TABLE lesson_progress (
  course_id TEXT NOT NULL,
  learner_id TEXT NOT NULL,
  node_id TEXT NOT NULL,
  completed INTEGER NOT NULL DEFAULT 0 CHECK (completed IN (0,1)),
  seen_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(course_id, learner_id, node_id),
  FOREIGN KEY (course_id, learner_id) REFERENCES enrollments(course_id, learner_id) ON DELETE CASCADE
);
CREATE TABLE learner_activity (
  course_id TEXT NOT NULL,
  learner_id TEXT NOT NULL,
  node_id TEXT NOT NULL,
  block_id TEXT NOT NULL,
  completed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(course_id, learner_id, node_id, block_id),
  FOREIGN KEY(course_id, learner_id) REFERENCES enrollments(course_id, learner_id) ON DELETE CASCADE
);
CREATE TABLE learner_notes (
  course_id TEXT NOT NULL,
  learner_id TEXT NOT NULL,
  node_id TEXT NOT NULL,
  note TEXT NOT NULL DEFAULT '',
  bookmarked INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY(course_id, learner_id, node_id),
  FOREIGN KEY(course_id, learner_id) REFERENCES enrollments(course_id, learner_id) ON DELETE CASCADE
);
CREATE TABLE assessment_attempts (
  id TEXT PRIMARY KEY,
  course_id TEXT NOT NULL,
  learner_id TEXT NOT NULL,
  assessment_id TEXT NOT NULL,
  version INTEGER NOT NULL,
  layout TEXT NOT NULL CHECK (json_valid(layout)),
  answers TEXT CHECK (json_valid(answers)),
  feedback TEXT CHECK (json_valid(feedback)),
  score REAL,
  possible REAL,
  status TEXT NOT NULL CHECK (status IN ('started','expired','submitted','graded')),
  started_at INTEGER NOT NULL,
  expires_at INTEGER,
  submitted_at INTEGER,
  FOREIGN KEY (course_id, learner_id) REFERENCES enrollments(course_id, learner_id) ON DELETE CASCADE,
  FOREIGN KEY (course_id, version) REFERENCES course_versions(course_id, version)
);
CREATE INDEX attempts_student ON assessment_attempts(course_id, learner_id, assessment_id);
