<?php
// verify_lib.php — สร้าง/ตรวจรหัสยืนยันของ QR Code บนแบบคำร้อง
// รหัสคำนวณจากเลขที่คำร้อง + ความลับฝั่งเซิร์ฟเวอร์ จึงเดาลิงก์ของคนอื่นไม่ได้

function verify_secret(PDO $pdo): string {
    static $sec = null;
    if ($sec !== null) return $sec;
    try {   // เก็บความลับไว้ในตาราง app_settings (สร้างครั้งแรกอัตโนมัติ)
        $s = $pdo->prepare('SELECT value FROM app_settings WHERE key = :k');
        $s->execute([':k' => 'verify_secret']);
        $v = $s->fetchColumn();
        if ($v === false || strlen((string)$v) < 32) {
            $v = bin2hex(random_bytes(32));
            $pdo->prepare('INSERT INTO app_settings (key, value) VALUES (:k, :v) ON CONFLICT (key) DO NOTHING')
                ->execute([':k' => 'verify_secret', ':v' => $v]);
            $s->execute([':k' => 'verify_secret']);
            $v = $s->fetchColumn() ?: $v;
        }
        return $sec = (string)$v;
    } catch (PDOException $e) {   // ยังไม่ได้รัน student_form4.sql
        return $sec = 'cmt-verify:' . ($GLOBALS['DB_PASS'] ?? '');
    }
}
function verify_key(PDO $pdo, string $ref): string {
    return substr(hash_hmac('sha256', strtoupper($ref), verify_secret($pdo)), 0, 16);
}
