<?php
// history.php
// แสดงประวัติคำร้องทั้งหมดของนักศึกษา โดยต้องยืนยันตัวตนด้วย "รหัสนักศึกษา + เบอร์โทร 4 ตัวท้าย"
//
// หลักการ: ส่งกลับเฉพาะคำร้องที่ยื่นด้วยเบอร์โทรที่ตรงกับ 4 ตัวท้ายที่กรอก
// (ทำให้ปุ่มดาวน์โหลดในรายการใช้เบอร์เดียวกันยืนยันได้เสมอ)
// ล็อกการเดา: กรอกผิด 5 ครั้ง ต้องรอ 15 นาที (นับต่อรหัสนักศึกษา)

require_once __DIR__ . '/config.php';
date_default_timezone_set('Asia/Bangkok');

function respondJson(int $code, array $payload): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respondJson(405, ['success' => false, 'message' => 'Method not allowed']);
}

$studentId = trim($_POST['studentid'] ?? '');
$phone4    = trim($_POST['phone4'] ?? '');

if (!preg_match('/^[0-9]{11}$/', $studentId) || !preg_match('/^[0-9]{4}$/', $phone4)) {
    respondJson(422, ['success' => false, 'message' => 'กรุณากรอกเบอร์โทรศัพท์ 4 ตัวท้ายให้ครบ 4 หลัก']);
}

/* ---------- จำกัดจำนวนครั้งที่กรอกผิด (ต่อรหัสนักศึกษา) ---------- */
$maxFails = 5;
$window   = 900; // วินาที (15 นาที)
$lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cmt_hist_' . sha1($studentId) . '.json';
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
    respondJson(429, ['success' => false, 'message' => 'กรอกข้อมูลผิดหลายครั้ง กรุณารอประมาณ 15 นาทีแล้วลองใหม่ หรือติดต่อฝ่ายทะเบียน']);
}

/* ---------- ดึงคำร้องของรหัสนักศึกษานี้ ---------- */
try {
    $stmt = $pdo->prepare("
        SELECT ref_number, request_type, status, status_note, phone, created_at
        FROM requests
        WHERE student_id = :student_id
        ORDER BY created_at DESC
        LIMIT 50
    ");
    $stmt->execute([':student_id' => $studentId]);
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    respondJson(500, ['success' => false, 'message' => 'เกิดข้อผิดพลาดในการตรวจสอบข้อมูล']);
}

$items = [];
foreach ($rows as $row) {
    $digits = preg_replace('/\D/', '', (string) $row['phone']);
    if (strlen($digits) < 4 || !hash_equals(substr($digits, -4), $phone4)) {
        continue; // เบอร์ไม่ตรง ไม่แสดงคำร้องนี้
    }

    $hasFile = false;
    if ($row['status'] === 'approved' && preg_match('/^[A-Z0-9]{4,30}$/', $row['ref_number'])) {
        $hasFile = is_file(__DIR__ . '/results/' . $row['ref_number'] . '.pdf');
    }

    $items[] = [
        'ref_number'   => $row['ref_number'],
        'request_type' => $row['request_type'],
        'status'       => $row['status'],
        'status_note'  => $row['status_note'],
        'created_at'   => date('d/m/Y H:i', strtotime($row['created_at'])),
        'has_file'     => $hasFile,
    ];
}

if (count($items) === 0) {
    // ตอบแบบเดียวกันไม่ว่าไม่พบรหัสหรือเบอร์ไม่ตรง เพื่อไม่บอกใบ้ผู้ที่พยายามเดา
    $state['n'] = (int) $state['n'] + 1;
    @file_put_contents($lockFile, json_encode($state), LOCK_EX);
    respondJson(403, ['success' => false, 'message' => 'ข้อมูลไม่ตรงกับคำร้อง กรุณาตรวจสอบรหัสนักศึกษาและเบอร์โทรศัพท์ 4 ตัวท้ายอีกครั้ง']);
}

@unlink($lockFile); // ยืนยันตัวตนสำเร็จ ล้างตัวนับที่กรอกผิด
respondJson(200, ['success' => true, 'count' => count($items), 'items' => $items]);
