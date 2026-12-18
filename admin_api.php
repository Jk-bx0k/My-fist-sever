<?php
// ไม่ให้ข้อความเตือนของ PHP ปนกับ JSON ที่ส่งกลับ (ยังบันทึกลง error log ตามปกติ)
ini_set('display_errors', '0');
// ถ้า PHP พังกลางทาง (เช่น ไม่ได้เปิด extension หรือไฟล์หาย) ให้ตอบเป็น JSON ที่บอกสาเหตุ
// รายละเอียดแสดงเฉพาะตอนเปิดจากเครื่องตัวเอง (localhost) เพื่อไม่ให้คนนอกเห็นข้อมูลภายใน
register_shutdown_function(function () {
    $e = error_get_last();
    if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
    $local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && empty($_SERVER['HTTP_CF_CONNECTING_IP']);
    $msg = $e['message'];
    $hint = '';
    if (stripos($msg, 'curl_') !== false) $hint = ' → เปิด extension=curl ใน php.ini แล้วรีสตาร์ท Apache';
    elseif (stripos($msg, 'could not find driver') !== false || stripos($msg, 'pgsql') !== false) $hint = ' → เปิด extension=pdo_pgsql และ extension=pgsql ใน php.ini แล้วรีสตาร์ท Apache';
    elseif (stripos($msg, 'Failed opening required') !== false) $hint = ' → มีไฟล์หายไปจากโฟลเดอร์ cmt-request';
    elseif (stripos($msg, 'finfo') !== false) $hint = ' → เปิด extension=fileinfo ใน php.ini';
    elseif (stripos($msg, 'mb_') !== false) $hint = ' → เปิด extension=mbstring ใน php.ini';
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode(['success' => false, 'message' => $local ? ('ระบบขัดข้อง: ' . strtok($msg, "\n") . $hint) : 'ระบบขัดข้อง กรุณาแจ้งฝ่ายทะเบียน'], JSON_UNESCAPED_UNICODE);
});
// admin_api.php — API หลังบ้านสำหรับเจ้าหน้าที่ (login / รายการคำร้อง / เปลี่ยนสถานะ / แนบไฟล์ผลลัพธ์ / ดูไฟล์แนบ)
// ตั้งค่า: ADMIN_USER และ ADMIN_PASS_HASH เป็น Environment Variable (ดูวิธีสร้าง hash ในคู่มือ)

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/verify_lib.php';
date_default_timezone_set('Asia/Bangkok');

$ADMIN_USER = getenv('ADMIN_USER') ?: 'admin';
// hash รหัสแอดมิน: ใช้ Environment Variable หรือไฟล์ admin_secret.php (ดู admin_secret.example.php) — ไฟล์นี้จะไม่ถูกเขียนทับเวลาอัปเดตระบบ
$ADMIN_HASH = getenv('ADMIN_PASS_HASH') ?: (is_file(__DIR__ . '/admin_secret.php') ? (string)(require __DIR__ . '/admin_secret.php') : '');
const STATUSES = ['pending', 'processing', 'approved', 'rejected'];

