-- =============================================================
--  Phitsanulok Heritage Virtual Tour — evaluation database
--  MySQL 8.0+ / MariaDB 10.4+   (character set utf8mb4: Thai, English, Chinese)
--
--  Import with phpMyAdmin, Adminer or HeidiSQL (Laragon), or:
--    mysql -u root < database/schema.sql
--
--  On a hosting provider where the database is created for you
--  (and you may not run CREATE DATABASE), delete the two lines in
--  section 1, select your database first, then import the rest.
--
--  Safe to re-run: nothing here drops or empties existing data.
-- =============================================================

-- 1) Database --------------------------------------------------
CREATE DATABASE IF NOT EXISTS phitsanulok_heritage
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE phitsanulok_heritage;

CREATE TABLE IF NOT EXISTS tour_locations (
    id VARCHAR(80) NOT NULL PRIMARY KEY,
    display_order SMALLINT UNSIGNED NOT NULL,
    image_360 VARCHAR(512) NOT NULL,
    image_hd VARCHAR(512) NULL,
    thumbnail VARCHAR(512) NOT NULL,
    sky_rotation DECIMAL(8,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tour_translations (
    location_id VARCHAR(80) NOT NULL,
    lang ENUM('th','en','zh') NOT NULL,
    name VARCHAR(255) NOT NULL,
    short_name VARCHAR(255) NOT NULL,
    summary TEXT NOT NULL,
    details JSON NOT NULL,
    PRIMARY KEY (location_id, lang),
    FOREIGN KEY (location_id) REFERENCES tour_locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tour_place_info (
    location_id VARCHAR(80) NOT NULL PRIMARY KEY,
    details JSON NOT NULL,
    FOREIGN KEY (location_id) REFERENCES tour_locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tour_location_workflow (
    location_id VARCHAR(80) NOT NULL PRIMARY KEY,
    is_public BOOLEAN NOT NULL DEFAULT TRUE,
    reviewer VARCHAR(160) NULL,
    reviewed_at DATETIME NULL,
    FOREIGN KEY (location_id) REFERENCES tour_locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tour_narrations (
    location_id VARCHAR(80) NOT NULL,
    lang ENUM('th','en','zh') NOT NULL,
    layer ENUM('overview','deep_dive') NOT NULL,
    title VARCHAR(255) NOT NULL,
    duration VARCHAR(64) NOT NULL,
    body TEXT NOT NULL,
    audio_text TEXT NOT NULL,
    audio_path VARCHAR(512) NOT NULL,
    PRIMARY KEY (location_id, lang, layer),
    FOREIGN KEY (location_id, lang) REFERENCES tour_translations(location_id, lang) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_visits (
    id CHAR(36) NOT NULL PRIMARY KEY,
    visited_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_visitors (
    visitor_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_site_visitors_last_seen (last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) One row per submitted questionnaire ----------------------
--    The questions themselves are not stored here: their wording
--    (3 languages) lives in assets/data/content.json under
--    "evaluation", and is referred to by dimension id + number.
CREATE TABLE IF NOT EXISTS evaluations (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    submission_id    CHAR(36)     NOT NULL COMMENT 'UUID made by the browser; blocks double submits',
    name             VARCHAR(100) NOT NULL DEFAULT '-' COMMENT 'optional on the form; "-" when left blank',
    role_key         ENUM('tourist', 'student', 'public', 'expert') NULL DEFAULT NULL
                     COMMENT 'same order as evaluation.<lang>.form.roles in content.json',
    lang             ENUM('th', 'en', 'zh') NOT NULL COMMENT 'language the form was filled in',
    feedback         TEXT         NOT NULL COMMENT 'free-text suggestion; empty string when none',
    client_timestamp DATETIME(3)  NULL     COMMENT 'visitor device clock (UTC), for reference only',
    submitted_at     DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) COMMENT 'server time (UTC)',
    PRIMARY KEY (id),
    UNIQUE KEY uq_evaluations_submission (submission_id),
    KEY idx_evaluations_submitted_at (submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) One row per answered question (15 per questionnaire) -----
--    dimension_id: accessibility | content | narrative
--    question_no : 1..5 within that dimension (shown as 1.1, 1.2, …)
CREATE TABLE IF NOT EXISTS evaluation_scores (
    evaluation_id INT UNSIGNED     NOT NULL,
    dimension_id  VARCHAR(32)      NOT NULL,
    question_no   TINYINT UNSIGNED NOT NULL,
    score         TINYINT UNSIGNED NOT NULL COMMENT '1 = least … 5 = most (Likert)',
    PRIMARY KEY (evaluation_id, dimension_id, question_no),
    KEY idx_scores_question (dimension_id, question_no),
    CONSTRAINT fk_scores_evaluation FOREIGN KEY (evaluation_id)
        REFERENCES evaluations (id) ON DELETE CASCADE,
    CONSTRAINT chk_scores_score       CHECK (score BETWEEN 1 AND 5),
    CONSTRAINT chk_scores_question_no CHECK (question_no BETWEEN 1 AND 50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4) Summary views for analysing the results ------------------
--    Mean and sample standard deviation (S.D.) per question,
--    per dimension and overall. Read-only; always up to date.
CREATE OR REPLACE VIEW v_question_summary AS
SELECT dimension_id,
       question_no,
       COUNT(*)                     AS respondents,
       ROUND(AVG(score), 2)         AS mean,
       ROUND(STDDEV_SAMP(score), 2) AS sd
FROM evaluation_scores
GROUP BY dimension_id, question_no
ORDER BY FIELD(dimension_id, 'accessibility', 'content', 'narrative'), question_no;

CREATE OR REPLACE VIEW v_dimension_summary AS
SELECT dimension_id, COUNT(*) AS respondents,
       ROUND(AVG(respondent_mean), 2) AS mean,
       ROUND(STDDEV_SAMP(respondent_mean), 2) AS sd
FROM (
    SELECT evaluation_id, dimension_id, AVG(score) AS respondent_mean
    FROM evaluation_scores
    WHERE dimension_id IN ('accessibility', 'content', 'narrative') AND question_no BETWEEN 1 AND 5
    GROUP BY evaluation_id, dimension_id
    HAVING COUNT(*) = 5
) AS respondent_dimensions
GROUP BY dimension_id
ORDER BY FIELD(dimension_id, 'accessibility', 'content', 'narrative');

CREATE OR REPLACE VIEW v_overall_summary AS
SELECT (SELECT COUNT(*) FROM evaluations) AS respondents,
       (SELECT COUNT(*) FROM evaluations WHERE feedback <> '') AS with_feedback,
       COUNT(*) AS scored_respondents,
       ROUND(AVG(respondent_mean), 2) AS mean,
       ROUND(STDDEV_SAMP(respondent_mean), 2) AS sd
FROM (
    SELECT evaluation_id, AVG(score) AS respondent_mean
    FROM evaluation_scores
    WHERE dimension_id IN ('accessibility', 'content', 'narrative') AND question_no BETWEEN 1 AND 5
    GROUP BY evaluation_id
    HAVING COUNT(*) = 15
) AS respondent_totals;

CREATE OR REPLACE VIEW v_respondents_by_role AS
SELECT role_key, COUNT(*) AS respondents
FROM evaluations
GROUP BY role_key
ORDER BY FIELD(role_key, 'tourist', 'student', 'public', 'expert');
