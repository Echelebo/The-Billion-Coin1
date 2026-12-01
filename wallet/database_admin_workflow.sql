-- Run once only after backing up the database.
ALTER TABLE recoveries
  ADD COLUMN approved_tbc_amount DECIMAL(30,8) NULL,
  ADD COLUMN admin_note TEXT NULL,
  ADD COLUMN reviewed_by BIGINT NULL,
  ADD COLUMN reviewed_at TIMESTAMP NULL;
ALTER TABLE updates
  ADD COLUMN admin_note TEXT NULL,
  ADD COLUMN reviewed_by BIGINT NULL,
  ADD COLUMN reviewed_at TIMESTAMP NULL;
CREATE INDEX recoveries_user_status_idx ON recoveries(user_id, status);
CREATE INDEX updates_user_status_idx ON updates(user_id, status);
