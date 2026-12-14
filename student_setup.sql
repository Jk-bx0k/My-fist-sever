-- student_setup.sql — รันใน Supabase Dashboard > SQL Editor (รันครั้งเดียว)

-- 1) ผูกคำร้องกับอีเมลวิทยาลัยของผู้ยื่น
ALTER TABLE requests ADD COLUMN IF NOT EXISTS owner_email VARCHAR(255) NULL;
CREATE INDEX IF NOT EXISTS idx_owner_email ON requests (lower(owner_email));

-- 2) ปิดการเข้าถึงตารางผ่าน Supabase REST API (anon key เป็นกุญแจสาธารณะ ต้องไม่ให้อ่านตารางตรงๆ)
--    PHP เชื่อมต่อด้วยสิทธิ์ postgres จึงไม่ได้รับผลกระทบ
ALTER TABLE requests ENABLE ROW LEVEL SECURITY;

-- 3) อนุญาตสมัคร/ล็อกอินเฉพาะอีเมล @techno-chon.ac.th
CREATE OR REPLACE FUNCTION public.restrict_email_domain()
RETURNS TRIGGER LANGUAGE plpgsql SECURITY DEFINER AS $$
BEGIN
  IF NEW.email IS NULL OR lower(NEW.email) NOT LIKE '%@techno-chon.ac.th' THEN
    RAISE EXCEPTION 'อนุญาตเฉพาะอีเมลวิทยาลัย @techno-chon.ac.th';
  END IF;
  RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_restrict_email_domain ON auth.users;
CREATE TRIGGER trg_restrict_email_domain
BEFORE INSERT ON auth.users
FOR EACH ROW EXECUTE FUNCTION public.restrict_email_domain();
