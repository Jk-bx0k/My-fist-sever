<?php
// mail_config.php — ตั้งค่าส่งอีเมลแจ้งนักศึกษา (SMTP)
// ใช้บัญชีเดียวกับที่ตั้งใน Supabase > Authentication > SMTP ได้ (Gmail / Google Workspace)
// สำคัญ: อย่าส่งไฟล์นี้ให้ใครหลังกรอกรหัสผ่านแล้ว ในระบบจริงควรตั้งเป็น Environment Variable แทน

define('MAIL_HOST',      getenv('MAIL_HOST')   ?: 'smtp.gmail.com');
define('MAIL_PORT',      (int)(getenv('MAIL_PORT') ?: 465));
define('MAIL_SECURE',    getenv('MAIL_SECURE') ?: 'ssl');   // ssl (พอร์ต 465) | tls (พอร์ต 587) | none (ใช้ทดสอบเท่านั้น)
define('MAIL_USER',      getenv('MAIL_USER')   ?: '69319010191@techno-chon.ac.th');      // <-- อีเมลที่ใช้ส่ง เช่น xxx@techno-chon.ac.th
define('MAIL_PASS',      getenv('MAIL_PASS')   ?: 'aeuagdfvkgzcrqxo');      // <-- App Password 16 ตัว (ไม่ใช่รหัสผ่านล็อกอินปกติ)
define('MAIL_FROM_NAME', getenv('MAIL_FROM_NAME') ?: 'ระบบคำร้องออนไลน์ วิทยาลัยเทคโนโลยีชลบุรี');
define('SITE_URL',       getenv('SITE_URL')    ?: 'http://localhost/cmt-request/');  // ลิงก์ที่ใส่ท้ายอีเมล (เปลี่ยนเป็นโดเมนจริงเมื่อขึ้นเซิร์ฟเวอร์)

// ถ้าบน XAMPP ขึ้น error เรื่องใบรับรอง SSL (certificate) ตอนทดสอบในเครื่อง เปลี่ยนเป็น false ได้เฉพาะตอนทดสอบ
define('MAIL_VERIFY_SSL', (getenv('MAIL_VERIFY_SSL') ?: '1') !== '0');
