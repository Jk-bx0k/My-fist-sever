<?php
// ไม่ให้ข้อความเตือนของ PHP ปนกับ JSON ที่ส่งกลับ (ยังบันทึกลง error log ตามปกติ)
ini_set('display_errors', '0');
// student_api.php — API สำหรับนักศึกษา: ยืนยันตัวตนด้วย token ของ Supabase Auth (อีเมล @techno-chon.ac.th)
// action: config | history | submit | download

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/student_config.php';
require_once __DIR__ . '/verify_lib.php';
date_default_timezone_set('Asia/Bangkok');

function out(int $code, array $d): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $field, string $msg): void { out(422, ['success' => false, 'errors' => [$field => $msg], 'message' => $msg]); }

$action = $_GET['action'] ?? $_POST['action'] ?? '';
if ($action === 'config') {   // ค่าสาธารณะสำหรับหน้าเว็บ (anon key ไม่ใช่ความลับ)
    out(200, ['url' => SUPABASE_URL, 'anon_key' => SUPABASE_ANON_KEY, 'domain' => ALLOWED_DOMAIN]);
}

/* ---------- ตรวจ token กับ Supabase แล้วได้อีเมลที่ยืนยันแล้ว ---------- */
function currentEmail(): string {
    $token = trim($_SERVER['HTTP_X_ACCESS_TOKEN'] ?? '');
    if ($token === '' || SUPABASE_ANON_KEY === '') out(401, ['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
    $ch = curl_init(SUPABASE_URL . '/auth/v1/user');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['apikey: ' . SUPABASE_ANON_KEY, 'Authorization: Bearer ' . $token],
    ]);
    $body = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) { error_log('auth: ' . $err); out(500, ['success' => false, 'message' => 'เชื่อมต่อระบบยืนยันตัวตนไม่ได้']); }
    $u = json_decode($body, true);
    if ($http !== 200 || empty($u['email']) || empty($u['email_confirmed_at'])) out(401, ['success' => false, 'message' => 'เซสชันหมดอายุ กรุณาเข้าสู่ระบบใหม่']);
    $email = strtolower(trim($u['email']));
    if (substr($email, -strlen(ALLOWED_DOMAIN)) !== ALLOWED_DOMAIN) out(403, ['success' => false, 'message' => 'อนุญาตเฉพาะอีเมลวิทยาลัยเท่านั้น']);
    return $email;
}
$email = currentEmail();

/** อ่านค่าตั้งค่าระบบ (ถ้ายังไม่ได้รัน student_form4.sql จะใช้ค่าเริ่มต้น = ไม่บังคับอนุมัติ) */
function getSetting(PDO $pdo, string $key, string $default = '0'): string {
    try { $s = $pdo->prepare('SELECT value FROM app_settings WHERE key = :k'); $s->execute([':k' => $key]); $v = $s->fetchColumn(); return $v === false ? $default : (string)$v; }
    catch (PDOException $e) { return $default; }
}
function printAllowed(PDO $pdo, string $status): bool { return getSetting($pdo, 'require_print_approval') !== '1' || $status === 'approved'; }

