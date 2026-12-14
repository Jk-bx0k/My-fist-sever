-- ฐานข้อมูลระบบขอยื่นคำร้องใบจบการศึกษา
-- วิทยาลัยเทคโนโลยีชลบุรี
-- เวอร์ชัน PostgreSQL สำหรับ Supabase
--
-- วิธีใช้: คัดลอกไฟล์นี้ไปวางใน Supabase Dashboard > SQL Editor แล้วกด Run
-- (ไม่ต้อง CREATE DATABASE เพราะ Supabase สร้างฐานข้อมูลให้อยู่แล้ว)

-- สร้าง type สำหรับสถานะคำร้อง (เทียบเท่า ENUM ของ MySQL)
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'request_status') THEN
        CREATE TYPE request_status AS ENUM ('pending', 'processing', 'approved', 'rejected');
    END IF;
END$$;

CREATE TABLE IF NOT EXISTS requests (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    ref_number    VARCHAR(20)  NOT NULL UNIQUE,

    -- ข้อมูลผู้ยื่นคำร้อง
    fullname      VARCHAR(255) NOT NULL,
    student_id    CHAR(11)     NOT NULL,
    edu_level     VARCHAR(10)  NOT NULL,          -- ปวช. / ปวส.
    category      VARCHAR(100) NOT NULL,          -- ประเภทวิชา เช่น บริหารธุรกิจ
    major         VARCHAR(255) NOT NULL,          -- สาขาวิชา
    phone         VARCHAR(15)  NOT NULL,
    email         VARCHAR(255) NULL,

    -- รายละเอียดคำร้อง
    request_type  VARCHAR(255) NOT NULL,
    note          TEXT NULL,

    -- ไฟล์แนบ
    file_name     VARCHAR(255) NULL,
    file_path     VARCHAR(255) NULL,

    -- สถานะคำร้อง
    status        request_status NOT NULL DEFAULT 'pending',
    status_note   VARCHAR(500) NULL,              -- หมายเหตุจากเจ้าหน้าที่ (ถ้ามี)

    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_student_id ON requests (student_id);
CREATE INDEX IF NOT EXISTS idx_ref_number ON requests (ref_number);

-- ---------------------------------------------------------------
-- PostgreSQL ไม่มี "ON UPDATE CURRENT_TIMESTAMP" แบบ MySQL
-- ต้องสร้าง trigger function เพื่อให้ updated_at อัปเดตอัตโนมัติแทน
-- ---------------------------------------------------------------
CREATE OR REPLACE FUNCTION set_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = now();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_requests_updated_at ON requests;

CREATE TRIGGER trg_requests_updated_at
BEFORE UPDATE ON requests
FOR EACH ROW
EXECUTE FUNCTION set_updated_at();

-- ---------------------------------------------------------------
-- (ทางเลือก) ถ้าจะใช้ Row Level Security ของ Supabase ในอนาคต
-- ตอนนี้ปิดไว้ก่อนเพราะเราต่อผ่าน PDO ตรงๆ ด้วย service role/direct connection
-- ไม่ได้ผ่าน Supabase client library ฝั่ง frontend
-- ---------------------------------------------------------------
-- ALTER TABLE requests ENABLE ROW LEVEL SECURITY;
