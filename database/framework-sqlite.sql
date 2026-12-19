-- webui_settings keys: language:USERNAME and schema_signature.
CREATE TABLE IF NOT EXISTS webui_settings (
    setting_key VARCHAR(190) NOT NULL PRIMARY KEY,
    setting_value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS webui_activity (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    actor VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    action VARCHAR(64) NOT NULL,
    target VARCHAR(255) NOT NULL,
    status VARCHAR(24) NOT NULL,
    created_at VARCHAR(32) NOT NULL
);

CREATE TABLE IF NOT EXISTS webui_history (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    owner VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    method VARCHAR(8) NOT NULL,
    endpoint VARCHAR(255) NOT NULL,
    status_code INTEGER NOT NULL,
    duration_ms DOUBLE PRECISION NOT NULL,
    created_at BIGINT NOT NULL
);
-- Redacted truncated response bodies for workbench diff (never secrets/headers).
CREATE TABLE IF NOT EXISTS webui_history_snapshots (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    owner VARCHAR(128) NOT NULL,
    body_text TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    FOREIGN KEY (id) REFERENCES webui_history (id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS webui_metrics (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    provider VARCHAR(32) NOT NULL,
    metric VARCHAR(64) NOT NULL,
    sampled_at BIGINT NOT NULL,
    metric_value DOUBLE PRECISION NOT NULL
);

CREATE INDEX IF NOT EXISTS webui_history_owner_time ON webui_history (owner, created_at);
CREATE INDEX IF NOT EXISTS webui_metrics_provider_time ON webui_metrics (provider, sampled_at);
CREATE INDEX IF NOT EXISTS webui_metrics_provider_metric_time ON webui_metrics (provider, metric, sampled_at);
CREATE INDEX IF NOT EXISTS webui_metrics_time ON webui_metrics (sampled_at);

-- Analytics: tenant-scoped sources, personal layouts and private exports.
CREATE TABLE IF NOT EXISTS webui_analytics_tenants (
    id VARCHAR(64) NOT NULL,
    name VARCHAR(120) NOT NULL,
    enabled INTEGER NOT NULL,
    revision INTEGER NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    PRIMARY KEY (id)
);

CREATE TABLE IF NOT EXISTS webui_analytics_memberships (
    tenant_id VARCHAR(64) NOT NULL,
    username VARCHAR(128) NOT NULL,
    role VARCHAR(24) NOT NULL,
    revision INTEGER NOT NULL,
    created_at BIGINT NOT NULL,
    PRIMARY KEY (tenant_id, username),
    FOREIGN KEY (tenant_id) REFERENCES webui_analytics_tenants (id) ON DELETE CASCADE
);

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
);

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
);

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
    FOREIGN KEY (tenant_id, source_id) REFERENCES webui_analytics_sources (tenant_id, id) ON DELETE CASCADE,
    FOREIGN KEY (tenant_id, username) REFERENCES webui_analytics_memberships (tenant_id, username) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS webui_analytics_exports_queue ON webui_analytics_exports (state, created_at);
CREATE INDEX IF NOT EXISTS webui_analytics_exports_owner ON webui_analytics_exports (tenant_id, username, expires_at);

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
    PRIMARY KEY (id)
);
CREATE INDEX IF NOT EXISTS webui_host_jobs_owner ON webui_host_jobs (owner, created_at);
CREATE INDEX IF NOT EXISTS webui_host_jobs_state ON webui_host_jobs (state, expires_at);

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
    PRIMARY KEY (id)
);
CREATE INDEX IF NOT EXISTS webui_sessions_owner_time ON webui_sessions (username, last_seen);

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
    PRIMARY KEY (id)
);
CREATE INDEX IF NOT EXISTS webui_playbook_owner ON webui_playbook_runs (owner, created_at);
CREATE INDEX IF NOT EXISTS webui_playbook_expiry ON webui_playbook_runs (expires_at);

-- Public resource parameters for a fresh, reviewed community retry.
CREATE TABLE IF NOT EXISTS webui_host_job_plans (
    job_id VARCHAR(32) NOT NULL,
    plan_json TEXT NOT NULL,
    PRIMARY KEY (job_id),
    FOREIGN KEY (job_id) REFERENCES webui_host_jobs (id) ON DELETE CASCADE
);