function out(int $code, array $data): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function requireAdmin(bool $post = true): void {
    if (empty($_SESSION['admin'])) out(401, ['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);
    if ($post) {
        $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals($_SESSION['csrf'] ?? '', $t)) out(403, ['success' => false, 'message' => 'โทเค็นไม่ถูกต้อง กรุณารีเฟรชหน้า']);
    }
}
function findRequest(PDO $pdo, int $id): array {
    $s = $pdo->prepare('SELECT * FROM requests WHERE id = :id');
    $s->execute([':id' => $id]);
    $r = $s->fetch();
    if (!$r) out(404, ['success' => false, 'message' => 'ไม่พบคำร้อง']);
    return $r;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

/* ---------- เข้าสู่ระบบ (ล็อกต่อ IP: ผิด 5 ครั้ง รอ 15 นาที) ---------- */
if ($action === 'login') {
    if ($ADMIN_HASH === '') out(500, ['success' => false, 'message' => 'ยังไม่ได้ตั้งค่า ADMIN_PASS_HASH บนเซิร์ฟเวอร์']);
    $lock = sys_get_temp_dir() . '/cmt_admin_' . sha1($_SERVER['REMOTE_ADDR'] ?? '') . '.json';
    $st = is_file($lock) ? (json_decode((string)@file_get_contents($lock), true) ?: ['n' => 0, 't' => time()]) : ['n' => 0, 't' => time()];
    if (time() - $st['t'] > 900) $st = ['n' => 0, 't' => time()];
    if ($st['n'] >= 5) out(429, ['success' => false, 'message' => 'ลองผิดหลายครั้ง กรุณารอ 15 นาที']);

    $u = trim($_POST['username'] ?? ''); $p = $_POST['password'] ?? '';
    if (hash_equals($ADMIN_USER, $u) && password_verify($p, $ADMIN_HASH)) {
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        @unlink($lock);
        out(200, ['success' => true, 'csrf' => $_SESSION['csrf']]);
    }
    $st['n']++;
    @file_put_contents($lock, json_encode($st), LOCK_EX);
    out(401, ['success' => false, 'message' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง']);
}
if ($action === 'logout') { $_SESSION = []; session_destroy(); out(200, ['success' => true]); }
if ($action === 'me') {
    out(200, ['success' => true, 'logged_in' => !empty($_SESSION['admin']), 'csrf' => $_SESSION['csrf'] ?? null]);
}

/** ตัวกรองกลุ่ม: ปีการศึกษา / ระดับชั้น / สาขาวิชา (ใช้กับรายการ, Excel และแดชบอร์ด) */
function groupFilter(): array {
    $where = []; $args = [];
    $year = trim($_GET['year'] ?? ''); $level = trim($_GET['level'] ?? ''); $major = trim($_GET['major'] ?? '');
    if ($year === '-')        $where[] = "coalesce(academic_year, '') = ''";
    elseif ($year !== '')     { $where[] = 'academic_year = :gy'; $args[':gy'] = $year; }
    if ($level === '-')       $where[] = "coalesce(edu_level, '') = ''";
    elseif ($level !== '')    { $where[] = 'edu_level = :gl'; $args[':gl'] = $level; }
    if ($major === '-')       $where[] = "coalesce(major, '') = ''";
    elseif ($major !== '')    { $where[] = 'major = :gm'; $args[':gm'] = $major; }
    return [$where, $args];
}
function whereSql(array $w): string { return $w ? 'WHERE ' . implode(' AND ', $w) : ''; }

/** เงื่อนไขค้นหา/กรองที่ใช้ร่วมกันระหว่างรายการและการส่งออก Excel */
function listFilter(): array {
    [$where, $args] = groupFilter();
    $status = $_GET['status'] ?? '';
    $q = trim($_GET['q'] ?? '');
    $type = trim($_GET['type'] ?? '');
    if (in_array($status, STATUSES, true)) { $where[] = 'status = :st'; $args[':st'] = $status; }
    if ($type !== '') { $where[] = 'request_type = :rt'; $args[':rt'] = $type; }
    if ($q !== '') {
        $where[] = '(ref_number ILIKE :q1 OR fullname ILIKE :q2 OR student_id LIKE :q3)';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $args[':q1'] = $like; $args[':q2'] = $like; $args[':q3'] = $like;
    }
    return [whereSql($where), $args];
}

/** ตัวเลือกของตัวกรอง พร้อมจำนวน */
function facets(PDO $pdo): array {   // ปี / ระดับ / สาขา พร้อมจำนวน — คำสั่งเดียว
    $r = $pdo->query("SELECT
      (SELECT coalesce(json_agg(x ORDER BY x.v DESC), '[]') FROM (SELECT coalesce(nullif(academic_year, ''), '-') v, count(*) n FROM requests GROUP BY 1) x) AS years,
      (SELECT coalesce(json_agg(x ORDER BY x.v), '[]') FROM (SELECT coalesce(nullif(edu_level, ''), '-') v, count(*) n FROM requests GROUP BY 1) x) AS levels,
      (SELECT coalesce(json_agg(x ORDER BY x.v), '[]') FROM (SELECT coalesce(nullif(major, ''), '-') v, coalesce(edu_level, '') AS level, count(*) n FROM requests GROUP BY 1, 2) x) AS majors")->fetch();
    return ['years' => json_decode($r['years'], true), 'levels' => json_decode($r['levels'], true), 'majors' => json_decode($r['majors'], true)];
}

/* ---------- ส่งออกข้อมูลทั้งหมดตามตัวกรอง (หน้าเว็บนำไปสร้างไฟล์ Excel) ---------- */
if ($action === 'export') {
    requireAdmin(false);
    [$w, $args] = listFilter();
    $s = $pdo->prepare("SELECT * FROM requests $w ORDER BY created_at ASC LIMIT 5000");
    $s->execute($args);
    $rows = $s->fetchAll();
    foreach ($rows as &$r) {
        unset($r['file_path'], $r['owner_email']);
        foreach (['created_at', 'updated_at', 'edited_at'] as $c)
            if (!empty($r[$c])) $r[$c] = date('d/m/Y H:i', strtotime($r[$c]));
    }
    unset($r);
    out(200, ['success' => true, 'rows' => $rows]);
}

/* ---------- รวมรายการ + สถิติแดชบอร์ดในคำขอเดียว (เร็วกว่าเรียกแยก) ---------- */
if ($action === 'overview') {
    requireAdmin(false);
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 15;
    [$w, $args] = listFilter();
    // 1) แถวในหน้านี้ + จำนวนทั้งหมด ในคำสั่งเดียว
    $s = $pdo->prepare("SELECT *, count(*) OVER () AS _total FROM requests $w ORDER BY created_at DESC LIMIT $per OFFSET " . (($page - 1) * $per));
    $s->execute($args);
    $rows = $s->fetchAll();
    $total = $rows ? (int)$rows[0]['_total'] : 0;
    if (!$rows && $page > 1) {   // หน้าเกิน (เช่น หลังลบ) — นับใหม่
        $c = $pdo->prepare("SELECT count(*) FROM requests $w"); $c->execute($args); $total = (int)$c->fetchColumn();
    }
    foreach ($rows as &$r) {
        unset($r['_total']);
        $r['has_result'] = preg_match('/^[A-Z0-9]{4,30}$/', $r['ref_number']) && is_file(__DIR__ . "/results/{$r['ref_number']}.pdf");
        $r['has_file'] = !empty($r['file_path']);
        $r['verify_key'] = verify_key($pdo, (string)$r['ref_number']);
        $r['created_at'] = date('d/m/Y H:i', strtotime($r['created_at']));
        $r['edited_at'] = !empty($r['edited_at']) ? date('d/m/Y H:i', strtotime($r['edited_at'])) : null;
        unset($r['file_path']);
    }
    unset($r);
    // 2) สถิติทั้งหมดของกลุ่มที่เลือก (ปี/ระดับ/สาขา) ในคำสั่งเดียว
    [$gw, $ga] = groupFilter();
    $sql = "WITH f AS (SELECT status, major, created_at, updated_at FROM requests " . whereSql($gw) . ")
      SELECT
        (SELECT coalesce(json_object_agg(status, n), '{}') FROM (SELECT status, count(*) n FROM f GROUP BY status) x) AS st,
        (SELECT count(*) FROM f WHERE (created_at AT TIME ZONE 'Asia/Bangkok')::date = (now() AT TIME ZONE 'Asia/Bangkok')::date) AS today,
        (SELECT round(avg(extract(epoch FROM (updated_at - created_at)) / 3600)::numeric, 1) FROM f
           WHERE status IN ('approved','rejected') AND updated_at > created_at) AS avg_h,
        (SELECT coalesce(json_agg(x), '[]') FROM (SELECT coalesce(nullif(major, ''), 'ไม่ระบุ') AS name, count(*) n FROM f GROUP BY 1 ORDER BY n DESC LIMIT 8) x) AS majors,
        (SELECT coalesce(json_object_agg(d, n), '{}') FROM (SELECT to_char((created_at AT TIME ZONE 'Asia/Bangkok')::date, 'YYYY-MM-DD') d, count(*) n
           FROM f WHERE created_at >= now() - interval '30 days' GROUP BY 1) x) AS days";
    $q = $pdo->prepare($sql); $q->execute($ga); $g = $q->fetch();
    $st = json_decode((string)$g['st'], true) ?: [];
    $counts = array_fill_keys(STATUSES, 0);
    foreach ($st as $k => $n) $counts[$k] = (int)$n;
    $days = json_decode((string)$g['days'], true) ?: [];
    $daily = [];
    for ($i = 29; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $daily[] = ['d' => $d, 'n' => (int)($days[$d] ?? 0)]; }
    $majors = array_map(fn($m) => ['name' => preg_replace('/^สาขาวิชา/u', '', $m['name']), 'n' => (int)$m['n']], json_decode((string)$g['majors'], true) ?: []);
    $out = ['success' => true, 'rows' => $rows, 'total' => $total, 'pages' => (int)ceil($total / $per), 'counts' => $counts,
            'stats' => ['status' => $st, 'today' => (int)$g['today'], 'avg_hours' => $g['avg_h'] === null ? null : (float)$g['avg_h'], 'daily' => $daily, 'majors' => $majors]];
    // 3) ตัวเลือกตัวกรอง/ประเภท — ขอเฉพาะตอนเปิดหน้า หรือหลังข้อมูลเปลี่ยน
    if (!empty($_GET['meta'])) {
        $types = [];
        foreach ($pdo->query("SELECT request_type, count(*) n FROM requests WHERE request_type IS NOT NULL AND request_type <> '' GROUP BY request_type ORDER BY n DESC") as $r) $types[] = ['name' => $r['request_type'], 'n' => (int)$r['n']];
        $out['types'] = $types;
        $out['facets'] = facets($pdo);
    }
    out(200, $out);
}

/* ---------- สถิติสำหรับแดชบอร์ด ---------- */
if ($action === 'stats') {
    requireAdmin(false);
    [$gw, $ga] = groupFilter();
    $q = function (string $sql, array $extra = []) use ($pdo, $gw, $ga) {   // ใส่ตัวกรองกลุ่มให้ทุกคำสั่ง
        $w = whereSql(array_merge($gw, $extra));
        $st = $pdo->prepare(str_replace('{W}', $w, $sql)); $st->execute($ga); return $st;
    };
    $days = [];
    foreach ($q("SELECT to_char((created_at AT TIME ZONE 'Asia/Bangkok')::date, 'YYYY-MM-DD') d, count(*) n FROM requests {W} GROUP BY 1 ORDER BY 1",
                ["created_at >= now() - interval '30 days'"]) as $r) $days[$r['d']] = (int)$r['n'];
    $daily = [];
    for ($i = 29; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $daily[] = ['d' => $d, 'n' => $days[$d] ?? 0]; }
    $majors = [];
    foreach ($q("SELECT coalesce(nullif(major, ''), 'ไม่ระบุ') m, count(*) n FROM requests {W} GROUP BY 1 ORDER BY n DESC LIMIT 8") as $r)
        $majors[] = ['name' => preg_replace('/^สาขาวิชา/u', '', $r['m']), 'n' => (int)$r['n']];
    $levels = [];
    foreach ($q("SELECT coalesce(nullif(edu_level, ''), 'ไม่ระบุ') l, count(*) n FROM requests {W} GROUP BY 1 ORDER BY n DESC") as $r)
        $levels[] = ['name' => $r['l'], 'n' => (int)$r['n']];
    $status = [];
    foreach ($q('SELECT status, count(*) n FROM requests {W} GROUP BY status') as $r) $status[$r['status']] = (int)$r['n'];
    $today = (int)$q("SELECT count(*) FROM requests {W}", ["(created_at AT TIME ZONE 'Asia/Bangkok')::date = (now() AT TIME ZONE 'Asia/Bangkok')::date"])->fetchColumn();
    $avgH = $q("SELECT round(avg(extract(epoch FROM (updated_at - created_at)) / 3600)::numeric, 1) FROM requests {W}", ["status IN ('approved','rejected')", 'updated_at > created_at'])->fetchColumn();
    out(200, ['success' => true, 'daily' => $daily, 'majors' => $majors, 'levels' => $levels, 'status' => $status, 'today' => $today, 'avg_hours' => ($avgH === null || $avgH === false) ? null : (float)$avgH]);
}

/* ---------- รายการคำร้อง + สรุปจำนวน ---------- */
if ($action === 'list') {
    requireAdmin(false);
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 15;
    [$w, $args] = listFilter();

    $c = $pdo->prepare("SELECT count(*) FROM requests $w"); $c->execute($args);
    $total = (int)$c->fetchColumn();

    $s = $pdo->prepare("SELECT * FROM requests $w ORDER BY created_at DESC LIMIT $per OFFSET " . (($page - 1) * $per));
    $s->execute($args);
    $rows = $s->fetchAll();
    foreach ($rows as &$r) {
        $r['has_result'] = preg_match('/^[A-Z0-9]{4,30}$/', $r['ref_number']) && is_file(__DIR__ . "/results/{$r['ref_number']}.pdf");
        $r['has_file'] = !empty($r['file_path']);
        $r['verify_key'] = verify_key($pdo, (string)$r['ref_number']);
        $r['created_at'] = date('d/m/Y H:i', strtotime($r['created_at']));
        $r['edited_at'] = !empty($r['edited_at']) ? date('d/m/Y H:i', strtotime($r['edited_at'])) : null;
        unset($r['file_path']);
    }
    unset($r); // สำคัญ: ตัด reference ไม่ให้ foreach ด้านล่างเขียนทับแถวสุดท้าย
    $counts = array_fill_keys(STATUSES, 0);
    [$gw, $ga] = groupFilter();   // จำนวนแต่ละสถานะ ตามปี/ระดับ/สาขาที่เลือก
    $cs = $pdo->prepare('SELECT status, count(*) n FROM requests ' . whereSql($gw) . ' GROUP BY status'); $cs->execute($ga);
    foreach ($cs as $r) $counts[$r['status']] = (int)$r['n'];

    $types = [];
    foreach ($pdo->query("SELECT request_type, count(*) n FROM requests WHERE request_type IS NOT NULL AND request_type <> '' GROUP BY request_type ORDER BY n DESC") as $r) $types[] = ['name' => $r['request_type'], 'n' => (int)$r['n']];

    out(200, ['success' => true, 'rows' => $rows, 'total' => $total, 'pages' => (int)ceil($total / $per), 'counts' => $counts, 'types' => $types, 'facets' => facets($pdo)]);
}

/* ---------- ลบคำร้อง (ลบข้อมูล + รูปถ่าย + ไฟล์ผลลัพธ์) ---------- */
if ($action === 'delete') {
    requireAdmin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['success' => false, 'message' => 'Method not allowed']);
    $r = findRequest($pdo, (int)($_POST['id'] ?? 0));
    if (strtoupper(trim($_POST['confirm_ref'] ?? '')) !== strtoupper((string)$r['ref_number']))
        out(422, ['success' => false, 'message' => 'เลขที่คำร้องที่ยืนยันไม่ตรงกัน']);
    $d = $pdo->prepare('DELETE FROM requests WHERE id = :id');
    $d->execute([':id' => $r['id']]);
    if ($d->rowCount() === 0) out(404, ['success' => false, 'message' => 'ไม่พบคำร้อง (อาจถูกลบไปแล้ว)']);
    $fp = (string)($r['file_path'] ?? '');
    if (preg_match('#^uploads/[A-Za-z0-9_.-]+$#', $fp)) @unlink(__DIR__ . '/' . $fp);
    if (preg_match('/^[A-Z0-9]{4,30}$/', (string)$r['ref_number'])) @unlink(__DIR__ . "/results/{$r['ref_number']}.pdf");
    error_log("cmt-request: admin deleted request {$r['ref_number']} ({$r['student_id']})");
    out(200, ['success' => true, 'ref_number' => $r['ref_number']]);
}

/* ---------- เปลี่ยนสถานะ + หมายเหตุ ---------- */
if ($action === 'update') {
    requireAdmin();
    $id = (int)($_POST['id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $note = trim($_POST['status_note'] ?? '');
    if (!in_array($status, STATUSES, true)) out(422, ['success' => false, 'message' => 'สถานะไม่ถูกต้อง']);
    if (mb_strlen($note) > 500) out(422, ['success' => false, 'message' => 'หมายเหตุยาวเกิน 500 ตัวอักษร']);
    $r = findRequest($pdo, $id);
    if ($status === 'rejected' && $note === '') out(422, ['success' => false, 'message' => 'กรุณาระบุเหตุผลที่ไม่อนุมัติ']);
    $oldStatus = (string)$r['status'];
    $oldNote   = (string)($r['status_note'] ?? '');
    $pdo->prepare('UPDATE requests SET status = :s, status_note = :n WHERE id = :id')
        ->execute([':s' => $status, ':n' => $note !== '' ? $note : null, ':id' => $id]);
    $hasResult = is_file(__DIR__ . "/results/{$r['ref_number']}.pdf");

    /* ---------- แจ้งนักศึกษาทางอีเมล (ไม่ทำให้การบันทึกสถานะล้มเหลวถ้าส่งอีเมลไม่สำเร็จ) ---------- */
    $mail = null;
    if (($_POST['notify'] ?? '') === '1') {
        $to = trim((string)(($r['owner_email'] ?? '') ?: ($r['email'] ?? '')));
        if ($status === 'pending')                                     $mail = ['sent' => false, 'message' => 'สถานะ "รอตรวจสอบ" ไม่ส่งอีเมลแจ้ง'];
        elseif ($status === $oldStatus && $note === $oldNote)          $mail = ['sent' => false, 'message' => 'สถานะและหมายเหตุไม่เปลี่ยน จึงไม่ส่งอีเมลซ้ำ'];
        elseif ($to === '')                                            $mail = ['sent' => false, 'message' => 'คำร้องนี้ไม่มีอีเมลผู้ยื่น จึงส่งแจ้งไม่ได้'];
        else {
            require_once __DIR__ . '/mail_helper.php';
            [$subject, $html] = build_status_mail($r, $status, $note, $hasResult);
            [$ok, $err] = send_mail($to, $subject, $html);
            $mail = ['sent' => $ok, 'to' => $to, 'message' => $ok ? "ส่งอีเมลแจ้งไปที่ $to แล้ว" : "ส่งอีเมลไม่สำเร็จ: $err"];
        }
    }
    out(200, ['success' => true, 'mail' => $mail,
              'warning' => ($status === 'approved' && !$hasResult && ($r['request_type'] ?? '') !== 'ขอจบการศึกษา') ? 'อนุมัติแล้ว แต่ยังไม่ได้แนบไฟล์เอกสารให้ดาวน์โหลด' : null]);
}

/* ---------- รายชื่อนักศึกษาที่มีสิทธิ์ยื่นขอจบการศึกษา (ว่าง = ไม่จำกัด) ---------- */
if ($action === 'eligible_get') {
    requireAdmin(false);
    try { $n = (int)$pdo->query('SELECT count(*) FROM eligible_students')->fetchColumn(); }
    catch (PDOException $e) { out(500, ['success' => false, 'message' => 'ยังไม่ได้รัน student_form3.sql ใน Supabase']); }
    out(200, ['success' => true, 'count' => $n]);
}
if ($action === 'eligible_set') {
    requireAdmin();
    $rows = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)($_POST['list'] ?? '')) as $line) {
        if (preg_match('/^\s*"?([0-9]{11}|[0-9]{7})(?![0-9])"?\s*[,;\t ]?\s*(.*?)\s*$/u', $line, $m)) $rows[$m[1]] = trim($m[2], " \t\",;");
    }
    if (count($rows) > 5000) out(422, ['success' => false, 'message' => 'รายชื่อเกิน 5,000 รายการ']);
    try {
        $pdo->beginTransaction();
        $pdo->exec('DELETE FROM eligible_students');
        $ins = $pdo->prepare('INSERT INTO eligible_students (student_id, full_name) VALUES (:s, :n)');
        foreach ($rows as $sid => $name) $ins->execute([':s' => (string)$sid, ':n' => $name !== '' ? mb_substr($name, 0, 150) : null]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(500, ['success' => false, 'message' => 'บันทึกรายชื่อไม่สำเร็จ (ตรวจว่าได้รัน student_form3.sql แล้ว)']);
    }
    out(200, ['success' => true, 'count' => count($rows)]);
}

/* ---------- ตั้งค่าระบบ: ต้องอนุมัติก่อนนักศึกษาจึงจะพิมพ์แบบคำร้องได้ ---------- */
if ($action === 'settings_get') {
    requireAdmin(false);
    $v = '0';
    try { $s = $pdo->prepare("SELECT value FROM app_settings WHERE key = 'require_print_approval'"); $s->execute(); $x = $s->fetchColumn(); if ($x !== false) $v = (string)$x; }
    catch (PDOException $e) { out(500, ['success' => false, 'message' => 'ยังไม่ได้รัน student_form4.sql ใน Supabase']); }
    out(200, ['success' => true, 'require_print_approval' => $v === '1']);
}
if ($action === 'settings_set') {
    requireAdmin();
    $v = ($_POST['require_print_approval'] ?? '') === '1' ? '1' : '0';
    try {
        $pdo->prepare("INSERT INTO app_settings (key, value) VALUES ('require_print_approval', :v) ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value")->execute([':v' => $v]);
    } catch (PDOException $e) { out(500, ['success' => false, 'message' => 'บันทึกไม่สำเร็จ (ตรวจว่าได้รัน student_form4.sql แล้ว)']); }
    out(200, ['success' => true, 'require_print_approval' => $v === '1']);
}

/* ---------- ส่งอีเมลทดสอบ (ใช้ตรวจว่าตั้งค่า SMTP ถูกต้อง) ---------- */
if ($action === 'test_mail') {
    requireAdmin();
    $to = trim($_POST['to'] ?? '');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) out(422, ['success' => false, 'message' => 'อีเมลไม่ถูกต้อง']);
    require_once __DIR__ . '/mail_helper.php';
    [$ok, $err] = send_mail($to, '[ระบบคำร้องออนไลน์] ทดสอบการส่งอีเมล',
        '<p style="font-family:Tahoma,Arial,sans-serif">นี่คืออีเมลทดสอบจากระบบคำร้องออนไลน์ หากคุณเห็นข้อความนี้ แสดงว่าการตั้งค่าส่งอีเมลถูกต้องแล้ว</p>');
    out($ok ? 200 : 500, ['success' => $ok, 'message' => $ok ? "ส่งอีเมลทดสอบไปที่ $to แล้ว" : $err]);
}

/* ---------- แนบไฟล์ PDF ผลลัพธ์ (ชื่อไฟล์ = เลขที่คำร้อง.pdf) ---------- */
if ($action === 'upload_result') {
    requireAdmin();
    $r = findRequest($pdo, (int)($_POST['id'] ?? 0));
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) out(422, ['success' => false, 'message' => 'กรุณาเลือกไฟล์']);
    if ($f['size'] > 10 * 1024 * 1024) out(422, ['success' => false, 'message' => 'ไฟล์ต้องไม่เกิน 10MB']);
    if ((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) !== 'application/pdf') out(422, ['success' => false, 'message' => 'รองรับเฉพาะไฟล์ PDF']);
    if (!preg_match('/^[A-Z0-9]{4,30}$/', $r['ref_number'])) out(500, ['success' => false, 'message' => 'เลขที่คำร้องผิดรูปแบบ']);
    $dir = __DIR__ . '/results/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    if (!move_uploaded_file($f['tmp_name'], $dir . $r['ref_number'] . '.pdf')) out(500, ['success' => false, 'message' => 'บันทึกไฟล์ไม่สำเร็จ']);
    out(200, ['success' => true]);
}

/* ---------- ดูไฟล์แนบของนักศึกษา / ไฟล์ผลลัพธ์ (ผ่าน PHP เท่านั้น) ---------- */
if ($action === 'file') {
    requireAdmin(false);
    $r = findRequest($pdo, (int)($_GET['id'] ?? 0));
    if (($_GET['kind'] ?? '') === 'result') {
        if (!preg_match('/^[A-Z0-9]{4,30}$/', $r['ref_number'])) exit;
        $path = __DIR__ . "/results/{$r['ref_number']}.pdf";
    } else {
        $path = __DIR__ . '/uploads/' . basename((string)$r['file_path']);
    }
    if (!is_file($path)) out(404, ['success' => false, 'message' => 'ไม่พบไฟล์']);
    header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
    header('Content-Disposition: inline; filename="' . $r['ref_number'] . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

out(400, ['success' => false, 'message' => 'Unknown action']);
