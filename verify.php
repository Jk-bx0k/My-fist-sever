<?php
// verify.php — หน้าตรวจสอบแบบคำร้องจาก QR Code (เปิดได้โดยไม่ต้องล็อกอิน แสดงข้อมูลเท่าที่จำเป็น)
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/verify_lib.php';
date_default_timezone_set('Asia/Bangkok');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function maskWord(string $w): string {
    $n = mb_strlen($w, 'UTF-8');
    if ($n <= 2) return $w;
    return mb_substr($w, 0, 2, 'UTF-8') . str_repeat('•', min(6, $n - 2));
}
function maskName(string $name): string {
    $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) return '-';
    $out = [$parts[0]];                     // ชื่อจริงแสดงเต็ม นามสกุลปิดบางส่วน
    foreach (array_slice($parts, 1) as $p) $out[] = maskWord($p);
    return implode(' ', $out);
}
function thDate($ts): string {
    $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $t = strtotime((string)$ts);
    return $t ? date('j', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . (date('Y', $t) + 543) . ' ' . date('H:i', $t) . ' น.' : '-';
}

$ref = strtoupper(trim($_GET['ref'] ?? ''));
$key = strtolower(trim($_GET['k'] ?? ''));
$row = null;
if (preg_match('/^REQ[0-9A-Z]{4,20}$/', $ref) && preg_match('/^[0-9a-f]{16}$/', $key)
    && hash_equals(verify_key($pdo, $ref), $key)) {
    $s = $pdo->prepare('SELECT ref_number, fullname, student_id, request_type, edu_level, major, status, created_at, updated_at FROM requests WHERE ref_number = :r');
    $s->execute([':r' => $ref]);
    $row = $s->fetch() ?: null;
}
$ST = [
    'pending'    => ['รอตรวจสอบ', '#b7791f', '#fdf3dc', '⏳'],
    'processing' => ['กำลังดำเนินการ', '#2563eb', '#e3ecff', '🔄'],
    'approved'   => ['อนุมัติแล้ว', '#15803d', '#dcf5e4', '✅'],
    'rejected'   => ['ไม่อนุมัติ', '#b91c1c', '#fde2e2', '⛔'],
];
if (!$row) http_response_code(404);
$st = $row ? ($ST[$row['status']] ?? [$row['status'], '#444', '#eee', '•']) : null;
$sid = $row ? (string)$row['student_id'] : '';
$sidMasked = strlen($sid) > 4 ? str_repeat('•', strlen($sid) - 4) . substr($sid, -4) : $sid;
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ตรวจสอบแบบคำร้อง | วิทยาลัยเทคโนโลยีชลบุรี</title>
<link rel="icon" type="image/png" href="cmt-logo.png">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;font-family:Kanit,Tahoma,sans-serif;color:#2b1214;background:radial-gradient(1200px 600px at 10% -10%,#c0262d 0,#7a0f14 45%,#3d0709 100%);display:flex;align-items:center;justify-content:center;padding:24px 16px}
.card{width:100%;max-width:440px;background:#fff;border-radius:24px;box-shadow:0 30px 80px rgba(0,0,0,.35);overflow:hidden;animation:up .6s cubic-bezier(.2,.8,.2,1)}
@keyframes up{from{opacity:0;transform:translateY(24px) scale(.98)}to{opacity:1;transform:none}}
.top{padding:22px 22px 18px;text-align:center;background:linear-gradient(180deg,#fff5f5,#fff)}
.top img{width:64px;height:64px}
.top h1{font-size:17px;margin:8px 0 2px;font-weight:600}
.top p{margin:0;font-size:13px;color:#8a6a6c}
.seal{margin:16px auto 4px;width:86px;height:86px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:40px;position:relative}
.seal::after{content:"";position:absolute;inset:-6px;border-radius:50%;border:2px dashed currentColor;opacity:.35;animation:spin 14s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.badge{display:inline-block;padding:6px 16px;border-radius:999px;font-weight:600;font-size:15px;margin-top:6px}
dl{margin:0;padding:6px 22px 18px}
dl div{display:flex;justify-content:space-between;gap:12px;padding:11px 0;border-bottom:1px dashed #eedede;font-size:14px}
dl div:last-child{border:0}
dt{color:#8a6a6c}dd{margin:0;font-weight:500;text-align:right}
.ref{font-family:ui-monospace,Consolas,monospace;letter-spacing:.5px;color:#9b1c22}
.foot{background:#faf5f5;padding:12px 22px;font-size:12px;color:#8a6a6c;text-align:center}
.bad .seal{background:#f3f3f3;color:#777}
</style>
</head>
<body>
<?php if ($row): ?>
<main class="card">
  <div class="top">
    <img src="cmt-logo.png" alt="">
    <h1>ผลการตรวจสอบแบบคำร้อง</h1>
    <p>ฝ่ายทะเบียน วิทยาลัยเทคโนโลยีชลบุรี</p>
    <div class="seal" style="background:<?= h($st[2]) ?>;color:<?= h($st[1]) ?>"><?= $st[3] ?></div>
    <div>เอกสารนี้ออกจากระบบจริง</div>
    <span class="badge" style="background:<?= h($st[2]) ?>;color:<?= h($st[1]) ?>">สถานะ: <?= h($st[0]) ?></span>
  </div>
  <dl>
    <div><dt>เลขที่คำร้อง</dt><dd class="ref"><?= h($row['ref_number']) ?></dd></div>
    <div><dt>ผู้ยื่น</dt><dd><?= h(maskName((string)$row['fullname'])) ?></dd></div>
    <div><dt>รหัสนักศึกษา</dt><dd><?= h($sidMasked) ?></dd></div>
    <div><dt>ประเภทคำร้อง</dt><dd><?= h($row['request_type']) ?></dd></div>
    <div><dt>ระดับ / สาขา</dt><dd><?= h(trim($row['edu_level'] . ' ' . preg_replace('/^สาขาวิชา/u', '', (string)$row['major']))) ?></dd></div>
    <div><dt>วันที่ยื่น</dt><dd><?= h(thDate($row['created_at'])) ?></dd></div>
    <div><dt>อัปเดตล่าสุด</dt><dd><?= h(thDate($row['updated_at'])) ?></dd></div>
  </dl>
  <div class="foot">ตรวจสอบเมื่อ <?= h(thDate('now')) ?> · ข้อมูลส่วนตัวถูกปิดบางส่วนเพื่อความเป็นส่วนตัว</div>
</main>
<?php else: ?>
<main class="card bad">
  <div class="top">
    <img src="cmt-logo.png" alt="">
    <h1>ไม่พบแบบคำร้องนี้ในระบบ</h1>
    <div class="seal">❓</div>
    <p>QR Code ไม่ถูกต้อง หรือคำร้องถูกลบออกจากระบบแล้ว<br>กรุณาติดต่อฝ่ายทะเบียนเพื่อตรวจสอบ</p>
  </div>
  <div class="foot">ระบบยื่นคำร้องออนไลน์ วิทยาลัยเทคโนโลยีชลบุรี</div>
</main>
<?php endif; ?>
</body>
</html>
