<?php
// download.php
// ให้นักศึกษาดาวน์โหลดเอกสารที่ฝ่ายทะเบียนจัดทำให้ (PDF) เมื่อคำร้องผ่านการอนุมัติแล้ว
//
// ไฟล์เก็บในโฟลเดอร์ results/ ตั้งชื่อเป็น "<เลขที่คำร้อง>.pdf" เช่น results/REQ2611179E9D9.pdf
// ก่อนส่งไฟล์จะตรวจ 4 อย่าง: เลขที่คำร้อง + รหัสนักศึกษา + เบอร์โทร 4 ตัวท้ายตรงกับที่ยื่นไว้
// และสถานะต้องเป็น approved นอกจากนี้ล็อกการลองผิดซ้ำ (ผิด 5 ครั้ง รอ 15 นาที)

require_once __DIR__ . '/config.php';

function respondJson(int $code, string $message): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respondJson(405, 'Method not allowed');
}

$ref       = strtoupper(trim($_POST['ref'] ?? ''));
$studentId = trim($_POST['studentid'] ?? '');
$phone4    = trim($_POST['phone4'] ?? '');

if (!preg_match('/^REQ[0-9A-Z]{4,20}$/', $ref)
    || !preg_match('/^[0-9]{11}$/', $studentId)
    || !preg_match('/^[0-9]{4}$/', $phone4)) {
    respondJson(422, 'ข้อมูลไม่ถูกต้อง กรุณากรอกเบอร์โทรศัพท์ 4 ตัวท้ายให้ครบ 4 หลัก');
}

/* ---------- จำกัดจำนวนครั้งที่กรอกผิด (ต่อเลขที่คำร้อง) ---------- */
$maxFails = 5;
$window   = 900; // วินาที (15 นาที)
$lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cmt_dl_' . sha1($ref) . '.json';
$state    = ['n' => 0, 't' => time()];

if (is_file($lockFile)) {
    $saved = json_decode((string) @file_get_contents($lockFile), true);
    if (is_array($saved) && isset($saved['n'], $saved['t'])) {
        $state = $saved;
    }
}
if (time() - (int) $state['t'] > $window) {
    $state = ['n' => 0, 't' => time()];
}
if ((int) $state['n'] >= $maxFails) {
    respondJson(429, 'กรอกข้อมูลผิดหลายครั้ง กรุณารอประมาณ 15 นาทีแล้วลองใหม่ หรือติดต่อฝ่ายทะเบียน');
}

function recordFailure(string $lockFile, array $state): void {
    $state['n'] = (int) $state['n'] + 1;
    @file_put_contents($lockFile, json_encode($state), LOCK_EX);
}

/* ---------- ตรวจข้อมูลกับฐานข้อมูล ---------- */
try {
    $stmt = $pdo->prepare("
        SELECT ref_number, student_id, phone, status
        FROM requests
        WHERE ref_number = :ref
        LIMIT 1
    ");
    $stmt->execute([':ref' => $ref]);
    $row = $stmt->fetch();
} catch (PDOException $e) {
    respondJson(500, 'เกิดข้อผิดพลาดในการตรวจสอบข้อมูล');
}

$phoneDigits = $row ? preg_replace('/\D/', '', (string) $row['phone']) : '';
$verified = $row
    && hash_equals(trim((string) $row['student_id']), $studentId)
    && strlen($phoneDigits) >= 4
    && hash_equals(substr($phoneDigits, -4), $phone4);

if (!$verified) {
    recordFailure($lockFile, $state);
    // ตอบแบบเดียวกันไม่ว่าผิดที่ข้อมูลไหน เพื่อไม่บอกใบ้ผู้ที่พยายามเดา
    respondJson(403, 'ข้อมูลไม่ตรงกับคำร้อง กรุณาตรวจสอบเบอร์โทรศัพท์ 4 ตัวท้ายอีกครั้ง');
}

if ($row['status'] !== 'approved') {
    respondJson(403, 'คำร้องนี้ยังไม่ผ่านการอนุมัติ จึงยังดาวน์โหลดเอกสารไม่ได้');
}

/* ---------- หาไฟล์ใน results/ ---------- */
$dir  = realpath(__DIR__ . '/results');
$path = $dir ? realpath($dir . DIRECTORY_SEPARATOR . $row['ref_number'] . '.pdf') : false;

if (!$path || strpos($path, $dir . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    respondJson(404, 'ยังไม่มีไฟล์เอกสาร กรุณาติดต่อฝ่ายทะเบียน');
}

@unlink($lockFile); // ยืนยันตัวตนสำเร็จ ล้างตัวนับที่กรอกผิด

/* ---------- ส่งไฟล์ให้ดาวน์โหลด ---------- */
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $row['ref_number'] . '.pdf"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit;
