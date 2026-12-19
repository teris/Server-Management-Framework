-- webui_settings keys: language:USERNAME and schema_signature.
CREATE TABLE IF NOT EXISTS webui_settings (
    setting_key VARCHAR(190) NOT NULL PRIMARY KEY,
    setting_value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_activity (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    actor VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    action VARCHAR(64) NOT NULL,
    target VARCHAR(255) NOT NULL,
    status VARCHAR(24) NOT NULL,
    created_at VARCHAR(32) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_history (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    owner VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    method VARCHAR(8) NOT NULL,
    endpoint VARCHAR(255) NOT NULL,
    status_code INTEGER NOT NULL,
    duration_ms DOUBLE PRECISION NOT NULL,
    created_at BIGINT NOT NULL,
    KEY webui_history_owner_time (owner, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
CREATE TABLE IF NOT EXISTS webui_history_snapshots (
    id VARCHAR(32) NOT NULL,
    owner VARCHAR(128) NOT NULL,
    body_text TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    FOREIGN KEY (id) REFERENCES webui_history (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
CREATE TABLE IF NOT EXISTS webui_metrics (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    provider VARCHAR(32) NOT NULL,
    metric VARCHAR(64) NOT NULL,
    sampled_at BIGINT NOT NULL,
    metric_value DOUBLE PRECISION NOT NULL,
    KEY webui_metrics_provider_time (provider, sampled_at),
    KEY webui_metrics_provider_metric_time (provider, metric, sampled_at),
    KEY webui_metrics_time (sampled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Upgrade existing version-1 tables: case-sensitive usernames remain isolated.
ALTER TABLE webui_settings CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;
ALTER TABLE webui_activity CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;

-- Analytics: tenant-scoped sources, personal layouts and private exports.
CREATE TABLE IF NOT EXISTS webui_analytics_tenants (
    id VARCHAR(64) NOT NULL,
    name VARCHAR(120) NOT NULL,
    enabled INTEGER NOT NULL,
    revision INTEGER NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_analytics_memberships (
    tenant_id VARCHAR(64) NOT NULL,
    username VARCHAR(128) NOT NULL,
    role VARCHAR(24) NOT NULL,
    revision INTEGER NOT NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (tenant_id, username),
    FOREIGN KEY (tenant_id) REFERENCES webui_analytics_tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_analytics_sources (
    tenant_id VARCHAR(64) NOT NULL,
    id VARCHAR(64) NOT NULL,
    name VARCHAR(120) NOT NULL,
    system_type VARCHAR(64) NOT NULL,
    provider_id VARCHAR(32) NOT NULL,
    enabled INTEGER NOT NULL,
    revision INTEGER NOT NULL,
    config_json TEXT NOT NULL,
    validation_json TEXT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (tenant_id, id),
    FOREIGN KEY (tenant_id) REFERENCES webui_analytics_tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_analytics_dashboards (
    tenant_id VARCHAR(64) NOT NULL,
    source_id VARCHAR(64) NOT NULL,
    username VARCHAR(128) NOT NULL,
    revision INTEGER NOT NULL,
    layout_json TEXT NOT NULL,
    filters_json TEXT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (tenant_id, source_id, username),
    FOREIGN KEY (tenant_id, source_id) REFERENCES webui_analytics_sources (tenant_id, id) ON DELETE CASCADE,
    FOREIGN KEY (tenant_id, username) REFERENCES webui_analytics_memberships (tenant_id, username) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_analytics_exports (
    id VARCHAR(32) NOT NULL,
    tenant_id VARCHAR(64) NOT NULL,
    source_id VARCHAR(64) NOT NULL,
    username VARCHAR(128) NOT NULL,
    source_revision INTEGER NOT NULL,
    widget_id VARCHAR(64) NOT NULL,
    state VARCHAR(24) NOT NULL,
    request_json TEXT NOT NULL,
    cursor_json TEXT NOT NULL,
    file_ref VARCHAR(64) NOT NULL,
    rows_written BIGINT NOT NULL,
    created_at BIGINT NOT NULL,
    expires_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_analytics_exports_queue (state, created_at),
    KEY webui_analytics_exports_owner (tenant_id, username, expires_at),
    FOREIGN KEY (tenant_id, source_id) REFERENCES webui_analytics_sources (tenant_id, id) ON DELETE CASCADE,
    FOREIGN KEY (tenant_id, username) REFERENCES webui_analytics_memberships (tenant_id, username) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;


-- Private host-execution ownership. Authentication never enters SQL.
CREATE TABLE IF NOT EXISTS webui_host_jobs (
    id VARCHAR(32) NOT NULL,
    owner VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    node VARCHAR(64) NOT NULL,
    script_slug VARCHAR(150) NOT NULL,
    script_name VARCHAR(200) NOT NULL,
    mode VARCHAR(16) NOT NULL,
    script_sha256 VARCHAR(64) NOT NULL,
    job_ref VARCHAR(32) NOT NULL,
    state VARCHAR(24) NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    expires_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_host_jobs_owner (owner, created_at),
    KEY webui_host_jobs_state (state, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Local session metadata - no cookie IDs or authentication tokens.
CREATE TABLE IF NOT EXISTS webui_sessions (
    id VARCHAR(32) NOT NULL,
    username VARCHAR(128) NOT NULL,
    credential_digest VARCHAR(64) NOT NULL,
    browser VARCHAR(24) NOT NULL,
    platform VARCHAR(24) NOT NULL,
    address VARCHAR(45) NOT NULL,
    created_at BIGINT NOT NULL,
    last_seen BIGINT NOT NULL,
    revoked_at BIGINT NULL,
    PRIMARY KEY (id),
    KEY webui_sessions_owner_time (username, last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Explicit, owned cross-provider workflows. No provider credentials are stored.
CREATE TABLE IF NOT EXISTS webui_playbook_runs (
    id VARCHAR(32) NOT NULL,
    owner VARCHAR(128) NOT NULL,
    template VARCHAR(64) NOT NULL,
    state VARCHAR(24) NOT NULL,
    step BIGINT NOT NULL,
    revision BIGINT NOT NULL,
    config_revision VARCHAR(64) NOT NULL,
    plan_json TEXT NOT NULL,
    results_json TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    expires_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_playbook_owner (owner, created_at),
    KEY webui_playbook_expiry (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Public resource parameters for a fresh, reviewed community retry.
CREATE TABLE IF NOT EXISTS webui_host_job_plans (
    job_id VARCHAR(32) NOT NULL,
    plan_json TEXT NOT NULL,
    PRIMARY KEY (job_id),
    FOREIGN KEY (job_id) REFERENCES webui_host_jobs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Owner-scoped Raw API request bookmarks (name, provider, method, path, visibility - never headers or secrets).
CREATE TABLE IF NOT EXISTS webui_raw_collections (
    id VARCHAR(32) NOT NULL,
    owner VARCHAR(128) NOT NULL,
    name VARCHAR(160) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    method VARCHAR(8) NOT NULL,
    path VARCHAR(255) NOT NULL,
    visibility VARCHAR(16) NOT NULL DEFAULT 'private',
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_raw_collections_owner (owner, created_at),
    KEY webui_raw_collections_visibility (visibility, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Owner-scoped navigation favorites.
CREATE TABLE IF NOT EXISTS webui_favorites (
    id VARCHAR(32) NOT NULL,
    owner VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    label VARCHAR(255) NOT NULL,
    url VARCHAR(512) NOT NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Provider action audit trail.
CREATE TABLE IF NOT EXISTS webui_audit (
    id VARCHAR(32) NOT NULL,
    actor VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    action VARCHAR(64) NOT NULL,
    target VARCHAR(255) NOT NULL,
    status VARCHAR(24) NOT NULL,
    detail_json TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_audit_actor (actor, created_at),
    KEY webui_audit_provider (provider, created_at),
    KEY webui_audit_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Async background job tracking.
CREATE TABLE IF NOT EXISTS webui_async_jobs (
    id VARCHAR(32) NOT NULL,
    owner VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    action VARCHAR(64) NOT NULL,
    target VARCHAR(255) NOT NULL,
    state VARCHAR(24) NOT NULL,
    detail_json TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    finished_at BIGINT NULL,
    PRIMARY KEY (id),
    KEY webui_async_jobs_owner (owner, created_at),
    KEY webui_async_jobs_state (state, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Personal/device API tokens (hash only, plaintext shown once at creation).
CREATE TABLE IF NOT EXISTS webui_api_tokens (
    id VARCHAR(32) NOT NULL,
    username VARCHAR(128) NOT NULL,
    name VARCHAR(160) NOT NULL,
    token_prefix VARCHAR(16) NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    scopes_json TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    last_used_at BIGINT NULL,
    revoked_at BIGINT NULL,
    expires_at BIGINT NULL,
    bound_ip VARCHAR(45) NULL,
    PRIMARY KEY (id),
    KEY webui_api_tokens_owner (username, created_at),
    KEY webui_api_tokens_prefix (token_prefix),
    KEY webui_api_tokens_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Framework Next N3: event log (redacted payloads only).
CREATE TABLE IF NOT EXISTS webui_events (
    id VARCHAR(32) NOT NULL,
    type VARCHAR(96) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    actor VARCHAR(128) NOT NULL,
    target VARCHAR(255) NOT NULL,
    payload_json TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_events_created (created_at),
    KEY webui_events_type (type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_outbox (
    id VARCHAR(32) NOT NULL,
    event_id VARCHAR(32) NOT NULL,
    endpoint_id VARCHAR(32) NOT NULL,
    state VARCHAR(24) NOT NULL,
    attempts INT NOT NULL,
    next_attempt_at BIGINT NOT NULL,
    last_error VARCHAR(255) NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_outbox_state (state, next_attempt_at),
    KEY webui_outbox_event (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_webhook_endpoints (
    id VARCHAR(32) NOT NULL,
    name VARCHAR(160) NOT NULL,
    url VARCHAR(512) NOT NULL,
    secret_value TEXT NOT NULL,
    secret_prefix VARCHAR(16) NOT NULL,
    event_filter_json TEXT NOT NULL,
    enabled TINYINT NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    last_delivery_at BIGINT NULL,
    last_status VARCHAR(24) NULL,
    PRIMARY KEY (id),
    KEY webui_webhook_endpoints_enabled (enabled, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- Framework Next N10: in-app notification inbox (redacted bodies only).
CREATE TABLE IF NOT EXISTS webui_notifications (
    id VARCHAR(32) NOT NULL,
    audience VARCHAR(128) NOT NULL,
    type VARCHAR(96) NOT NULL,
    severity VARCHAR(16) NOT NULL,
    title_key VARCHAR(128) NOT NULL,
    body_json TEXT NOT NULL,
    link VARCHAR(512) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    source_event_id VARCHAR(32) NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_notifications_created (created_at),
    KEY webui_notifications_audience (audience, created_at),
    KEY webui_notifications_type (type, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_notification_reads (
    notification_id VARCHAR(32) NOT NULL,
    username VARCHAR(128) NOT NULL,
    read_at BIGINT NOT NULL,
    PRIMARY KEY (notification_id, username),
    KEY webui_notification_reads_user (username, read_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- CS1 Connection Sync: registered client device public keys (X25519 sealed-box).
CREATE TABLE IF NOT EXISTS webui_sync_devices (
    device_id VARCHAR(64) NOT NULL,
    username VARCHAR(128) NOT NULL,
    platform VARCHAR(32) NOT NULL,
    public_key VARCHAR(128) NOT NULL,
    algorithm VARCHAR(64) NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (device_id),
    KEY webui_sync_devices_owner (username, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- B2 Mobile push devices + outbox (FCM token never logged in full).
CREATE TABLE IF NOT EXISTS webui_devices (
    id VARCHAR(32) NOT NULL,
    username VARCHAR(128) NOT NULL,
    platform VARCHAR(32) NOT NULL,
    push_token TEXT NOT NULL,
    push_enabled TINYINT NOT NULL DEFAULT 1,
    label VARCHAR(160) NOT NULL DEFAULT '',
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    last_seen_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_devices_owner (username, updated_at),
    KEY webui_devices_push (push_enabled, platform)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_push_outbox (
    id VARCHAR(32) NOT NULL,
    device_id VARCHAR(32) NOT NULL,
    username VARCHAR(128) NOT NULL,
    notification_id VARCHAR(32) NOT NULL DEFAULT '',
    title_key VARCHAR(128) NOT NULL,
    body_json TEXT NOT NULL,
    severity VARCHAR(16) NOT NULL DEFAULT 'info',
    state VARCHAR(24) NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    next_attempt_at BIGINT NOT NULL,
    last_error VARCHAR(255) NOT NULL DEFAULT '',
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_push_outbox_due (state, next_attempt_at),
    KEY webui_push_outbox_user (username, created_at),
    KEY webui_push_outbox_device (device_id, state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_status_settings (
    setting_key VARCHAR(64) NOT NULL,
    setting_value TEXT NOT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_status_components (
    id VARCHAR(32) NOT NULL,
    component_key VARCHAR(64) NOT NULL,
    label VARCHAR(160) NOT NULL,
    source_type VARCHAR(24) NOT NULL,
    source_ref VARCHAR(128) NOT NULL DEFAULT '',
    enabled TINYINT NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    last_status VARCHAR(24) NOT NULL DEFAULT 'unknown',
    last_heartbeat_at BIGINT NULL,
    heartbeat_token_hash VARCHAR(64) NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY webui_status_components_key (component_key),
    KEY webui_status_components_enabled (enabled, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_status_incidents (
    id VARCHAR(32) NOT NULL,
    component_id VARCHAR(32) NULL,
    severity VARCHAR(16) NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    state VARCHAR(16) NOT NULL,
    started_at BIGINT NOT NULL,
    resolved_at BIGINT NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_status_incidents_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_ticket_customers (
    id VARCHAR(32) NOT NULL,
    email VARCHAR(254) NOT NULL,
    display_name VARCHAR(160) NOT NULL DEFAULT '',
    external_ref VARCHAR(128) NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_ticket_customers_email (email),
    KEY webui_ticket_customers_external_ref (external_ref)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_tickets (
    id VARCHAR(32) NOT NULL,
    number VARCHAR(24) NOT NULL,
    customer_id VARCHAR(32) NULL,
    requester_user VARCHAR(128) NOT NULL DEFAULT '',
    subject VARCHAR(200) NOT NULL,
    status VARCHAR(24) NOT NULL,
    priority VARCHAR(16) NOT NULL,
    category VARCHAR(64) NOT NULL DEFAULT '',
    assignee VARCHAR(128) NOT NULL DEFAULT '',
    provider_runtime_key VARCHAR(128) NULL,
    access_token_hash VARCHAR(64) NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY webui_tickets_number (number),
    KEY webui_tickets_status_updated (status, updated_at),
    KEY webui_tickets_assignee_status (assignee, status),
    KEY webui_tickets_customer (customer_id),
    KEY webui_tickets_requester (requester_user)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS webui_ticket_messages (
    id VARCHAR(32) NOT NULL,
    ticket_id VARCHAR(32) NOT NULL,
    author_type VARCHAR(16) NOT NULL,
    author_id VARCHAR(128) NOT NULL DEFAULT '',
    body TEXT NOT NULL,
    is_internal TINYINT NOT NULL DEFAULT 0,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_ticket_messages_ticket (ticket_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

-- F7 Dual approval (schema 18)
CREATE TABLE IF NOT EXISTS webui_approvals (
    id VARCHAR(32) NOT NULL,
    kind VARCHAR(32) NOT NULL,
    requester VARCHAR(128) NOT NULL,
    approver VARCHAR(128) NULL,
    payload_json TEXT NOT NULL,
    status VARCHAR(24) NOT NULL,
    summary VARCHAR(280) NOT NULL DEFAULT '',
    created_at BIGINT NOT NULL,
    decided_at BIGINT NULL,
    expires_at BIGINT NOT NULL,
    PRIMARY KEY (id),
    KEY webui_approvals_status_kind (status, kind, created_at),
    KEY webui_approvals_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
