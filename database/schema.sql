-- Care Core: canonical schema (MySQL 8 / MariaDB 10.5+, utf8mb4).
--
-- Principles
--  * One database, many modules. Every tenant table carries organisation_id.
--  * A person is one permanent identity. Staff, people supported and contacts are RELATIONSHIPS of a person
--    (employments, support_episodes, ...), never copies of them.
--  * Relationships are periods (valid_from / valid_to, start_date / end_date). Nothing is overwritten: a rehire, a move
--    or a return to a team is a new row. "Active on date D" means start <= D and (end IS NULL or end >= D).
--  * Public identifiers are UUIDs (CHAR(36)); internal keys are BIGINT.
--  * Everything that changes state writes an audit row and an outbox event in the SAME transaction.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS password_resets, email_log, leave_swaps, staff_documents, absences, leave_allowances, interviews, work_sources, sso_codes, sso_clients, sso_keys, organisation_settings, recovery_codes, user_security, referral_skills, referrals, application_checks, applications, vacancies, job_role_requirements, job_roles, import_runs, import_refs, api_idempotency, api_rate, api_keys, learning_records, appraisals, supervisions, registrations, profile_changes, employment_details, person_profiles, schema_migrations, webhook_deliveries, webhook_endpoints, outbox_events, audit_log, scim_tokens,
    login_attempts, tasks, checklist_template_items, checklist_templates, key_worker_assignments, person_contacts,
    care_needs, support_episodes, team_assignments, teams, employment_changes, employments, users, persons,
    organisation_modules, organisations;

CREATE TABLE organisations (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid        CHAR(36)     NOT NULL,
    name        VARCHAR(200) NOT NULL,
    slug        VARCHAR(80)  NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_org_uuid (uuid),
    UNIQUE KEY uq_org_slug (slug)
) ENGINE=InnoDB;