-- Owner-scoped Raw API request bookmarks (name, provider, method, path, visibility - never headers or secrets).
CREATE TABLE IF NOT EXISTS webui_raw_collections (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    owner VARCHAR(128) NOT NULL,
    name VARCHAR(160) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    method VARCHAR(8) NOT NULL,
    path VARCHAR(255) NOT NULL,
    visibility VARCHAR(16) NOT NULL DEFAULT 'private',
    created_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_raw_collections_owner ON webui_raw_collections (owner, created_at);
CREATE INDEX IF NOT EXISTS webui_raw_collections_visibility ON webui_raw_collections (visibility, created_at);

-- Owner-scoped navigation favorites.
CREATE TABLE IF NOT EXISTS webui_favorites (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    owner VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    label VARCHAR(255) NOT NULL,
    url VARCHAR(512) NOT NULL,
    created_at BIGINT NOT NULL
);

-- Provider action audit trail.
CREATE TABLE IF NOT EXISTS webui_audit (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    actor VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    action VARCHAR(64) NOT NULL,
    target VARCHAR(255) NOT NULL,
    status VARCHAR(24) NOT NULL,
    detail_json TEXT NOT NULL,
    created_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_audit_actor ON webui_audit (actor, created_at);
CREATE INDEX IF NOT EXISTS webui_audit_provider ON webui_audit (provider, created_at);
CREATE INDEX IF NOT EXISTS webui_audit_status ON webui_audit (status, created_at);

-- Async background job tracking.
CREATE TABLE IF NOT EXISTS webui_async_jobs (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    owner VARCHAR(128) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    action VARCHAR(64) NOT NULL,
    target VARCHAR(255) NOT NULL,
    state VARCHAR(24) NOT NULL,
    detail_json TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    finished_at BIGINT NULL
);
CREATE INDEX IF NOT EXISTS webui_async_jobs_owner ON webui_async_jobs (owner, created_at);
CREATE INDEX IF NOT EXISTS webui_async_jobs_state ON webui_async_jobs (state, updated_at);

-- Personal/device API tokens (hash only, plaintext shown once at creation).
CREATE TABLE IF NOT EXISTS webui_api_tokens (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    username VARCHAR(128) NOT NULL,
    name VARCHAR(160) NOT NULL,
    token_prefix VARCHAR(16) NOT NULL,
    token_hash VARCHAR(64) NOT NULL,
    scopes_json TEXT NOT NULL,
    created_at BIGINT NOT NULL,
    last_used_at BIGINT NULL,
    revoked_at BIGINT NULL,
    expires_at BIGINT NULL,
    bound_ip TEXT NULL
);
CREATE INDEX IF NOT EXISTS webui_api_tokens_owner ON webui_api_tokens (username, created_at);
CREATE INDEX IF NOT EXISTS webui_api_tokens_prefix ON webui_api_tokens (token_prefix);
CREATE INDEX IF NOT EXISTS webui_api_tokens_hash ON webui_api_tokens (token_hash);

-- Framework Next N3: event log (redacted payloads only).
CREATE TABLE IF NOT EXISTS webui_events (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    type VARCHAR(96) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    actor VARCHAR(128) NOT NULL,
    target VARCHAR(255) NOT NULL,
    payload_json TEXT NOT NULL,
    created_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_events_created ON webui_events (created_at);
CREATE INDEX IF NOT EXISTS webui_events_type ON webui_events (type, created_at);

-- Outbox for webhook delivery with retry/backoff.
CREATE TABLE IF NOT EXISTS webui_outbox (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    event_id VARCHAR(32) NOT NULL,
    endpoint_id VARCHAR(32) NOT NULL,
    state VARCHAR(24) NOT NULL,
    attempts INTEGER NOT NULL,
    next_attempt_at BIGINT NOT NULL,
    last_error VARCHAR(255) NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_outbox_state ON webui_outbox (state, next_attempt_at);
CREATE INDEX IF NOT EXISTS webui_outbox_event ON webui_outbox (event_id);

-- Outbound webhook endpoints (secret never returned after create, never stored in events).
CREATE TABLE IF NOT EXISTS webui_webhook_endpoints (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    url VARCHAR(512) NOT NULL,
    secret_value TEXT NOT NULL,
    secret_prefix VARCHAR(16) NOT NULL,
    event_filter_json TEXT NOT NULL,
    enabled INTEGER NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    last_delivery_at BIGINT NULL,
    last_status VARCHAR(24) NULL
);
CREATE INDEX IF NOT EXISTS webui_webhook_endpoints_enabled ON webui_webhook_endpoints (enabled, created_at);

-- Framework Next N10: in-app notification inbox (redacted bodies only).
CREATE TABLE IF NOT EXISTS webui_notifications (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    audience VARCHAR(128) NOT NULL,
    type VARCHAR(96) NOT NULL,
    severity VARCHAR(16) NOT NULL,
    title_key VARCHAR(128) NOT NULL,
    body_json TEXT NOT NULL,
    link VARCHAR(512) NOT NULL,
    provider VARCHAR(32) NOT NULL,
    source_event_id VARCHAR(32) NULL,
    created_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_notifications_created ON webui_notifications (created_at);
CREATE INDEX IF NOT EXISTS webui_notifications_audience ON webui_notifications (audience, created_at);
CREATE INDEX IF NOT EXISTS webui_notifications_type ON webui_notifications (type, created_at);

CREATE TABLE IF NOT EXISTS webui_notification_reads (
    notification_id VARCHAR(32) NOT NULL,
    username VARCHAR(128) NOT NULL,
    read_at BIGINT NOT NULL,
    PRIMARY KEY (notification_id, username)
);
CREATE INDEX IF NOT EXISTS webui_notification_reads_user ON webui_notification_reads (username, read_at);

-- CS1 Connection Sync: registered client device public keys (X25519 sealed-box).
CREATE TABLE IF NOT EXISTS webui_sync_devices (
    device_id VARCHAR(64) NOT NULL PRIMARY KEY,
    username VARCHAR(128) NOT NULL,
    platform VARCHAR(32) NOT NULL,
    public_key VARCHAR(128) NOT NULL,
    algorithm VARCHAR(64) NOT NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_sync_devices_owner ON webui_sync_devices (username, updated_at);

-- B2 Mobile push devices + outbox (FCM token never logged in full).
CREATE TABLE IF NOT EXISTS webui_devices (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    username VARCHAR(128) NOT NULL,
    platform VARCHAR(32) NOT NULL,
    push_token TEXT NOT NULL,
    push_enabled INTEGER NOT NULL DEFAULT 1,
    label VARCHAR(160) NOT NULL DEFAULT '',
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL,
    last_seen_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_devices_owner ON webui_devices (username, updated_at);
CREATE INDEX IF NOT EXISTS webui_devices_push ON webui_devices (push_enabled, platform);

CREATE TABLE IF NOT EXISTS webui_push_outbox (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    device_id VARCHAR(32) NOT NULL,
    username VARCHAR(128) NOT NULL,
    notification_id VARCHAR(32) NOT NULL DEFAULT '',
    title_key VARCHAR(128) NOT NULL,
    body_json TEXT NOT NULL,
    severity VARCHAR(16) NOT NULL DEFAULT 'info',
    state VARCHAR(24) NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    next_attempt_at BIGINT NOT NULL,
    last_error VARCHAR(255) NOT NULL DEFAULT '',
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_push_outbox_due ON webui_push_outbox (state, next_attempt_at);
CREATE INDEX IF NOT EXISTS webui_push_outbox_user ON webui_push_outbox (username, created_at);
CREATE INDEX IF NOT EXISTS webui_push_outbox_device ON webui_push_outbox (device_id, state);

-- M1 Public status monitor (no secrets/hostnames in public payloads).
CREATE TABLE IF NOT EXISTS webui_status_settings (
    setting_key VARCHAR(64) NOT NULL PRIMARY KEY,
    setting_value TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS webui_status_components (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    component_key VARCHAR(64) NOT NULL UNIQUE,
    label VARCHAR(160) NOT NULL,
    source_type VARCHAR(24) NOT NULL,
    source_ref VARCHAR(128) NOT NULL DEFAULT '',
    enabled INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 100,
    last_status VARCHAR(24) NOT NULL DEFAULT 'unknown',
    last_heartbeat_at BIGINT NULL,
    heartbeat_token_hash VARCHAR(64) NULL,
    created_at BIGINT NOT NULL,
    updated_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_status_components_enabled ON webui_status_components (enabled, sort_order);
CREATE TABLE IF NOT EXISTS webui_status_incidents (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    component_id VARCHAR(32) NULL,
    severity VARCHAR(16) NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    state VARCHAR(16) NOT NULL,
    started_at BIGINT NOT NULL,
    resolved_at BIGINT NULL,
    created_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_status_incidents_started ON webui_status_incidents (started_at);

-- T1 Tickets (schema 17)
CREATE TABLE IF NOT EXISTS webui_ticket_customers (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    email VARCHAR(254) NOT NULL,
    display_name VARCHAR(160) NOT NULL DEFAULT '',
    external_ref VARCHAR(128) NULL,
    created_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_ticket_customers_email ON webui_ticket_customers (email);
CREATE INDEX IF NOT EXISTS webui_ticket_customers_external_ref ON webui_ticket_customers (external_ref);
CREATE TABLE IF NOT EXISTS webui_tickets (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    number VARCHAR(24) NOT NULL UNIQUE,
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
    updated_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_tickets_status_updated ON webui_tickets (status, updated_at);
CREATE INDEX IF NOT EXISTS webui_tickets_assignee_status ON webui_tickets (assignee, status);
CREATE INDEX IF NOT EXISTS webui_tickets_customer ON webui_tickets (customer_id);
CREATE INDEX IF NOT EXISTS webui_tickets_requester ON webui_tickets (requester_user);
CREATE TABLE IF NOT EXISTS webui_ticket_messages (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    ticket_id VARCHAR(32) NOT NULL,
    author_type VARCHAR(16) NOT NULL,
    author_id VARCHAR(128) NOT NULL DEFAULT '',
    body TEXT NOT NULL,
    is_internal INTEGER NOT NULL DEFAULT 0,
    created_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_ticket_messages_ticket ON webui_ticket_messages (ticket_id, created_at);

-- F7 Dual approval (schema 18)
CREATE TABLE IF NOT EXISTS webui_approvals (
    id VARCHAR(32) NOT NULL PRIMARY KEY,
    kind VARCHAR(32) NOT NULL,
    requester VARCHAR(128) NOT NULL,
    approver VARCHAR(128) NULL,
    payload_json TEXT NOT NULL,
    status VARCHAR(24) NOT NULL,
    summary VARCHAR(280) NOT NULL DEFAULT '',
    created_at BIGINT NOT NULL,
    decided_at BIGINT NULL,
    expires_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS webui_approvals_status_kind ON webui_approvals (status, kind, created_at);
CREATE INDEX IF NOT EXISTS webui_approvals_expires ON webui_approvals (expires_at);
