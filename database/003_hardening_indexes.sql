-- Performance indexes for reconciliation, polling, rate-limit cleanup, and guest workspace pruning.
ALTER TABLE alerts
    ADD INDEX alert_pair_latest (workspace_id, purchase_id, notice_id, id),
    ADD INDEX alert_workspace_latest (workspace_id, id);

ALTER TABLE login_attempts
    ADD INDEX started_at (started);

ALTER TABLE workspaces
    ADD INDEX guest_cleanup (username, touched_at);

ALTER TABLE receipts
    ADD CONSTRAINT receipts_qty_range CHECK (quantity BETWEEN 1 AND 999);