-- Modules a customer has switched on: people, staff, teams, care, identity.
CREATE TABLE organisation_modules (
    organisation_id BIGINT UNSIGNED NOT NULL,
    module          VARCHAR(40) NOT NULL,
    enabled         TINYINT(1)  NOT NULL DEFAULT 1,
    PRIMARY KEY (organisation_id, module),
    CONSTRAINT fk_orgmod_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- The permanent identity of a human. Never deleted by the lifecycle: leaving only ends relationships.
CREATE TABLE persons (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    first_name      VARCHAR(100) NOT NULL,
    last_name       VARCHAR(100) NOT NULL,
    preferred_name  VARCHAR(100) NULL,
    date_of_birth   DATE         NULL,
    sex             CHAR(1)      NULL,
    nhs_number      VARCHAR(10)  NULL,
    email           VARCHAR(190) NULL,
    phone           VARCHAR(40)  NULL,
    employment_status VARCHAR(100) NULL,
    gp_practice     VARCHAR(255) NULL,
    address_line1   VARCHAR(190) NULL,
    address_line2   VARCHAR(190) NULL,
    town            VARCHAR(100) NULL,
    area            VARCHAR(100) NULL,
    postcode        VARCHAR(12)  NULL,
    notes           TEXT         NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_person_uuid (uuid),
    UNIQUE KEY uq_person_nhs (organisation_id, nhs_number),
    KEY idx_person_org_name (organisation_id, last_name, first_name),
    KEY idx_person_org_email (organisation_id, email),
    CONSTRAINT fk_person_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- A login. One account per email address. access_ends_on is how a leaver loses access on the right day without a job.
CREATE TABLE users (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid              CHAR(36)     NOT NULL,
    organisation_id   BIGINT UNSIGNED NOT NULL,
    person_id         BIGINT UNSIGNED NULL,
    email             VARCHAR(190) NOT NULL,
    oidc_subject      VARCHAR(100) NULL,
    password_hash     VARCHAR(255) NULL,
    password_changed_at DATETIME   NULL,
    role              ENUM('admin','manager','staff') NOT NULL DEFAULT 'staff',
    status            ENUM('active','invited','disabled') NOT NULL DEFAULT 'active',
    access_ends_on    DATE         NULL,
    invite_token_hash CHAR(64)     NULL,
    invite_expires_at DATETIME     NULL,
    last_login_at     DATETIME     NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_uuid (uuid),
    UNIQUE KEY uq_user_email (email),
    UNIQUE KEY uq_user_oidc (oidc_subject),
    KEY idx_user_person (person_id),
    KEY idx_user_invite (invite_token_hash),
    CONSTRAINT fk_user_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE SET NULL
) ENGINE=InnoDB;

-- One stint of employment. A rehire is a NEW row for the same person.
CREATE TABLE employments (
    id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid                   CHAR(36)     NOT NULL,
    organisation_id        BIGINT UNSIGNED NOT NULL,
    person_id              BIGINT UNSIGNED NOT NULL,
    employee_ref           VARCHAR(50)  NULL,
    job_title              VARCHAR(150) NOT NULL,
    contract_type          VARCHAR(40)  NOT NULL DEFAULT 'permanent',
    hours_per_week         DECIMAL(5,2) NULL,
    start_date             DATE         NOT NULL,
    end_date               DATE         NULL,
    leaving_reason         VARCHAR(80)  NULL,
    line_manager_person_id BIGINT UNSIGNED NULL,
    created_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_employment_uuid (uuid),
    UNIQUE KEY uq_employment_ref (organisation_id, employee_ref),
    KEY idx_employment_person (person_id, end_date),
    KEY idx_employment_org_end (organisation_id, end_date),
    CONSTRAINT fk_emp_org    FOREIGN KEY (organisation_id)        REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_emp_person FOREIGN KEY (person_id)              REFERENCES persons (id)       ON DELETE CASCADE,
    CONSTRAINT fk_emp_mgr    FOREIGN KEY (line_manager_person_id) REFERENCES persons (id)       ON DELETE SET NULL
) ENGINE=InnoDB;

-- What changed in a move, and from when.
CREATE TABLE employment_changes (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    employment_id  BIGINT UNSIGNED NOT NULL,
    effective_date DATE         NOT NULL,
    field          VARCHAR(40)  NOT NULL,
    from_value     VARCHAR(255) NULL,
    to_value       VARCHAR(255) NULL,
    changed_by     BIGINT UNSIGNED NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_empchg_emp (employment_id, effective_date),
    CONSTRAINT fk_empchg_emp FOREIGN KEY (employment_id) REFERENCES employments (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE teams (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    parent_team_id  BIGINT UNSIGNED NULL,
    name            VARCHAR(200) NOT NULL,
    kind            VARCHAR(40)  NOT NULL DEFAULT 'care',
    staff_only      TINYINT(1)   NOT NULL DEFAULT 0,
    active          TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_team_uuid (uuid),
    KEY idx_team_org (organisation_id, active),
    KEY idx_team_parent (parent_team_id),
    CONSTRAINT fk_team_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_team_parent FOREIGN KEY (parent_team_id)  REFERENCES teams (id)         ON DELETE SET NULL
) ENGINE=InnoDB;

-- Who is in which team, and when. Staff and people supported both live here (staff_only teams refuse the latter).
CREATE TABLE team_assignments (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    team_id         BIGINT UNSIGNED NOT NULL,
    person_id       BIGINT UNSIGNED NOT NULL,
    role            VARCHAR(80)  NULL,
    is_primary      TINYINT(1)   NOT NULL DEFAULT 0,
    valid_from      DATE         NOT NULL,
    valid_to        DATE         NULL,
    source          VARCHAR(30)  NOT NULL DEFAULT 'manual',
    notes           VARCHAR(500) NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ta_uuid (uuid),
    KEY idx_ta_team (team_id, valid_to),
    KEY idx_ta_person (person_id, valid_to),
    CONSTRAINT fk_ta_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_ta_team   FOREIGN KEY (team_id)         REFERENCES teams (id)         ON DELETE CASCADE,
    CONSTRAINT fk_ta_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- People we support: a period of support. The health and care detail below is the sensitive part of the database.
CREATE TABLE support_episodes (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid                CHAR(36)     NOT NULL,
    organisation_id     BIGINT UNSIGNED NOT NULL,
    person_id           BIGINT UNSIGNED NOT NULL,
    reference           VARCHAR(50)  NULL,
    nhs_number          VARCHAR(20)  NULL,
    local_authority_ref VARCHAR(50)  NULL,
    start_date          DATE         NOT NULL,
    end_date            DATE         NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_episode_uuid (uuid),
    KEY idx_episode_person (person_id, end_date),
    KEY idx_episode_org (organisation_id, end_date),
    CONSTRAINT fk_ep_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_ep_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE care_needs (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    person_id       BIGINT UNSIGNED NOT NULL,
    category        VARCHAR(100) NOT NULL,
    description     TEXT         NOT NULL,
    severity        ENUM('low','medium','high') NULL,
    review_date     DATE         NULL,
    ended_on        DATE         NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_need_uuid (uuid),
    KEY idx_need_person (person_id, ended_on),
    CONSTRAINT fk_need_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_need_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE person_contacts (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    person_id       BIGINT UNSIGNED NOT NULL,
    contact_type    ENUM('phone','email','address','next_of_kin','legal_guardian','social_worker','gp','other') NOT NULL,
    label           VARCHAR(100) NULL,
    value           VARCHAR(500) NOT NULL,
    is_primary      TINYINT(1)   NOT NULL DEFAULT 0,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_contact_uuid (uuid),
    KEY idx_contact_person (person_id),
    CONSTRAINT fk_contact_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_contact_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- A real foreign key to a real person: no copied names, no numbers that point at another database.
CREATE TABLE key_worker_assignments (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id     BIGINT UNSIGNED NOT NULL,
    supported_person_id BIGINT UNSIGNED NOT NULL,
    staff_person_id     BIGINT UNSIGNED NOT NULL,
    role_label          VARCHAR(100) NULL,
    valid_from          DATE         NOT NULL,
    valid_to            DATE         NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kw_uuid (uuid),
    KEY idx_kw_supported (supported_person_id, valid_to),
    KEY idx_kw_staff (staff_person_id, valid_to),
    CONSTRAINT fk_kw_org       FOREIGN KEY (organisation_id)     REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_kw_supported FOREIGN KEY (supported_person_id) REFERENCES persons (id)       ON DELETE CASCADE,
    CONSTRAINT fk_kw_staff     FOREIGN KEY (staff_person_id)     REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- Onboarding and offboarding checklists. Templates are per organisation; tasks are what a joiner or leaver actually creates.
CREATE TABLE checklist_templates (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NOT NULL,
    kind            ENUM('joiner','mover','leaver') NOT NULL,
    name            VARCHAR(150) NOT NULL,
    active          TINYINT(1)   NOT NULL DEFAULT 1,
    KEY idx_tpl_org (organisation_id, kind, active),
    CONSTRAINT fk_tpl_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE checklist_template_items (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    template_id     BIGINT UNSIGNED NOT NULL,
    title           VARCHAR(200) NOT NULL,
    description     VARCHAR(500) NULL,
    owner_role      ENUM('admin','manager','staff') NOT NULL DEFAULT 'manager',
    due_offset_days INT          NOT NULL DEFAULT 0,
    sort_order      INT          NOT NULL DEFAULT 0,
    KEY idx_tplitem_tpl (template_id, sort_order),
    CONSTRAINT fk_tplitem_tpl FOREIGN KEY (template_id) REFERENCES checklist_templates (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE tasks (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid                 CHAR(36)     NOT NULL,
    organisation_id      BIGINT UNSIGNED NOT NULL,
    person_id            BIGINT UNSIGNED NOT NULL,
    employment_id        BIGINT UNSIGNED NULL,
    kind                 ENUM('joiner','mover','leaver','reassign','manual') NOT NULL,
    title                VARCHAR(200) NOT NULL,
    description          VARCHAR(500) NULL,
    status               ENUM('open','done','skipped') NOT NULL DEFAULT 'open',
    due_date             DATE         NULL,
    owner_role           ENUM('admin','manager','staff') NOT NULL DEFAULT 'manager',
    completed_by_user_id BIGINT UNSIGNED NULL,
    completed_at         DATETIME     NULL,
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_task_uuid (uuid),
    KEY idx_task_org_status (organisation_id, status, due_date),
    KEY idx_task_person (person_id),
    CONSTRAINT fk_task_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_task_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE,
    CONSTRAINT fk_task_emp    FOREIGN KEY (employment_id)   REFERENCES employments (id)   ON DELETE SET NULL
) ENGINE=InnoDB;

-- Events. Written in the same transaction as the change; delivered later as signed webhooks (scripts/deliver-events.php).
-- Payloads carry identifiers and dates only: no names and no health information.
CREATE TABLE outbox_events (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    type            VARCHAR(80)  NOT NULL,
    subject_uuid    CHAR(36)     NULL,
    payload         LONGTEXT     NOT NULL,
    occurred_at     DATETIME(3)  NOT NULL,
    fanned_out_at   DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_event_uuid (uuid),
    KEY idx_event_org (organisation_id, id),
    CONSTRAINT fk_event_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE webhook_endpoints (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    url             VARCHAR(500) NOT NULL,
    secret          VARCHAR(100) NOT NULL,
    event_types     VARCHAR(500) NOT NULL DEFAULT '*',
    active          TINYINT(1)   NOT NULL DEFAULT 1,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_wh_uuid (uuid),
    KEY idx_wh_org (organisation_id, active),
    CONSTRAINT fk_wh_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE webhook_deliveries (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    outbox_event_id  BIGINT UNSIGNED NOT NULL,
    endpoint_id      BIGINT UNSIGNED NOT NULL,
    attempts         INT          NOT NULL DEFAULT 0,
    status           ENUM('pending','delivered','failed') NOT NULL DEFAULT 'pending',
    http_status      INT          NULL,
    error            VARCHAR(300) NULL,
    next_attempt_at  DATETIME     NULL,
    delivered_at     DATETIME     NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_delivery (outbox_event_id, endpoint_id),
    KEY idx_delivery_due (status, next_attempt_at),
    CONSTRAINT fk_del_event FOREIGN KEY (outbox_event_id) REFERENCES outbox_events (id)   ON DELETE CASCADE,
    CONSTRAINT fk_del_ep    FOREIGN KEY (endpoint_id)     REFERENCES webhook_endpoints (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Append-only record of who did what.
CREATE TABLE audit_log (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NOT NULL,
    actor_user_id   BIGINT UNSIGNED NULL,
    actor_label     VARCHAR(190) NULL,
    action          VARCHAR(80)  NOT NULL,
    entity_type     VARCHAR(40)  NOT NULL,
    entity_uuid     CHAR(36)     NULL,
    summary         VARCHAR(300) NOT NULL,
    detail          LONGTEXT     NULL,
    ip              VARCHAR(45)  NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_org (organisation_id, id),
    KEY idx_audit_entity (entity_type, entity_uuid),
    CONSTRAINT fk_audit_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- An organisation's own settings, one row per setting. Today: whether two-step sign-in is required (see Identity\SignInPolicy).
CREATE TABLE organisation_settings (
    organisation_id BIGINT UNSIGNED NOT NULL,
    setting_key     VARCHAR(60)  NOT NULL,
    setting_value   VARCHAR(200) NOT NULL,
    PRIMARY KEY (organisation_id, setting_key),
    CONSTRAINT fk_orgset_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Two-step sign-in: an authenticator app (time-based codes). The secret is kept encrypted; recovery codes are kept only as hashes and each works once.
CREATE TABLE user_security (
    user_id             BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    totp_secret_sealed  TEXT     NULL,
    totp_enabled_at     DATETIME NULL,
    totp_last_step      BIGINT   NULL,
    CONSTRAINT fk_usec_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE recovery_codes (
    id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id   BIGINT UNSIGNED NOT NULL,
    code_hash CHAR(64) NOT NULL,
    used_at   DATETIME NULL,
    KEY idx_rc_user (user_id),
    CONSTRAINT fk_rc_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email        VARCHAR(190) NOT NULL,
    ip           VARCHAR(45)  NOT NULL,
    attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_attempt (email, attempted_at),
    KEY idx_login_ip (ip, attempted_at)
) ENGINE=InnoDB;

-- Bearer tokens for the SCIM endpoint that an identity provider (for example Microsoft Entra) uses to push joiners and leavers.
CREATE TABLE scim_tokens (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NOT NULL,
    name            VARCHAR(100) NOT NULL,
    token_hash      CHAR(64)     NOT NULL,
    active          TINYINT(1)   NOT NULL DEFAULT 1,
    last_used_at    DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_scim_hash (token_hash),
    CONSTRAINT fk_scim_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Staff records: personal profile, employment details, self-service approvals, and the compliance records
-- (registrations, supervisions, appraisals, learning). Everything hangs off the one persons / employments rows.

-- Personal details that belong to the human, not to one job. One row per person.
-- ni_number and the bank columns hold encrypted text (see App\Core\Crypto), hence the width.
CREATE TABLE person_profiles (
    person_id               BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    organisation_id         BIGINT UNSIGNED NOT NULL,
    address_line1           VARCHAR(190) NULL,
    address_line2           VARCHAR(190) NULL,
    address_city            VARCHAR(100) NULL,
    address_county          VARCHAR(100) NULL,
    address_postcode        VARCHAR(12)  NULL,
    address_country         VARCHAR(100) NULL,
    emergency_contact_name  VARCHAR(150) NULL,
    emergency_contact_phone VARCHAR(40)  NULL,
    ni_number               VARCHAR(255) NULL,
    bank_sort_code          VARCHAR(255) NULL,
    bank_account_number     VARCHAR(255) NULL,
    bank_account_name       VARCHAR(255) NULL,
    photo_path              VARCHAR(190) NULL,
    signature_path          VARCHAR(190) NULL,
    signature_method        ENUM('draw','upload') NULL,
    signature_at            DATETIME     NULL,
    updated_at              DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_pp_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE,
    CONSTRAINT fk_pp_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Terms of one stint of employment (a rehire gets its own row). TUPE, working time, visas, apprenticeships, leave.
CREATE TABLE employment_details (
    employment_id              BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    organisation_id            BIGINT UNSIGNED NOT NULL,
    place_of_work              VARCHAR(190) NULL,
    external_job_description_url VARCHAR(500) NULL,
    external_job_description_ref VARCHAR(100) NULL,
    is_bank_staff              TINYINT(1)   NOT NULL DEFAULT 0,
    is_tupe                    TINYINT(1)   NOT NULL DEFAULT 0,
    tupe_transfer_date         DATE         NULL,
    tupe_previous_organisation VARCHAR(190) NULL,
    tupe_previous_employer_ref VARCHAR(100) NULL,
    tupe_contract_type         VARCHAR(40)  NULL,
    tupe_hours_per_week        DECIMAL(5,2) NULL,
    tupe_salary                DECIMAL(10,2) NULL,
    tupe_notes                 TEXT         NULL,
    wtd_agreed                 TINYINT(1)   NOT NULL DEFAULT 0,
    wtd_agreement_date         DATE         NULL,
    wtd_agreement_version      VARCHAR(50)  NULL,
    wtd_opt_out                TINYINT(1)   NOT NULL DEFAULT 0,
    wtd_opt_out_date           DATE         NULL,
    wtd_opt_out_expiry_date    DATE         NULL,
    wtd_notes                  TEXT         NULL,
    is_apprentice              TINYINT(1)   NOT NULL DEFAULT 0,
    apprenticeship_start_date  DATE         NULL,
    apprenticeship_end_date    DATE         NULL,
    apprenticeship_level       VARCHAR(50)  NULL,
    apprenticeship_provider    VARCHAR(190) NULL,
    has_visa                   TINYINT(1)   NOT NULL DEFAULT 0,
    visa_type                  VARCHAR(100) NULL,
    visa_number                VARCHAR(100) NULL,
    visa_issue_date            DATE         NULL,
    visa_expiry_date           DATE         NULL,
    visa_sponsor               VARCHAR(190) NULL,
    leave_year_start_date      DATE         NULL,
    leave_year_end_date        DATE         NULL,
    annual_leave_allocation    DECIMAL(5,2) NULL,
    annual_leave_used          DECIMAL(5,2) NOT NULL DEFAULT 0,
    annual_leave_carry_over    DECIMAL(5,2) NOT NULL DEFAULT 0,
    time_in_lieu_hours         DECIMAL(5,2) NOT NULL DEFAULT 0,
    time_in_lieu_used          DECIMAL(5,2) NOT NULL DEFAULT 0,
    lying_time_hours           DECIMAL(5,2) NOT NULL DEFAULT 0,
    lying_time_used            DECIMAL(5,2) NOT NULL DEFAULT 0,
    notes                      TEXT         NULL,
    updated_at                 DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_ed_visa (organisation_id, visa_expiry_date),
    CONSTRAINT fk_ed_emp FOREIGN KEY (employment_id)   REFERENCES employments (id)   ON DELETE CASCADE,
    CONSTRAINT fk_ed_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- A change a member of staff asked for on their own record, waiting for their line manager (or HR) to approve.
CREATE TABLE profile_changes (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid              CHAR(36)     NOT NULL,
    organisation_id   BIGINT UNSIGNED NOT NULL,
    person_id         BIGINT UNSIGNED NOT NULL,
    submitted_by_user_id BIGINT UNSIGNED NULL,
    field             VARCHAR(60)  NOT NULL,
    label             VARCHAR(100) NOT NULL,
    field_type        ENUM('text','date','file') NOT NULL DEFAULT 'text',
    current_value     TEXT         NULL,
    proposed_value    TEXT         NULL,
    status            ENUM('pending','approved','rejected','withdrawn') NOT NULL DEFAULT 'pending',
    reviewer_user_id  BIGINT UNSIGNED NULL,
    rejection_reason  VARCHAR(300) NULL,
    submitted_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at       DATETIME     NULL,
    seen_at           DATETIME     NULL,
    UNIQUE KEY uq_pc_uuid (uuid),
    KEY idx_pc_person (person_id, status),
    KEY idx_pc_org_status (organisation_id, status),
    CONSTRAINT fk_pc_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_pc_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE registrations (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    person_id          BIGINT UNSIGNED NOT NULL,
    registration_type  VARCHAR(100) NOT NULL,
    registration_body  VARCHAR(150) NULL,
    registration_number VARCHAR(100) NULL,
    issue_date         DATE         NULL,
    expiry_date        DATE         NOT NULL,
    is_required_for_role TINYINT(1) NOT NULL DEFAULT 1,
    notes              TEXT         NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reg_uuid (uuid),
    KEY idx_reg_person (person_id),
    KEY idx_reg_expiry (organisation_id, expiry_date),
    CONSTRAINT fk_reg_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_reg_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE supervisions (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    person_id          BIGINT UNSIGNED NOT NULL,
    supervision_date   DATE         NOT NULL,
    supervisor_person_id BIGINT UNSIGNED NULL,
    supervision_type   ENUM('individual','group','peer','other') NOT NULL DEFAULT 'individual',
    duration_minutes   SMALLINT UNSIGNED NULL,
    outcome            TEXT         NULL,
    next_due_date      DATE         NULL,
    notes              TEXT         NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sup_uuid (uuid),
    KEY idx_sup_person (person_id, supervision_date),
    KEY idx_sup_due (organisation_id, next_due_date),
    CONSTRAINT fk_sup_org    FOREIGN KEY (organisation_id)      REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_sup_person FOREIGN KEY (person_id)            REFERENCES persons (id)       ON DELETE CASCADE,
    CONSTRAINT fk_sup_by     FOREIGN KEY (supervisor_person_id) REFERENCES persons (id)       ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE appraisals (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    person_id          BIGINT UNSIGNED NOT NULL,
    appraisal_date     DATE         NOT NULL,
    appraiser_person_id BIGINT UNSIGNED NULL,
    appraisal_type     ENUM('annual','probationary','interim','return_to_work','other') NOT NULL DEFAULT 'annual',
    outcome            ENUM('pending','outstanding','exceeds_expectations','meets_expectations','requires_improvement','unsatisfactory','not_completed') NOT NULL DEFAULT 'pending',
    next_due_date      DATE         NULL,
    notes              TEXT         NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_apr_uuid (uuid),
    KEY idx_apr_person (person_id, appraisal_date),
    KEY idx_apr_due (organisation_id, next_due_date),
    CONSTRAINT fk_apr_org    FOREIGN KEY (organisation_id)       REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_apr_person FOREIGN KEY (person_id)             REFERENCES persons (id)       ON DELETE CASCADE,
    CONSTRAINT fk_apr_by     FOREIGN KEY (appraiser_person_id)   REFERENCES persons (id)       ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE learning_records (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    person_id          BIGINT UNSIGNED NOT NULL,
    record_type        VARCHAR(40)  NOT NULL DEFAULT 'training',
    title              VARCHAR(190) NOT NULL,
    provider           VARCHAR(190) NULL,
    qualification_level VARCHAR(100) NULL,
    completion_date    DATE         NULL,
    expiry_date        DATE         NULL,
    certificate_number VARCHAR(100) NULL,
    status             ENUM('completed','in_progress','pending','expired') NOT NULL DEFAULT 'completed',
    is_mandatory       TINYINT(1)   NOT NULL DEFAULT 0,
    notes              TEXT         NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_lr_uuid (uuid),
    KEY idx_lr_person (person_id),
    KEY idx_lr_expiry (organisation_id, expiry_date),
    CONSTRAINT fk_lr_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_lr_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;


-- An API key. Only a hash of the secret is kept; key_prefix is shown so people can tell keys apart.
CREATE TABLE api_keys (
    id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid                  CHAR(36)     NOT NULL,
    organisation_id       BIGINT UNSIGNED NOT NULL,
    name                  VARCHAR(100) NOT NULL,
    key_prefix            CHAR(12)     NOT NULL,
    key_hash              CHAR(64)     NOT NULL,
    scopes                VARCHAR(600) NOT NULL,
    allowed_ips           VARCHAR(500) NULL,
    rate_limit_per_minute SMALLINT UNSIGNED NOT NULL DEFAULT 120,
    expires_at            DATETIME     NULL,
    active                TINYINT(1)   NOT NULL DEFAULT 1,
    last_used_at          DATETIME     NULL,
    last_used_ip          VARCHAR(45)  NULL,
    created_by_user_id    BIGINT UNSIGNED NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at            DATETIME     NULL,
    UNIQUE KEY uq_apikey_uuid (uuid),
    UNIQUE KEY uq_apikey_prefix (key_prefix),
    KEY idx_apikey_org (organisation_id),
    CONSTRAINT fk_apikey_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Requests per key per minute, for rate limiting.
CREATE TABLE api_rate (
    key_id       BIGINT UNSIGNED NOT NULL,
    window_start INT UNSIGNED    NOT NULL,
    hits         INT UNSIGNED    NOT NULL DEFAULT 0,
    PRIMARY KEY (key_id, window_start),
    CONSTRAINT fk_apirate_key FOREIGN KEY (key_id) REFERENCES api_keys (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- The stored result of a POST that carried an Idempotency-Key, so a retry returns the same answer instead of doing it twice.
CREATE TABLE api_idempotency (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    key_id        BIGINT UNSIGNED NOT NULL,
    idem_key      VARCHAR(100) NOT NULL,
    request_hash  CHAR(64)     NOT NULL,
    status        SMALLINT UNSIGNED NULL,
    response_body MEDIUMTEXT   NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_idem (key_id, idem_key),
    KEY idx_idem_created (created_at),
    CONSTRAINT fk_idem_key FOREIGN KEY (key_id) REFERENCES api_keys (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE import_refs (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NOT NULL,
    entity          VARCHAR(30)  NOT NULL,
    source_ref      VARCHAR(120) NOT NULL,
    target_uuid     CHAR(36)     NOT NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_import_ref (organisation_id, entity, source_ref),
    KEY idx_import_target (target_uuid),
    CONSTRAINT fk_impref_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE import_runs (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    label           VARCHAR(200) NULL,
    mode            ENUM('dry_run','import') NOT NULL,
    status          ENUM('completed','rolled_back','failed') NOT NULL,
    skip_errors     TINYINT(1)   NOT NULL DEFAULT 0,
    summary         LONGTEXT     NULL,
    actor_label     VARCHAR(190) NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_import_uuid (uuid),
    KEY idx_import_org (organisation_id, id),
    CONSTRAINT fk_imprun_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE schema_migrations (
    version    VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;


-- Recruitment (see migrations/0006_recruitment.sql)
CREATE TABLE job_roles (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    title              VARCHAR(150) NOT NULL,
    code               VARCHAR(30)  NULL,
    description        TEXT         NULL,
    person_specification TEXT       NULL,
    reports_to_role_id BIGINT UNSIGNED NULL,
    default_team_id    BIGINT UNSIGNED NULL,
    contract_type      VARCHAR(30)  NOT NULL DEFAULT 'permanent',
    hours_per_week     DECIMAL(5,2) NULL,
    grade              VARCHAR(60)  NULL,
    active             TINYINT(1)   NOT NULL DEFAULT 1,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_jobrole_uuid (uuid),
    UNIQUE KEY uq_jobrole_code (organisation_id, code),
    KEY idx_jobrole_org (organisation_id, active, title),
    CONSTRAINT fk_jobrole_org  FOREIGN KEY (organisation_id)    REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_jobrole_rep  FOREIGN KEY (reports_to_role_id) REFERENCES job_roles (id)     ON DELETE SET NULL,
    CONSTRAINT fk_jobrole_team FOREIGN KEY (default_team_id)    REFERENCES teams (id)         ON DELETE SET NULL
) ENGINE=InnoDB;

-- What has to be done before someone can start in the role (references, right to work, PVG, registration...).
CREATE TABLE job_role_requirements (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    role_id     BIGINT UNSIGNED NOT NULL,
    title       VARCHAR(150) NOT NULL,
    description VARCHAR(500) NULL,
    is_required TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order  INT          NOT NULL DEFAULT 0,
    KEY idx_jobreq_role (role_id, sort_order),
    CONSTRAINT fk_jobreq_role FOREIGN KEY (role_id) REFERENCES job_roles (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE vacancies (
    id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid                   CHAR(36)     NOT NULL,
    organisation_id        BIGINT UNSIGNED NOT NULL,
    reference              VARCHAR(30)  NOT NULL,
    role_id                BIGINT UNSIGNED NOT NULL,
    title                  VARCHAR(150) NOT NULL,
    team_id                BIGINT UNSIGNED NULL,
    line_manager_person_id BIGINT UNSIGNED NULL,
    posts                  INT          NOT NULL DEFAULT 1,
    contract_type          VARCHAR(30)  NOT NULL DEFAULT 'permanent',
    hours_per_week         DECIMAL(5,2) NULL,
    status                 ENUM('draft','open','filled','closed') NOT NULL DEFAULT 'draft',
    opened_on              DATE         NULL,
    closing_date           DATE         NULL,
    advertise              TINYINT(1)   NOT NULL DEFAULT 0,
    public_summary         TEXT         NULL,
    salary_text            VARCHAR(100) NULL,
    location_text          VARCHAR(150) NULL,
    closed_on              DATE         NULL,
    notes                  TEXT         NULL,
    created_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_vacancy_uuid (uuid),
    UNIQUE KEY uq_vacancy_ref (organisation_id, reference),
    KEY idx_vacancy_status (organisation_id, status),
    CONSTRAINT fk_vac_org  FOREIGN KEY (organisation_id)        REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_vac_role FOREIGN KEY (role_id)                REFERENCES job_roles (id)     ON DELETE RESTRICT,
    CONSTRAINT fk_vac_team FOREIGN KEY (team_id)                REFERENCES teams (id)         ON DELETE SET NULL,
    CONSTRAINT fk_vac_mgr  FOREIGN KEY (line_manager_person_id) REFERENCES persons (id)       ON DELETE SET NULL
) ENGINE=InnoDB;

-- A candidate's application. The details are the candidate's own until they are hired, when they become a person.
CREATE TABLE applications (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid                CHAR(36)     NOT NULL,
    organisation_id     BIGINT UNSIGNED NOT NULL,
    vacancy_id          BIGINT UNSIGNED NOT NULL,
    first_name          VARCHAR(100) NOT NULL,
    last_name           VARCHAR(100) NOT NULL,
    email               VARCHAR(190) NULL,
    phone               VARCHAR(40)  NULL,
    date_of_birth       DATE         NULL,
    source              VARCHAR(100) NULL,
    stage               ENUM('applied','shortlisted','interview','offer','hired','rejected','withdrawn') NOT NULL DEFAULT 'applied',
    stage_changed_on    DATE         NOT NULL,
    interview_date      DATE         NULL,
    interview_notes     TEXT         NULL,
    offer_date          DATE         NULL,
    offer_accepted_on   DATE         NULL,
    proposed_start_date DATE         NULL,
    reason              VARCHAR(500) NULL,
    notes               TEXT         NULL,
    person_id           BIGINT UNSIGNED NULL,
    employment_id       BIGINT UNSIGNED NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_application_uuid (uuid),
    KEY idx_application_vac (vacancy_id, stage),
    CONSTRAINT fk_app_org  FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_app_vac  FOREIGN KEY (vacancy_id)      REFERENCES vacancies (id)     ON DELETE CASCADE,
    CONSTRAINT fk_app_per  FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE SET NULL
) ENGINE=InnoDB;

-- The role's requirements, copied to each application so they can be ticked off for that candidate.
CREATE TABLE application_checks (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid           CHAR(36)     NOT NULL,
    application_id BIGINT UNSIGNED NOT NULL,
    title          VARCHAR(150) NOT NULL,
    description    VARCHAR(500) NULL,
    is_required    TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order     INT          NOT NULL DEFAULT 0,
    done_on        DATE         NULL,
    notes          VARCHAR(500) NULL,
    UNIQUE KEY uq_appcheck_uuid (uuid),
    KEY idx_appcheck_app (application_id, sort_order),
    CONSTRAINT fk_appcheck_app FOREIGN KEY (application_id) REFERENCES applications (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Referrals (see migrations/0007_referrals.sql)
CREATE TABLE referrals (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36)     NOT NULL,
    organisation_id BIGINT UNSIGNED NOT NULL,
    reference       VARCHAR(30)  NOT NULL,
    received_on     DATE         NOT NULL,
    source          ENUM('council','nhs','family','self','provider','other') NOT NULL,
    referrer        VARCHAR(200) NULL,
    person_name     VARCHAR(150) NOT NULL,
    date_of_birth   DATE         NULL,
    nhs_number      VARCHAR(10)  NULL,
    reason          VARCHAR(600) NOT NULL,
    needs_summary   VARCHAR(1000) NULL,
    risks           VARCHAR(600) NULL,
    what_matters    VARCHAR(600) NULL,
    plan_types      VARCHAR(120) NOT NULL DEFAULT '',
    wanted_from     DATE         NULL,
    status          ENUM('received','assessing','accepted','declined','withdrawn') NOT NULL DEFAULT 'received',
    decided_at      DATETIME     NULL,
    decision_reason VARCHAR(400) NULL,
    person_id       BIGINT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_referral_uuid (uuid),
    UNIQUE KEY uq_referral_ref (organisation_id, reference),
    KEY idx_referral_org (organisation_id, status, received_on),
    KEY idx_referral_person (person_id),
    CONSTRAINT fk_referral_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_referral_per FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE SET NULL
) ENGINE=InnoDB;

-- The specialist skills the support will need. Free text, so each product can match them to its own skill list.
CREATE TABLE referral_skills (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    referral_id BIGINT UNSIGNED NOT NULL,
    skill       VARCHAR(150) NOT NULL,
    sort_order  INT          NOT NULL DEFAULT 0,
    UNIQUE KEY uq_refskill (referral_id, skill),
    CONSTRAINT fk_refskill_ref FOREIGN KEY (referral_id) REFERENCES referrals (id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- Care Core as an OpenID Connect provider: the other products sign people in through it (docs: service-directory/docs/app-suite/single-sign-in-design.md).
-- A product is registered as a client. Its secret is stored as a hash. Codes are stored as hashes, last 60 seconds and work once.
CREATE TABLE sso_clients (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NOT NULL,
    client_id       VARCHAR(60)  NOT NULL,
    name            VARCHAR(100) NOT NULL,
    secret_hash     CHAR(64)     NOT NULL,
    redirect_uris   TEXT         NOT NULL,
    active          TINYINT(1)   NOT NULL DEFAULT 1,
    last_used_at    DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sso_client (client_id),
    CONSTRAINT fk_sso_client_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE sso_codes (
    code_hash       CHAR(64)     NOT NULL PRIMARY KEY,
    client_id       BIGINT UNSIGNED NOT NULL,
    user_id         BIGINT UNSIGNED NOT NULL,
    redirect_uri    VARCHAR(500) NOT NULL,
    nonce           VARCHAR(200) NULL,
    code_challenge  VARCHAR(100) NOT NULL,
    auth_time       INT UNSIGNED NOT NULL,
    amr             VARCHAR(40)  NOT NULL,
    expires_at      DATETIME     NOT NULL,
    used_at         DATETIME     NULL,
    KEY idx_sso_code_exp (expires_at),
    CONSTRAINT fk_sso_code_client FOREIGN KEY (client_id) REFERENCES sso_clients (id) ON DELETE CASCADE,
    CONSTRAINT fk_sso_code_user   FOREIGN KEY (user_id)   REFERENCES users (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- Signing keys (RS256). The private half is encrypted with the application key. The newest active key signs; older ones stay published until retired.
CREATE TABLE sso_keys (
    kid         CHAR(16)   NOT NULL PRIMARY KEY,
    private_enc TEXT       NOT NULL,
    public_pem  TEXT       NOT NULL,
    active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- "My work": the products Care Core asks for what is waiting for a person (migration 0012).
CREATE TABLE work_sources (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NOT NULL,
    name            VARCHAR(100) NOT NULL,
    base_url        VARCHAR(300) NOT NULL,
    key_sealed      TEXT         NOT NULL,
    active          TINYINT(1)   NOT NULL DEFAULT 1,
    last_ok_at      DATETIME     NULL,
    last_error      VARCHAR(200) NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_work_org (organisation_id, active),
    CONSTRAINT fk_work_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Interviews booked with candidates (see migration 0013).
CREATE TABLE interviews (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    application_id     BIGINT UNSIGNED NOT NULL,
    starts_at          DATETIME     NOT NULL,
    duration_minutes   SMALLINT UNSIGNED NOT NULL DEFAULT 45,
    location           VARCHAR(200) NOT NULL,
    panel              VARCHAR(300) NULL,
    instructions       VARCHAR(1000) NULL,
    status             ENUM('scheduled','completed','cancelled','no_show') NOT NULL DEFAULT 'scheduled',
    candidate_response ENUM('none','confirmed','cannot_attend') NOT NULL DEFAULT 'none',
    response_note      VARCHAR(500) NULL,
    responded_at       DATETIME     NULL,
    public_token       CHAR(32)     NOT NULL,
    created_by_user_id BIGINT UNSIGNED NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_interview_uuid (uuid),
    UNIQUE KEY uq_interview_token (public_token),
    KEY idx_interview_app (application_id, starts_at),
    KEY idx_interview_org (organisation_id, status, starts_at),
    CONSTRAINT fk_int_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_int_app FOREIGN KEY (application_id)  REFERENCES applications (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Leave and absence (see migration 0014).
CREATE TABLE leave_allowances (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NOT NULL,
    person_id       BIGINT UNSIGNED NOT NULL,
    year_start      DATE         NOT NULL,
    days            DECIMAL(5,1) NOT NULL,
    note            VARCHAR(200) NULL,
    UNIQUE KEY uq_allow (person_id, year_start),
    KEY idx_allow_org (organisation_id, year_start),
    CONSTRAINT fk_allow_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_allow_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE absences (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    person_id          BIGINT UNSIGNED NOT NULL,
    kind               ENUM('annual','sickness','other_paid','unpaid') NOT NULL,
    starts_on          DATE         NOT NULL,
    ends_on            DATE         NULL,
    start_half         TINYINT(1)   NOT NULL DEFAULT 0,
    end_half           TINYINT(1)   NOT NULL DEFAULT 0,
    days               DECIMAL(5,1) NULL,
    status             ENUM('requested','approved','declined','cancelled') NOT NULL DEFAULT 'requested',
    reason             VARCHAR(500) NULL,
    decision_note      VARCHAR(500) NULL,
    decided_by_user_id BIGINT UNSIGNED NULL,
    decided_at         DATETIME     NULL,
    requested_by_user_id BIGINT UNSIGNED NULL,
    rtw_done_on        DATE         NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_absence_uuid (uuid),
    KEY idx_absence_person (person_id, starts_on),
    KEY idx_absence_org (organisation_id, status, starts_on),
    CONSTRAINT fk_abs_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_abs_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- Swapping approved annual leave between two colleagues. Each keeps the number of days they were allowed; only the dates change places.
-- The colleague agrees first, then a manager (never either of them) decides. Nothing is deleted.
CREATE TABLE leave_swaps (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    from_absence_id    BIGINT UNSIGNED NOT NULL,
    to_absence_id      BIGINT UNSIGNED NOT NULL,
    from_person_id     BIGINT UNSIGNED NOT NULL,
    to_person_id       BIGINT UNSIGNED NOT NULL,
    status             ENUM('requested','accepted','declined','approved','refused','cancelled') NOT NULL DEFAULT 'requested',
    note               VARCHAR(300) NULL,
    decision_note      VARCHAR(500) NULL,
    decided_by_user_id BIGINT UNSIGNED NULL,
    decided_at         DATETIME     NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_leave_swap_uuid (uuid),
    KEY idx_leave_swap_org (organisation_id, status),
    KEY idx_leave_swap_from (from_person_id), KEY idx_leave_swap_to (to_person_id),
    CONSTRAINT fk_lsw_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_lsw_fa  FOREIGN KEY (from_absence_id) REFERENCES absences (id) ON DELETE CASCADE,
    CONSTRAINT fk_lsw_ta  FOREIGN KEY (to_absence_id)   REFERENCES absences (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Staff documents (see migration 0015).
CREATE TABLE staff_documents (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid               CHAR(36)     NOT NULL,
    organisation_id    BIGINT UNSIGNED NOT NULL,
    person_id          BIGINT UNSIGNED NOT NULL,
    title              VARCHAR(150) NOT NULL,
    category           ENUM('contract','identity','right_to_work','qualification','reference','training','other') NOT NULL DEFAULT 'other',
    file_path          VARCHAR(200) NOT NULL,
    original_name      VARCHAR(200) NOT NULL,
    mime               VARCHAR(100) NOT NULL,
    size_bytes         INT UNSIGNED NOT NULL,
    expires_on         DATE         NULL,
    shared_with_person TINYINT(1)   NOT NULL DEFAULT 0,
    notes              VARCHAR(500) NULL,
    added_by_user_id   BIGINT UNSIGNED NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_doc_uuid (uuid),
    KEY idx_doc_person (person_id, created_at),
    KEY idx_doc_expiry (organisation_id, expires_on),
    CONSTRAINT fk_doc_org    FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE,
    CONSTRAINT fk_doc_person FOREIGN KEY (person_id)       REFERENCES persons (id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- Outgoing email and forgotten passwords (see migration 0017).
CREATE TABLE email_log (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    organisation_id BIGINT UNSIGNED NULL,
    kind            VARCHAR(40)  NOT NULL,
    recipient       VARCHAR(190) NOT NULL,
    subject         VARCHAR(200) NOT NULL,
    ok              TINYINT(1)   NOT NULL,
    error           VARCHAR(300) NULL,
    sent_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_email_log_org (organisation_id, id),
    CONSTRAINT fk_email_log_org FOREIGN KEY (organisation_id) REFERENCES organisations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- One row per request, whether or not a link was sent (the count is the limit on asking). The link itself is never stored, only its hash.
CREATE TABLE password_resets (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     BIGINT UNSIGNED NULL,
    email       VARCHAR(190) NOT NULL,
    ip          VARCHAR(45)  NOT NULL,
    token_hash  CHAR(64)     NULL,
    expires_at  DATETIME     NULL,
    used_at     DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_pwreset_token (token_hash),
    KEY idx_pwreset_email (email, created_at),
    KEY idx_pwreset_ip (ip, created_at),
    CONSTRAINT fk_pwreset_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;
