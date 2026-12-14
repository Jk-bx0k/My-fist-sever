<?php
// student_config.php — ค่าตั้งต้นของระบบล็อกอินนักศึกษา (Supabase Auth)
// ค่า anon key เป็นกุญแจสาธารณะ (ไม่ใช่ service_role!) ดูได้ที่ Supabase > Project Settings > API
// หมายเหตุ: ห้ามใช้ service_role key ที่นี่เด็ดขาด

define('SUPABASE_URL',      getenv('SUPABASE_URL')      ?: 'https://hwratsvsciyxsnijsdjk.supabase.co');
define('SUPABASE_ANON_KEY', getenv('SUPABASE_ANON_KEY') ?: 'sb_publishable_v3Dmdy8kDCyTvf7weqmhRw_nmW2SmuL');   // <-- วาง anon (public) key ตรงนี้
define('ALLOWED_DOMAIN',    '@techno-chon.ac.th');
