<?php
// config.php
// ตั้งค่าการเชื่อมต่อฐานข้อมูล — เชื่อมต่อ Supabase (PostgreSQL)

// ---------------------------------------------------------------
// ค่าด้านล่างนี้เป็นค่า Session pooler ของโปรเจกต์ Supabase คุณแล้ว
// (project ref: hwratsvsciyxsnijsdjk) เหลือแค่ใส่รหัสผ่านฐานข้อมูลใน $DB_PASS
// ให้ครบเท่านั้น — ดูได้จาก Supabase Dashboard > Connect > Direct Connection
// > Session pooler ถ้าจำรหัสผ่านไม่ได้ ให้กด "Reset database password" ที่หน้านั้น
// ---------------------------------------------------------------

$DB_HOST = getenv('DB_HOST') ?: 'aws-0-ap-southeast-1.pooler.supabase.com';
$DB_PORT = getenv('DB_PORT') ?: '5432';
$DB_NAME = getenv('DB_NAME') ?: 'postgres';
$DB_USER = getenv('DB_USER') ?: 'postgres.hwratsvsciyxsnijsdjk';
$DB_PASS = getenv('DB_PASS') ?: 'jaturaput69319010191';  // <-- ใส่รหัสผ่านฐานข้อมูลของคุณตรงนี้

// ---------------------------------------------------------------
// หมายเหตุความปลอดภัย: ในระบบจริงไม่ควรฝัง user/password ไว้ในโค้ดตรงๆ
// ควรตั้งเป็น Environment Variable บนเซิร์ฟเวอร์แทน (getenv() ด้านบนรองรับอยู่แล้ว)
// ---------------------------------------------------------------

try {
    $pdo = new PDO(
        "pgsql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};sslmode=require",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
          die(json_encode(['success' => false, 'message' => 'เชื่อมต่อฐานข้อมูลไม่สำเร็จ']));
}
