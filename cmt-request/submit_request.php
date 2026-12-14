<?php
// submit_request.php
// รับข้อมูลจากฟอร์ม (fetch + FormData) ตรวจสอบ แล้วบันทึกลงฐานข้อมูล

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

function fail($field, $message) {
    http_response_code(422);
    echo json_encode(['success' => false, 'errors' => [$field => $message]]);
    exit;
}

/* ---------- รับค่าจากฟอร์ม ---------- */
$fullname    = trim($_POST['fullname']    ?? '');
$student_id  = trim($_POST['studentid']   ?? '');
$edu_level   = trim($_POST['level']       ?? '');
$category    = trim($_POST['category']    ?? '');
$major       = trim($_POST['major']       ?? '');
$phone       = trim($_POST['phone']       ?? '');
$email       = trim($_POST['email']       ?? '');
$request_type= trim($_POST['reqtype']     ?? '');
$note        = trim($_POST['note']        ?? '');
$confirm     = $_POST['confirm'] ?? '';

/* ---------- ตรวจสอบข้อมูลฝั่งเซิร์ฟเวอร์ (สำคัญ! อย่าเชื่อ validation ฝั่ง JS อย่างเดียว) ---------- */
if ($fullname === '') fail('fullname', 'กรุณากรอกชื่อ-นามสกุล');
if (!preg_match('/^[0-9]{11}$/', $student_id)) fail('studentid', 'รหัสนักศึกษาต้องเป็นตัวเลข 11 หลัก');
if ($edu_level === '') fail('level', 'กรุณาเลือกระดับการศึกษา');
if ($category === '') fail('category', 'กรุณาเลือกประเภทวิชา');
if ($major === '') fail('major', 'กรุณาเลือกสาขาวิชา');
if (!preg_match('/^0[0-9]{9}$/', preg_replace('/-/', '', $phone))) fail('phone', 'กรุณากรอกเบอร์โทรศัพท์ 10 หลักให้ถูกต้อง');
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('email', 'รูปแบบอีเมลไม่ถูกต้อง');
if ($request_type === '') fail('reqtype', 'กรุณาเลือกประเภทคำร้อง');
if ($confirm !== 'on' && $confirm !== '1' && $confirm !== 'true') fail('confirm', 'กรุณายืนยันว่าข้อมูลเป็นความจริง');

/* ---------- จัดการไฟล์แนบ ---------- */
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    fail('file', 'กรุณาแนบไฟล์เอกสาร');
}

$allowedTypes = ['application/pdf', 'image/jpeg', 'image/png'];
$maxSize = 5 * 1024 * 1024; // 5MB

if (!in_array($_FILES['file']['type'], $allowedTypes)) {
    fail('file', 'รองรับเฉพาะไฟล์ PDF, JPG, PNG เท่านั้น');
}
if ($_FILES['file']['size'] > $maxSize) {
    fail('file', 'ขนาดไฟล์ต้องไม่เกิน 5MB');
}

$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
$safeFileName = 'req_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$destPath = $uploadDir . $safeFileName;

if (!move_uploaded_file($_FILES['file']['tmp_name'], $destPath)) {
    fail('file', 'บันทึกไฟล์ไม่สำเร็จ กรุณาลองใหม่');
}

/* ---------- สร้างเลขที่คำร้อง ---------- */
$refNumber = 'REQ' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

/* ---------- บันทึกลงฐานข้อมูล ---------- */
try {
    $stmt = $pdo->prepare("
        INSERT INTO requests
            (ref_number, fullname, student_id, edu_level, category, major,
             phone, email, request_type, note, file_name, file_path)
        VALUES
            (:ref_number, :fullname, :student_id, :edu_level, :category, :major,
             :phone, :email, :request_type, :note, :file_name, :file_path)
    ");

    $stmt->execute([
        ':ref_number'   => $refNumber,
        ':fullname'     => $fullname,
        ':student_id'   => $student_id,
        ':edu_level'    => $edu_level,
        ':category'     => $category,
        ':major'        => $major,
        ':phone'        => $phone,
        ':email'        => $email !== '' ? $email : null,
        ':request_type' => $request_type,
        ':note'         => $note !== '' ? $note : null,
        ':file_name'    => $_FILES['file']['name'],
        ':file_path'    => 'uploads/' . $safeFileName,
    ]);

    echo json_encode([
        'success'    => true,
        'ref_number' => $refNumber,
        'message'    => "ระบบได้รับคำร้องของคุณ {$fullname} เรียบร้อยแล้ว เจ้าหน้าที่จะดำเนินการตรวจสอบต่อไป",
    ]);

} catch (PDOException $e) {
    // ลบไฟล์ที่อัปโหลดไปแล้วถ้าบันทึกฐานข้อมูลไม่สำเร็จ
    if (file_exists($destPath)) unlink($destPath);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'บันทึกข้อมูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง']);
}
