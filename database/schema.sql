CREATE TABLE specialties(
  id SERIAL PRIMARY KEY, name TEXT NOT NULL UNIQUE,
  show_in_mri BOOLEAN NOT NULL DEFAULT FALSE, active BOOLEAN NOT NULL DEFAULT TRUE);
CREATE TABLE exam_types(
  id SERIAL PRIMARY KEY, name TEXT NOT NULL UNIQUE,
  specialty_id INT NOT NULL REFERENCES specialties(id),
  price NUMERIC(10,2) NOT NULL DEFAULT 0, duration_min INT NOT NULL DEFAULT 15,
  active BOOLEAN NOT NULL DEFAULT TRUE);
CREATE TABLE patients(
  id SERIAL PRIMARY KEY, name TEXT NOT NULL, phone TEXT, age INT, notes TEXT, doctor TEXT,
  created_at TIMESTAMP NOT NULL DEFAULT now());
CREATE INDEX patients_name_idx ON patients(name);
CREATE INDEX patients_phone_idx ON patients(phone);
CREATE TABLE visits(
  id SERIAL PRIMARY KEY, patient_id INT NOT NULL REFERENCES patients(id),
  created_at TIMESTAMP NOT NULL DEFAULT now(), visit_date DATE NOT NULL,
  notes TEXT, cancelled BOOLEAN NOT NULL DEFAULT FALSE,
  balance NUMERIC(10,2) NOT NULL DEFAULT 0);  
CREATE INDEX visits_date_idx ON visits(visit_date);
CREATE INDEX visits_patient_idx ON visits(patient_id);
CREATE INDEX visits_unpaid_idx ON visits(visit_date) WHERE balance > 0;
CREATE TABLE exams(
  id SERIAL PRIMARY KEY, visit_id INT NOT NULL REFERENCES visits(id),
  exam_type_id INT REFERENCES exam_types(id), exam_name TEXT NOT NULL,
  specialty_id INT NOT NULL REFERENCES specialties(id), specialty_name TEXT NOT NULL,
  price NUMERIC(10,2) NOT NULL DEFAULT 0, duration_min INT NOT NULL DEFAULT 15,
  status TEXT NOT NULL DEFAULT 'booked'
    CHECK (status IN ('booked','in_progress','done','no_show')),
  priority INT NOT NULL DEFAULT 0, queue_pos BIGINT NOT NULL DEFAULT 0,
  version INT NOT NULL DEFAULT 1, notes TEXT, report_doctor TEXT, technician TEXT,
  repeat_of INT REFERENCES exams(id) ON DELETE SET NULL,
  started_at TIMESTAMP, finished_at TIMESTAMP);
CREATE INDEX exams_visit_idx ON exams(visit_id);
CREATE INDEX exams_queue_idx ON exams(queue_pos);
CREATE INDEX exams_repeat_idx ON exams(repeat_of);
CREATE TABLE payments(
  id SERIAL PRIMARY KEY, visit_id INT REFERENCES visits(id),
  exam_id INT REFERENCES exams(id), patient_id INT REFERENCES patients(id),
  amount NUMERIC(10,2) NOT NULL CHECK (amount > 0),
  paid_at TIMESTAMP NOT NULL DEFAULT now(), note TEXT,
  patient_name TEXT, exam_label TEXT, visit_date DATE, counted_date DATE);
CREATE INDEX payments_paid_idx ON payments(paid_at);
CREATE INDEX payments_visit_idx ON payments(visit_id);
CREATE INDEX payments_exam_idx ON payments(exam_id);
CREATE TABLE refunds(
  id SERIAL PRIMARY KEY, amount NUMERIC(10,2) NOT NULL CHECK (amount > 0),
  at TIMESTAMP NOT NULL DEFAULT now(), patient_name TEXT NOT NULL,
  exam_label TEXT, visit_date DATE);
CREATE INDEX refunds_at_idx ON refunds(at);
CREATE TABLE audit_log(
  id SERIAL PRIMARY KEY, at TIMESTAMP NOT NULL DEFAULT now(), action TEXT NOT NULL, detail TEXT);
CREATE TABLE meta(k TEXT PRIMARY KEY, v TEXT NOT NULL);
