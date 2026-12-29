-- Works on MySQL (SiteGround) and SQLite (local tests). {{PK}} is filled in by Db::migrate().
CREATE TABLE IF NOT EXISTS users (id {{PK}}, name VARCHAR(80) NOT NULL, email VARCHAR(160) NOT NULL UNIQUE, pass_hash VARCHAR(255) NOT NULL, created_at VARCHAR(25));
-- An account is either one Individual (player/parent) or one Agent with many players.
CREATE TABLE IF NOT EXISTS accounts (id {{PK}}, kind VARCHAR(12) NOT NULL, name VARCHAR(120) NOT NULL, contact VARCHAR(160), depth_lead_id INT, token VARCHAR(40) NOT NULL UNIQUE, passcode_hash VARCHAR(255) NOT NULL, created_at VARCHAR(25));
CREATE TABLE IF NOT EXISTS clients (id {{PK}}, account_id INT NOT NULL, sheet_id VARCHAR(20) NOT NULL, pos_group VARCHAR(4) NOT NULL, rating_override DECIMAL(5,2), role_override VARCHAR(20), city VARCHAR(80), state VARCHAR(2), zip VARCHAR(10), lat DOUBLE, lng DOUBLE, token VARCHAR(40) NOT NULL UNIQUE, passcode_hash VARCHAR(255) NOT NULL, depth_lead_id INT, no_offers INT DEFAULT 0, notes TEXT, created_at VARCHAR(25));
CREATE TABLE IF NOT EXISTS offers (id {{PK}}, client_id INT NOT NULL, school VARCHAR(12) NOT NULL, nil_amount INT, nil_notes TEXT, signed INT DEFAULT 0, signed_at VARCHAR(25), created_at VARCHAR(25));
-- Cached copies of the Google Sheets, refreshed by cron/sync.php
CREATE TABLE IF NOT EXISTS sheet_players (id VARCHAR(20) PRIMARY KEY, pos_group VARCHAR(4) NOT NULL, name VARCHAR(120), school VARCHAR(12), data TEXT NOT NULL, synced_at VARCHAR(25));
CREATE TABLE IF NOT EXISTS schools (ab VARCHAR(12) PRIMARY KEY, name VARCHAR(80), level VARCHAR(8), data TEXT NOT NULL, synced_at VARCHAR(25));
CREATE TABLE IF NOT EXISTS coaches (id {{PK}}, school VARCHAR(12), role VARCHAR(20), name VARCHAR(120), data TEXT NOT NULL);
-- 2027 head coach and play-callers per school, from the coach tracker sheet
CREATE TABLE IF NOT EXISTS coach_profiles (school VARCHAR(12) PRIMARY KEY, data TEXT NOT NULL, synced_at VARCHAR(25));
CREATE TABLE IF NOT EXISTS zips (zip VARCHAR(10) PRIMARY KEY, city VARCHAR(80), state VARCHAR(2), lat DOUBLE, lng DOUBLE);
CREATE TABLE IF NOT EXISTS snapshots (id {{PK}}, offer_id INT NOT NULL, taken_at VARCHAR(25), result TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS alerts (id {{PK}}, client_id INT NOT NULL, offer_id INT, kind VARCHAR(30), message TEXT, created_at VARCHAR(25), seen INT DEFAULT 0);
CREATE TABLE IF NOT EXISTS settings (k VARCHAR(40) PRIMARY KEY, v TEXT)