/* ---------- ประวัติคำร้องของตัวเอง ---------- */
if ($action === 'history') {
    $s = $pdo->prepare('SELECT ref_number, request_type, status, status_note, created_at, updated_at FROM requests
                        WHERE lower(owner_email) = :e1 OR lower(email) = :e2 ORDER BY created_at DESC LIMIT 100');
    $s->execute([':e1' => $email, ':e2' => $email]);
    $rows = $s->fetchAll();
    foreach ($rows as &$r) {
        $r['editable'] = $r['status'] === 'pending';
        $r['has_file'] = $r['status'] === 'approved' && preg_match('/^[A-Z0-9]{4,30}$/', $r['ref_number'])
                         && is_file(__DIR__ . "/results/{$r['ref_number']}.pdf");
        $r['created_at'] = date('d/m/Y H:i', strtotime($r['created_at']));
        $r['updated_at'] = date('d/m/Y H:i', strtotime($r['updated_at']));
    }
    unset($r);
    out(200, ['success' => true, 'email' => $email, 'rows' => $rows, 'require_print_approval' => getSetting($pdo, 'require_print_approval') === '1']);
}

/* ---------- ดาวน์โหลดเอกสารผลลัพธ์ (ต้องเป็นเจ้าของคำร้อง + อนุมัติแล้ว) ---------- */
if ($action === 'download') {
    $ref = strtoupper(trim($_GET['ref'] ?? ''));
    if (!preg_match('/^REQ[0-9A-Z]{4,20}$/', $ref)) out(422, ['success' => false, 'message' => 'เลขที่คำร้องไม่ถูกต้อง']);
    $s = $pdo->prepare("SELECT 1 FROM requests WHERE ref_number = :r AND status = 'approved' AND (lower(owner_email) = :e1 OR lower(email) = :e2)");
    $s->execute([':r' => $ref, ':e1' => $email, ':e2' => $email]);
    $path = __DIR__ . "/results/$ref.pdf";
    if (!$s->fetch() || !is_file($path)) out(404, ['success' => false, 'message' => 'ไม่พบเอกสาร']);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $ref . '.pdf"');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

/* ---------- ยื่นคำร้องใหม่ (ผูกกับอีเมลที่ล็อกอิน) ---------- */
/* ---------- ข้อมูลเพิ่มเติมสำหรับ "แบบคำร้องขอจบการศึกษา" (ชื่อช่องในฟอร์ม => คอลัมน์) ---------- */
const GRAD_TYPE = 'ขอจบการศึกษา';
const EXTRA_MAP = [
    'term' => 'term', 'acyear' => 'academic_year', 'classroom' => 'classroom', 'natid' => 'national_id', 'birth' => 'birth_date',
    'a_no' => 'addr_no', 'a_moo' => 'addr_moo', 'a_soi' => 'addr_soi', 'a_road' => 'addr_road',
    'a_sub' => 'addr_subdistrict', 'a_dist' => 'addr_district', 'a_prov' => 'addr_province',
    'father' => 'father_name', 'fphone' => 'father_phone', 'mother' => 'mother_name', 'mphone' => 'mother_phone',
    'smode' => 'study_mode', 'pgroup' => 'pm_group', 'purpose' => 'purpose',
    'st_at' => 'study_at', 'st_fac' => 'study_faculty', 'st_maj' => 'study_major',
    'w_place' => 'work_place', 'w_pos' => 'work_position', 'w_addr' => 'work_address', 'w_phone' => 'work_phone',
];
/** อ่านและตรวจข้อมูลเพิ่มเติม คืนค่า [คอลัมน์ => ค่า|null] (บังคับกรอกเมื่อประเภทคำร้อง = ขอจบการศึกษา) */
function readExtras(string $type): array {
    $g = fn($k) => mb_substr(trim($_POST[$k] ?? ''), 0, 200);
    $must = $type === GRAD_TYPE;
    $v = []; foreach (EXTRA_MAP as $k => $col) $v[$k] = $g($k);

    if ($must && $v['term'] === '') fail('term', 'กรุณากรอกภาคเรียนที่');
    if ($v['acyear'] !== '' && !preg_match('/^[0-9]{4}$/', $v['acyear'])) fail('acyear', 'ปีการศึกษาต้องเป็นตัวเลข 4 หลัก เช่น 2569');
    if ($must && $v['acyear'] === '') fail('acyear', 'กรุณากรอกปีการศึกษา');
    if ($v['natid'] !== '' && !preg_match('/^[0-9]{13}$/', $v['natid'])) fail('natid', 'เลขประจำตัวประชาชนต้องเป็นตัวเลข 13 หลัก');
    if ($must && $v['natid'] === '') fail('natid', 'กรุณากรอกเลขประจำตัวประชาชน');
    if ($v['birth'] !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $v['birth']);
        if (!$d || $d->format('Y-m-d') !== $v['birth'] || $d > new DateTime()) fail('birth', 'วันเกิดไม่ถูกต้อง');
    } elseif ($must) fail('birth', 'กรุณากรอกวันเกิด');
    if ($must) foreach (['a_sub' => 'ตำบล', 'a_dist' => 'อำเภอ', 'a_prov' => 'จังหวัด'] as $k => $n) if ($v[$k] === '') fail($k, "กรุณากรอก$n");
    foreach (['fphone', 'mphone', 'w_phone'] as $k)
        if ($v[$k] !== '' && !preg_match('/^[0-9]{9,10}$/', str_replace('-', '', $v[$k]))) fail($k, 'เบอร์โทรศัพท์ไม่ถูกต้อง');
    if ($v['smode'] !== '' && !in_array($v['smode'], ['ภาคปกติ', 'ภาคบ่าย'], true)) fail('smode', 'ภาคการเรียนไม่ถูกต้อง');
    if ($must && $v['smode'] === '') fail('smode', 'กรุณาเลือกภาคปกติหรือภาคบ่าย');
    if ($v['smode'] !== 'ภาคบ่าย') $v['pgroup'] = '';
    elseif (!in_array($v['pgroup'], ['1', '2'], true)) { if ($must) fail('pgroup', 'กรุณาเลือกกลุ่ม 1 หรือ 2 (ภาคบ่าย)'); $v['pgroup'] = ''; }
    if ($v['purpose'] !== '' && !in_array($v['purpose'], ['study', 'work'], true)) fail('purpose', 'วัตถุประสงค์ไม่ถูกต้อง');
    if ($must && $v['purpose'] === '') fail('purpose', 'กรุณาเลือกวัตถุประสงค์ (ศึกษาต่อ หรือ ทำงาน)');
    if ($must && $v['purpose'] === 'study' && $v['st_at'] === '') fail('st_at', 'กรุณากรอกสถานศึกษาที่จะเรียนต่อ');
    if ($must && $v['purpose'] === 'work' && $v['w_place'] === '') fail('w_place', 'กรุณากรอกชื่อสถานประกอบการ');
    if ($v['purpose'] === 'study') foreach (['w_place', 'w_pos', 'w_addr', 'w_phone'] as $k) $v[$k] = '';
    if ($v['purpose'] === 'work')  foreach (['st_at', 'st_fac', 'st_maj'] as $k) $v[$k] = '';

    $out = []; foreach (EXTRA_MAP as $k => $col) $out[$col] = $v[$k] !== '' ? $v[$k] : null;
    return $out;
}
/** ตรวจสิทธิ์ยื่นขอจบการศึกษา: รหัสตรงกับอีเมล, อยู่ในรายชื่อผู้มีสิทธิ์ (ถ้ามีรายชื่อ), ไม่ยื่นซ้ำในปีการศึกษาเดียวกัน */
function gradChecks(PDO $pdo, string $email, string $sid, ?string $acyear, string $exceptRef = ''): void {
    $local = explode('@', $email)[0] ?? '';
    if (preg_match('/^([0-9]{11}|[0-9]{7})$/', $local) && $local !== $sid)
        fail('studentid', 'รหัสนักศึกษาต้องตรงกับอีเมลที่ล็อกอิน (' . $local . ')');
    try {
        if ((int)$pdo->query('SELECT count(*) FROM eligible_students')->fetchColumn() > 0) {
            $s = $pdo->prepare('SELECT 1 FROM eligible_students WHERE student_id = :s'); $s->execute([':s' => $sid]);
            if (!$s->fetch()) fail('studentid', 'รหัสนักศึกษานี้ไม่อยู่ในรายชื่อผู้มีสิทธิ์ยื่นขอจบการศึกษา กรุณาติดต่อฝ่ายทะเบียน');
        }
    } catch (PDOException $e) { /* ยังไม่ได้รัน student_form3.sql = ไม่จำกัดสิทธิ์ */ }
    $s = $pdo->prepare("SELECT ref_number FROM requests WHERE request_type = :t AND status <> 'rejected' AND ref_number <> :x
                        AND (lower(owner_email) = :e1 OR lower(email) = :e2) AND COALESCE(academic_year,'') = :y LIMIT 1");
    $s->execute([':t' => GRAD_TYPE, ':x' => $exceptRef, ':e1' => $email, ':e2' => $email, ':y' => (string)$acyear]);
    if ($ref = $s->fetchColumn()) fail('reqtype', "คุณได้ยื่นคำขอจบการศึกษาปีการศึกษานี้ไปแล้ว (เลขที่ $ref) สามารถแก้ไขหรือพิมพ์ได้ที่แท็บประวัติคำร้อง");
}

/** เขียนข้อมูลเพิ่มเติมลงคำร้อง (เงื่อนไขเพิ่มเติมใส่ใน $where) */
function saveExtras(PDO $pdo, array $x, string $where, array $whereArgs): int {
    $set = []; $args = $whereArgs; $i = 0;
    foreach ($x as $col => $val) { $set[] = "$col = :x$i"; $args[":x$i"] = $val; $i++; }
    $st = $pdo->prepare('UPDATE requests SET ' . implode(', ', $set) . ' WHERE ' . $where);
    $st->execute($args);
    return $st->rowCount();
}

/* ---------- รูปถ่ายของคำร้องตัวเอง (ใช้แสดงในแบบพิมพ์) ---------- */
if ($action === 'photo') {
    $s = $pdo->prepare('SELECT file_path, status FROM requests WHERE ref_number = :r AND (lower(owner_email) = :e1 OR lower(email) = :e2)');
    $s->execute([':r' => trim($_GET['ref'] ?? ''), ':e1' => $email, ':e2' => $email]);
    $pr = $s->fetch();
    if (!$pr || !printAllowed($pdo, (string)$pr['status'])) out(403, ['success' => false, 'message' => 'ยังไม่ได้รับอนุมัติ']);
    $fp = (string)$pr['file_path'];
    $path = __DIR__ . '/uploads/' . basename($fp);
    $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png'][strtolower(pathinfo($fp, PATHINFO_EXTENSION))] ?? null;
    if (!$mime || !is_file($path)) out(404, ['success' => false, 'message' => 'ไม่พบรูปถ่าย']);
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/* ---------- ดึงข้อมูลคำร้องมาแก้ไข (เจ้าของเท่านั้น และต้องยังรอตรวจสอบ) ---------- */
function ownRequest(PDO $pdo, string $ref, string $email): array {
    $s = $pdo->prepare('SELECT * FROM requests WHERE ref_number = :r AND (lower(owner_email) = :e1 OR lower(email) = :e2)');
    $s->execute([':r' => $ref, ':e1' => $email, ':e2' => $email]);
    $r = $s->fetch();
    if (!$r) out(404, ['success' => false, 'message' => 'ไม่พบคำร้อง']);
    if ($r['status'] !== 'pending') out(409, ['success' => false, 'message' => 'คำร้องนี้เจ้าหน้าที่เริ่มดำเนินการแล้ว ไม่สามารถแก้ไขได้']);
    return $r;
}
if ($action === 'get') {
    $r = ownRequest($pdo, trim($_GET['ref'] ?? ''), $email);
    $row = array_intersect_key($r, array_flip(array_merge(
        ['ref_number','fullname','student_id','edu_level','category','major','phone','request_type','note','file_name'], array_values(EXTRA_MAP))));
    $row['has_photo'] = (bool)preg_match('/\.(jpg|png)$/i', (string)$r['file_path']);
    out(200, ['success' => true, 'row' => $row]);
}

/* ---------- ข้อมูลเต็มของคำร้องตัวเอง (ใช้พิมพ์แบบคำร้อง ได้ทุกสถานะ) ---------- */
if ($action === 'detail') {
    $s = $pdo->prepare('SELECT * FROM requests WHERE ref_number = :r AND (lower(owner_email) = :e1 OR lower(email) = :e2)');
    $s->execute([':r' => trim($_GET['ref'] ?? ''), ':e1' => $email, ':e2' => $email]);
    $r = $s->fetch();
    if (!$r) out(404, ['success' => false, 'message' => 'ไม่พบคำร้อง']);
    if (!printAllowed($pdo, (string)$r['status'])) out(403, ['success' => false, 'message' => 'เจ้าหน้าที่ต้องอนุมัติคำร้องก่อน จึงจะพิมพ์แบบคำร้องได้']);
    $r['has_photo'] = (bool)preg_match('/\.(jpg|png)$/i', (string)$r['file_path']);
    unset($r['file_path'], $r['owner_email'], $r['id']);
    $r['created_at'] = date('d/m/Y H:i', strtotime($r['created_at']));
    $r['verify_key'] = verify_key($pdo, (string)$r['ref_number']);
    out(200, ['success' => true, 'row' => $r]);
}

/* ---------- แก้ไขคำร้องที่ยังรอตรวจสอบ ---------- */
if ($action === 'edit') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['success' => false, 'message' => 'Method not allowed']);
    $f = fn($k) => trim($_POST[$k] ?? '');
    $r = ownRequest($pdo, $f('ref'), $email);
    $fullname = $f('fullname'); $sid = $f('studentid'); $level = $f('level'); $cat = $f('category');
    $major = $f('major'); $phone = $f('phone'); $type = $f('reqtype'); $note = $f('note');
    if ($fullname === '') fail('fullname', 'กรุณากรอกชื่อ-นามสกุล');
    if (!preg_match('/^([0-9]{11}|[0-9]{7})$/', $sid)) fail('studentid', 'รหัสนักศึกษาต้องเป็นตัวเลข 11 หลัก หรือ 7 หลัก');
    if ($level === '' || $cat === '' || $major === '') fail('major', 'กรุณาเลือกระดับ ประเภทวิชา และสาขาวิชา');
    if (!preg_match('/^0[0-9]{9}$/', str_replace('-', '', $phone))) fail('phone', 'กรุณากรอกเบอร์โทรศัพท์ 10 หลักให้ถูกต้อง');
    if ($type === '') fail('reqtype', 'กรุณาเลือกประเภทคำร้อง');
    if (mb_strlen($note) > 1000) fail('note', 'หมายเหตุยาวเกินไป');
    $extras = readExtras($type);
    if ($type === GRAD_TYPE) gradChecks($pdo, $email, $sid, $extras['academic_year'], $r['ref_number']);

    // รูปถ่าย 1.5 นิ้ว: นักศึกษาติดบนแบบคำร้องที่พิมพ์เอง จึงไม่บังคับแนบในระบบ
    $newPath = null; $newName = null; $dir = __DIR__ . '/uploads/';
    $file = $_FILES['file'] ?? null;
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {   // แนบไฟล์ใหม่ = แทนที่ไฟล์เดิม; ไม่แนบ = ใช้ไฟล์เดิม
        if ($file['error'] !== UPLOAD_ERR_OK) fail('file', 'อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่');
        if ($file['size'] > 5 * 1024 * 1024) fail('file', 'ขนาดไฟล์ต้องไม่เกิน 5MB');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? null;
        if (!$ext) fail('file', 'รองรับเฉพาะไฟล์ PDF, JPG, PNG เท่านั้น');
        if ($type === GRAD_TYPE && !in_array($ext, ['jpg', 'png'], true)) fail('file', 'กรุณาแนบรูปถ่าย 1.5 นิ้ว เป็นไฟล์ JPG หรือ PNG');
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $safe = 'req_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . $safe)) fail('file', 'บันทึกไฟล์ไม่สำเร็จ กรุณาลองใหม่');
        $newPath = 'uploads/' . $safe; $newName = $file['name'];
    }
    try {
        // เงื่อนไข status = 'pending' อยู่ใน UPDATE เอง กันกรณีแอดมินเปลี่ยนสถานะระหว่างที่นักศึกษากำลังแก้
        $sql = "UPDATE requests SET fullname=:fn, student_id=:sid, edu_level=:lv, category=:cat, major=:mj, phone=:ph,
                request_type=:rt, note=:nt, file_name=COALESCE(:fname, file_name), file_path=COALESCE(:fpath, file_path), updated_at=now()%s
                WHERE id=:id AND status='pending'";
        $args = [':fn' => $fullname, ':sid' => $sid, ':lv' => $level, ':cat' => $cat, ':mj' => $major, ':ph' => $phone,
                 ':rt' => $type, ':nt' => $note !== '' ? $note : null, ':fname' => $newName, ':fpath' => $newPath, ':id' => $r['id']];
        try { $st = $pdo->prepare(sprintf($sql, ', edited_at=now()')); $st->execute($args); }
        catch (PDOException $e) {   // ยังไม่ได้รัน student_edit.sql (ไม่มีคอลัมน์ edited_at) ก็ให้แก้ไขได้ตามปกติ
            if ($e->getCode() !== '42703') throw $e;
            $st = $pdo->prepare(sprintf($sql, '')); $st->execute($args);
        }
        if ($st->rowCount() > 0) saveExtras($pdo, $extras, "id = :id AND status = 'pending'", [':id' => $r['id']]);
        if ($st->rowCount() === 0) { if ($newPath) @unlink(__DIR__ . '/' . $newPath); out(409, ['success' => false, 'message' => 'เจ้าหน้าที่เริ่มดำเนินการแล้ว ไม่สามารถแก้ไขได้']); }
    } catch (PDOException $e) {
        if ($newPath) @unlink(__DIR__ . '/' . $newPath);
        out(500, ['success' => false, 'message' => 'บันทึกการแก้ไขไม่สำเร็จ (ตรวจว่าได้รัน student_form2.sql แล้ว)']);
    }
    if ($newPath && !empty($r['file_path']) && preg_match('#^uploads/[A-Za-z0-9_.-]+$#', $r['file_path'])) @unlink(__DIR__ . '/' . $r['file_path']);
    out(200, ['success' => true, 'ref_number' => $r['ref_number']]);
}

