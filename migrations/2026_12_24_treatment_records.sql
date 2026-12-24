-- 문신행위 기록지. 배포 전에 먼저 실행한다.
-- 수정과 삭제를 하지 않는다. 정정하면 corrects_id 로 원본을 가리키는 새 행을 추가한다.
CREATE TABLE IF NOT EXISTS ss_treatment_records (
  id CHAR(36) NOT NULL,
  store_id CHAR(36) NOT NULL,
  customer_id CHAR(36) NOT NULL,
  consent_document_id CHAR(36) NOT NULL,
  corrects_id CHAR(36) NULL,
  customer_name VARCHAR(100) NOT NULL,
  practitioner_name VARCHAR(50) NOT NULL,
  practitioner_license VARCHAR(50) NULL,
  treated_on DATE NOT NULL,
  treatment_type VARCHAR(30) NOT NULL,
  body_area VARCHAR(200) NOT NULL,
  health_encrypted TEXT NOT NULL,
  products JSON NOT NULL,
  created_by_type VARCHAR(10) NOT NULL,
  created_by_id CHAR(36) NOT NULL,
  created_by_name VARCHAR(100) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_treatment_corrects (corrects_id),
  KEY ix_treatment_customer (store_id, customer_id, treated_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
