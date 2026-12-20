-- ABnexus: compatible with MariaDB 10.4.32+. Non-destructive schema creation.

CREATE DATABASE IF NOT EXISTS abnexus
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE abnexus;


-- 1. Users
CREATE TABLE IF NOT EXISTS users (
  user_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100)    NOT NULL,
  email         VARCHAR(255)    NOT NULL,
  password_hash VARCHAR(255)    NOT NULL,
  role ENUM('STUDENT','ADMIN') NOT NULL DEFAULT 'STUDENT',
  decimal_places TINYINT UNSIGNED NOT NULL DEFAULT 6,
  created_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Methods
CREATE TABLE IF NOT EXISTS methods (
  method_id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name                 VARCHAR(150)    NOT NULL,
  category             VARCHAR(100)    NOT NULL,
  theory               TEXT            NULL DEFAULT NULL,
  algorithm            LONGTEXT        NULL DEFAULT NULL,
  applications         TEXT            NULL DEFAULT NULL,
  stepwise_explanation LONGTEXT        NULL DEFAULT NULL,
  formula              TEXT            NULL DEFAULT NULL,
  convergence          TEXT            NULL DEFAULT NULL,
  engine_key VARCHAR(50) NULL,
  seed_key VARCHAR(50) NULL,
  status ENUM('DRAFT','PUBLISHED','ARCHIVED') NOT NULL DEFAULT 'PUBLISHED',
  sort_order INT NOT NULL DEFAULT 0,
  is_featured BOOLEAN NOT NULL DEFAULT 0,
  formula_tex TEXT NULL,
  lesson_input JSON NULL,
  created_at           TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (method_id),
  UNIQUE KEY uq_methods_name (name),
  KEY idx_methods_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Method input definitions
CREATE TABLE IF NOT EXISTS method_inputs (
  method_input_id  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  method_id        BIGINT UNSIGNED NOT NULL,
  input_key        VARCHAR(100)    NOT NULL,
  label            VARCHAR(150)    NOT NULL,
  data_type        ENUM('NUMBER','INTEGER','TEXT','MATRIX','VECTOR','FUNCTION','BOOLEAN','JSON') NOT NULL,
  is_required      BOOLEAN         NOT NULL DEFAULT TRUE,
  default_value    JSON            NULL DEFAULT NULL,
  validation_rules JSON            NULL DEFAULT NULL,
  display_order    INT UNSIGNED    NOT NULL DEFAULT 0,
  PRIMARY KEY (method_input_id),
  UNIQUE KEY uq_method_inputs_method_key (method_id, input_key),
  CONSTRAINT fk_method_inputs_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT chk_method_inputs_key CHECK (CHAR_LENGTH(TRIM(input_key)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Code samples
CREATE TABLE IF NOT EXISTS code_samples (
  sample_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  method_id   BIGINT UNSIGNED NOT NULL,
  language    ENUM('Python','C') NOT NULL,
  title       VARCHAR(200)    NOT NULL,
  code        LONGTEXT        NOT NULL,
  description TEXT            NULL DEFAULT NULL,
  created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (sample_id),
  KEY idx_code_samples_method_lang (method_id, language),
  CONSTRAINT fk_code_samples_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Solved examples
CREATE TABLE IF NOT EXISTS solved_examples (
  example_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  method_id       BIGINT UNSIGNED NOT NULL,
  title           VARCHAR(200)    NOT NULL,
  equation        TEXT            NULL DEFAULT NULL,
  description     LONGTEXT        NULL DEFAULT NULL,
  iteration_table JSON            NULL DEFAULT NULL,
  graph_data      JSON            NULL DEFAULT NULL,
  difficulty      ENUM('Easy','Medium','Hard') NOT NULL DEFAULT 'Easy',
  created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (example_id),
  KEY idx_solved_examples_method_diff (method_id, difficulty),
  CONSTRAINT fk_solved_examples_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Solver history (result_data follows the Solver Result JSON spec)
CREATE TABLE IF NOT EXISTS solved_problems (
  solved_problem_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id           BIGINT UNSIGNED NOT NULL,
  method_id         BIGINT UNSIGNED NOT NULL,
  input_data        JSON            NOT NULL,
  result_data       JSON            NULL DEFAULT NULL,
  iterations        INT UNSIGNED    NULL DEFAULT NULL,
  status            ENUM('SUCCESS','FAILED','IN_PROGRESS') NOT NULL DEFAULT 'IN_PROGRESS',
  error_message     TEXT            NULL DEFAULT NULL,
  solved_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (solved_problem_id),
  KEY idx_solved_problems_user_time (user_id, solved_at),
  KEY idx_solved_problems_method (method_id),
  CONSTRAINT fk_solved_problems_user
    FOREIGN KEY (user_id) REFERENCES users (user_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT fk_solved_problems_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT chk_solved_problems_result_object
    CHECK (result_data IS NULL OR JSON_TYPE(result_data) = 'OBJECT'),
  CONSTRAINT chk_solver_success_result 
    CHECK ( status <> 'SUCCESS' OR result_data IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Practice MCQs
CREATE TABLE IF NOT EXISTS practice_questions (
  question_id    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  method_id      BIGINT UNSIGNED NOT NULL,
  question       LONGTEXT        NOT NULL,
  option_a       TEXT            NOT NULL,
  option_b       TEXT            NOT NULL,
  option_c       TEXT            NOT NULL,
  option_d       TEXT            NOT NULL,
  correct_answer ENUM('A','B','C','D') NOT NULL,
  explanation    TEXT            NULL DEFAULT NULL,
  difficulty     ENUM('Easy','Medium','Hard') NOT NULL DEFAULT 'Easy',
  is_active      BOOLEAN         NOT NULL DEFAULT TRUE,
  created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (question_id),
  KEY idx_practice_questions_method (method_id, is_active, difficulty),
  CONSTRAINT fk_practice_questions_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Practice attempts
CREATE TABLE IF NOT EXISTS practice_attempts (
  attempt_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         BIGINT UNSIGNED NOT NULL,
  question_id     BIGINT UNSIGNED NOT NULL,
  selected_answer ENUM('A','B','C','D') NOT NULL,
  is_correct      BOOLEAN         NOT NULL,
  points_awarded  DECIMAL(8,2)    NOT NULL DEFAULT 0,
  attempted_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (attempt_id),
  KEY idx_practice_attempts_user_q (user_id, question_id),
  KEY idx_practice_attempts_question (question_id),
  CONSTRAINT fk_practice_attempts_user
    FOREIGN KEY (user_id) REFERENCES users (user_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT fk_practice_attempts_question
    FOREIGN KEY (question_id) REFERENCES practice_questions (question_id)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT chk_practice_attempts_points CHECK (points_awarded >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Iteration problems (input_data = solver tolerance; grading_* = answer grading)
CREATE TABLE IF NOT EXISTS iteration_problems (
  problem_id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  method_id             BIGINT UNSIGNED NOT NULL,
  created_by            BIGINT UNSIGNED NULL DEFAULT NULL,
  title                 VARCHAR(200)    NOT NULL,
  question              LONGTEXT        NOT NULL,
  input_data            JSON            NOT NULL,
  grading_abs_tolerance DOUBLE          NOT NULL DEFAULT 0.0001,
  grading_rel_tolerance DOUBLE          NULL DEFAULT NULL,
  problem_type          ENUM('PREBUILT','CUSTOM') NOT NULL DEFAULT 'PREBUILT',
  difficulty            ENUM('Easy','Medium','Hard') NOT NULL DEFAULT 'Easy',
  is_active             BOOLEAN         NOT NULL DEFAULT TRUE,
  created_at            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (problem_id),
  KEY idx_iteration_problems_method (method_id, is_active, difficulty),
  KEY idx_iteration_problems_creator (created_by),
  CONSTRAINT fk_iteration_problems_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT fk_iteration_problems_creator
    FOREIGN KEY (created_by) REFERENCES users (user_id)
    ON DELETE SET NULL ON UPDATE RESTRICT,
  CONSTRAINT chk_iteration_problems_abs_tol CHECK (grading_abs_tolerance >= 0),
  CONSTRAINT chk_iteration_problems_rel_tol CHECK (grading_rel_tolerance IS NULL OR grading_rel_tolerance >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Iteration answer key (compare DOUBLE values with tolerance)
CREATE TABLE IF NOT EXISTS iteration_answers (
  answer_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  problem_id    BIGINT UNSIGNED NOT NULL,
  iteration_no  INT UNSIGNED    NOT NULL,
  column_name   VARCHAR(100)    NOT NULL,
  correct_value DOUBLE          NOT NULL,
  PRIMARY KEY (answer_id),
  -- target of composite FK from iteration_attempt_cells
  UNIQUE KEY uq_iteration_answers_cell (problem_id, iteration_no, column_name),
  CONSTRAINT fk_iteration_answers_problem
    FOREIGN KEY (problem_id) REFERENCES iteration_problems (problem_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT chk_iteration_answers_no CHECK (iteration_no > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. Iteration attempts
CREATE TABLE IF NOT EXISTS iteration_attempts (
  attempt_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      BIGINT UNSIGNED NOT NULL,
  problem_id   BIGINT UNSIGNED NOT NULL,
  started_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_at TIMESTAMP       NULL DEFAULT NULL,
  score        DECIMAL(8,2)    NULL DEFAULT NULL,
  status       ENUM('IN_PROGRESS','SUBMITTED','EVALUATED') NOT NULL DEFAULT 'IN_PROGRESS',
  PRIMARY KEY (attempt_id),
  -- target of composite FK from iteration_attempt_cells
  UNIQUE KEY uq_iteration_attempts_attempt_problem (attempt_id, problem_id),
  KEY idx_iteration_attempts_user_problem (user_id, problem_id),
  KEY idx_iteration_attempts_problem (problem_id),
  CONSTRAINT fk_iteration_attempts_user
    FOREIGN KEY (user_id) REFERENCES users (user_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT fk_iteration_attempts_problem
    FOREIGN KEY (problem_id) REFERENCES iteration_problems (problem_id)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT chk_iteration_attempts_score CHECK (score IS NULL OR score >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12. Submitted cells (composite FKs validate attempt and answer key)
CREATE TABLE IF NOT EXISTS iteration_attempt_cells (
  cell_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attempt_id    BIGINT UNSIGNED NOT NULL,
  problem_id    BIGINT UNSIGNED NOT NULL,
  iteration_no  INT UNSIGNED    NOT NULL,
  column_name   VARCHAR(100)    NOT NULL,
  student_value DOUBLE          NULL DEFAULT NULL,
  is_correct    BOOLEAN         NULL DEFAULT NULL,
  submitted_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cell_id),
  UNIQUE KEY uq_iteration_attempt_cells_cell (attempt_id, iteration_no, column_name),
  KEY idx_iteration_attempt_cells_key (problem_id, iteration_no, column_name),
  CONSTRAINT fk_iteration_attempt_cells_attempt
    FOREIGN KEY (attempt_id, problem_id)
    REFERENCES iteration_attempts (attempt_id, problem_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT fk_iteration_attempt_cells_answer
    FOREIGN KEY (problem_id, iteration_no, column_name)
    REFERENCES iteration_answers (problem_id, iteration_no, column_name)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT chk_iteration_attempt_cells_no CHECK (iteration_no > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. Code problems (both grading tolerances NULL = exact comparison)
CREATE TABLE IF NOT EXISTS code_problems (
  code_problem_id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  method_id             BIGINT UNSIGNED NOT NULL,
  title                 VARCHAR(200)    NOT NULL,
  description           LONGTEXT        NOT NULL,
  input_data            JSON            NOT NULL,
  test_cases            JSON            NOT NULL,
  grading_abs_tolerance DOUBLE          NULL DEFAULT NULL,
  grading_rel_tolerance DOUBLE          NULL DEFAULT NULL,
  difficulty            ENUM('Easy','Medium','Hard') NOT NULL DEFAULT 'Easy',
  language              ENUM('Python','C','Both')     NOT NULL DEFAULT 'Both',
  -- Optional order of the values sent to a student's program, e.g. '{x0} {y0} {h} {xn}'.
  stdin_template        VARCHAR(255)    NULL DEFAULT NULL,
  is_active             BOOLEAN         NOT NULL DEFAULT TRUE,
  created_at            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (code_problem_id),
  -- target of composite FK from code_submissions
  UNIQUE KEY uq_code_problems_id_method (code_problem_id, method_id),
  KEY idx_code_problems_method (method_id, is_active, difficulty),
  CONSTRAINT fk_code_problems_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT chk_code_problems_abs_tol CHECK (grading_abs_tolerance IS NULL OR grading_abs_tolerance >= 0),
  CONSTRAINT chk_code_problems_rel_tol CHECK (grading_rel_tolerance IS NULL OR grading_rel_tolerance >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. Code submissions (composite FK keeps method_id consistent with the problem)
CREATE TABLE IF NOT EXISTS code_submissions (
  submission_id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id               BIGINT UNSIGNED NOT NULL,
  method_id             BIGINT UNSIGNED NOT NULL,
  code_problem_id       BIGINT UNSIGNED NULL DEFAULT NULL,
  language              ENUM('Python','C') NOT NULL,
  code                  LONGTEXT        NOT NULL,
  input_data            JSON            NULL DEFAULT NULL,
  output_data           JSON            NULL DEFAULT NULL,
  expected_output       JSON            NULL DEFAULT NULL,
  grading_abs_tolerance DOUBLE          NULL DEFAULT NULL,
  grading_rel_tolerance DOUBLE          NULL DEFAULT NULL,
  is_correct            BOOLEAN         NULL DEFAULT NULL,
  execution_status      ENUM('PENDING','RUNNING','COMPLETED','COMPILE_ERROR',
                             'RUNTIME_ERROR','TIMEOUT','REJECTED') NOT NULL DEFAULT 'PENDING',
  error_message         TEXT            NULL DEFAULT NULL,
  execution_time_ms     INT UNSIGNED    NULL DEFAULT NULL,
  submitted_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (submission_id),
  KEY idx_code_submissions_user_time (user_id, submitted_at),
  KEY idx_code_submissions_user_method (user_id, method_id),
  KEY idx_code_submissions_problem_method (code_problem_id, method_id),
  KEY idx_code_submissions_status (execution_status),
  CONSTRAINT fk_code_submissions_user
    FOREIGN KEY (user_id) REFERENCES users (user_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT fk_code_submissions_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  -- RESTRICT: method_id is NOT NULL, so SET NULL is not possible
  CONSTRAINT fk_code_submissions_problem_method
    FOREIGN KEY (code_problem_id, method_id)
    REFERENCES code_problems (code_problem_id, method_id)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT chk_code_submissions_abs_tol CHECK (grading_abs_tolerance IS NULL OR grading_abs_tolerance >= 0),
  CONSTRAINT chk_code_submissions_rel_tol CHECK (grading_rel_tolerance IS NULL OR grading_rel_tolerance >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 15. Per-user method progress (completion_percentage is generated; do not write it)
CREATE TABLE IF NOT EXISTS user_method_progress (
  progress_id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id               BIGINT UNSIGNED NOT NULL,
  method_id             BIGINT UNSIGNED NOT NULL,
  learn_completed       BOOLEAN         NOT NULL DEFAULT FALSE,
  solver_used           BOOLEAN         NOT NULL DEFAULT FALSE,
  practice_completed    BOOLEAN         NOT NULL DEFAULT FALSE,
  code_submitted        BOOLEAN         NOT NULL DEFAULT FALSE,
  completion_percentage DECIMAL(5,2)    GENERATED ALWAYS AS
    ((learn_completed + solver_used + practice_completed + code_submitted) * 25) STORED,
  last_activity         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                        ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (progress_id),
  UNIQUE KEY uq_user_method_progress (user_id, method_id),
  KEY idx_user_method_progress_method (method_id),
  CONSTRAINT fk_user_method_progress_user
    FOREIGN KEY (user_id) REFERENCES users (user_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT fk_user_method_progress_method
    FOREIGN KEY (method_id) REFERENCES methods (method_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT chk_user_method_progress_pct
    CHECK (completion_percentage BETWEEN 0 AND 100),

  CONSTRAINT chk_progress_flags 
  CHECK (
  learn_completed IN (0, 1)
  AND solver_used IN (0, 1)
  AND practice_completed IN (0, 1)
  AND code_submitted IN (0, 1)
)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 16. Scoring ledger (source_id is polymorphic, intentionally not an FK)
CREATE TABLE IF NOT EXISTS score_events (
  score_event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        BIGINT UNSIGNED NOT NULL,
  event_type     ENUM('SOLVER_RUN','PRACTICE_ATTEMPT','ITERATION_ATTEMPT',
                      'CODE_SUBMISSION','MANUAL_ADJUSTMENT') NOT NULL,
  source_id      BIGINT UNSIGNED NULL DEFAULT NULL,
  event_key      VARCHAR(191)    NOT NULL,
  points         DECIMAL(8,2)    NOT NULL,
  created_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (score_event_id),
  UNIQUE KEY uq_score_events_event_key (event_key),
  KEY idx_score_events_user_time (user_id, created_at),
  KEY idx_score_events_source (event_type, source_id),
  CONSTRAINT fk_score_events_user
    FOREIGN KEY (user_id) REFERENCES users (user_id)
    ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT chk_score_events_source
    CHECK (event_type = 'MANUAL_ADJUSTMENT' OR source_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 17. pending_registrations for OTP Verifications
CREATE TABLE IF NOT EXISTS pending_registrations (
    email VARCHAR(255) NOT NULL,
    name VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    otp_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_sent_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (email),
    KEY idx_pending_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 18. Password resets
CREATE TABLE IF NOT EXISTS password_resets (
    reset_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (reset_id),
    UNIQUE KEY uq_password_reset_token (token_hash),
    KEY idx_password_reset_user (user_id),
    KEY idx_password_reset_expiry (expires_at),

    CONSTRAINT fk_password_reset_user
        FOREIGN KEY (user_id)
        REFERENCES users(user_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;



