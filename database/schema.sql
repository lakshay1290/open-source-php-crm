PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY,
  username TEXT NOT NULL UNIQUE COLLATE NOCASE,
  password_hash TEXT NOT NULL,
  failed_attempts INTEGER NOT NULL DEFAULT 0,
  locked_until INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE IF NOT EXISTS employers (
  id INTEGER PRIMARY KEY,
  company_name TEXT NOT NULL,
  industry TEXT NOT NULL DEFAULT '',
  contact_person TEXT NOT NULL DEFAULT '',
  company_email TEXT NOT NULL DEFAULT '',
  company_mobile TEXT NOT NULL DEFAULT '',
  city TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS leads (
  id INTEGER PRIMARY KEY,
  candidate_name TEXT NOT NULL,
  contact_no TEXT NOT NULL DEFAULT '',
  email TEXT NOT NULL DEFAULT '',
  profile_applied TEXT NOT NULL DEFAULT '',
  location TEXT NOT NULL DEFAULT '',
  lead_status TEXT NOT NULL DEFAULT 'new' CHECK (lead_status IN ('new','contacted','qualified','converted','closed')),
  remarks TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS requirements (
  id INTEGER PRIMARY KEY,
  employer_id INTEGER NOT NULL REFERENCES employers(id) ON DELETE RESTRICT,
  requirement_title TEXT NOT NULL,
  location TEXT NOT NULL DEFAULT '',
  total_vacancies INTEGER NOT NULL DEFAULT 1 CHECK (total_vacancies BETWEEN 1 AND 100000),
  salary_range TEXT NOT NULL DEFAULT '',
  job_description TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open','on_hold','filled','closed')),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS follow_ups (
  id INTEGER PRIMARY KEY,
  lead_id INTEGER REFERENCES leads(id) ON DELETE RESTRICT,
  employer_id INTEGER REFERENCES employers(id) ON DELETE RESTRICT,
  followup_type TEXT NOT NULL CHECK (followup_type IN ('call','whatsapp','email','meeting','other')),
  scheduled_at TEXT NOT NULL,
  completed_at TEXT,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','completed','cancelled')),
  remarks TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CHECK ((lead_id IS NULL) <> (employer_id IS NULL))
);
CREATE INDEX IF NOT EXISTS idx_followups_due ON follow_ups(status, scheduled_at);
CREATE INDEX IF NOT EXISTS idx_followups_lead ON follow_ups(lead_id);
CREATE INDEX IF NOT EXISTS idx_followups_employer ON follow_ups(employer_id);
CREATE INDEX IF NOT EXISTS idx_requirements_employer ON requirements(employer_id);