if ($action === 'submit') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['success' => false, 'message' => 'Method not allowed']);
    $f = fn($k) => trim($_POST[$k] ?? '');
    $fullname = $f('fullname'); $sid = $f('studentid'); $level = $f('level'); $cat = $f('category');
    $major = $f('major'); $phone = $f('phone'); $type = $f('reqtype'); $note = $f('note');

    if ($fullname === '') fail('fullname', 'กรุณากรอกชื่อ-นามสกุล');
    if (!preg_match('/^([0-9]{11}|[0-9]{7})$/', $sid)) fail('studentid', 'รหัสนักศึกษาต้องเป็นตัวเลข 11 หลัก หรือ 7 หลัก');
    if ($level === '' || $cat === '' || $major === '') fail('major', 'กรุณาเลือกระดับ ประเภทวิชา และสาขาวิชา');
    if (!preg_match('/^0[0-9]{9}$/', str_replace('-', '', $phone))) fail('phone', 'กรุณากรอกเบอร์โทรศัพท์ 10 หลักให้ถูกต้อง');
    if ($type !== GRAD_TYPE) fail('reqtype', 'ขณะนี้เปิดรับเฉพาะคำร้องขอจบการศึกษา');
    $extras = readExtras($type);
    if ($type === GRAD_TYPE) gradChecks($pdo, $email, $sid, $extras['academic_year']);
    if (!in_array($_POST['confirm'] ?? '', ['1', 'on', 'true'], true)) fail('confirm', 'กรุณายืนยันว่าข้อมูลเป็นความจริง');

    // ไฟล์แนบไม่บังคับ (รูปถ่าย 1.5 นิ้ว นักศึกษาติดบนแบบคำร้องที่พิมพ์เอง) — ถ้ามีแนบมาก็ยังรับไว้
    $file = $_FILES['file'] ?? null; $safe = null; $dir = __DIR__ . '/uploads/';
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK) fail('file', 'อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่');
        if ($file['size'] > 5 * 1024 * 1024) fail('file', 'ขนาดไฟล์ต้องไม่เกิน 5MB');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$mime] ?? null;
        if (!$ext) fail('file', 'รองรับเฉพาะไฟล์ PDF, JPG, PNG เท่านั้น');
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $safe = 'req_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . $safe)) fail('file', 'บันทึกไฟล์ไม่สำเร็จ กรุณาลองใหม่');
    }

    $ref = 'REQ' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    try {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO requests (ref_number, fullname, student_id, edu_level, category, major, phone, email, owner_email, request_type, note, file_name, file_path)
                       VALUES (:ref,:fn,:sid,:lv,:cat,:mj,:ph,:em,:em2,:rt,:nt,:fname,:fpath)')
            ->execute([':ref' => $ref, ':fn' => $fullname, ':sid' => $sid, ':lv' => $level, ':cat' => $cat, ':mj' => $major,
                       ':ph' => $phone, ':em' => $email, ':em2' => $email, ':rt' => $type, ':nt' => $note !== '' ? $note : null,
                       ':fname' => $safe ? $file['name'] : null, ':fpath' => $safe ? 'uploads/' . $safe : null]);
        saveExtras($pdo, $extras, 'ref_number = :ref', [':ref' => $ref]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($safe) @unlink($dir . $safe);
        out(500, ['success' => false, 'message' => 'บันทึกข้อมูลไม่สำเร็จ (ตรวจว่าได้รัน student_setup.sql และ student_form2.sql แล้ว)']);
    }
    out(200, ['success' => true, 'ref_number' => $ref]);
}

out(400, ['success' => false, 'message' => 'Unknown action']);
