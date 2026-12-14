<?php
// mail_helper.php — ส่งอีเมลผ่าน SMTP โดยตรง (ไม่ต้องติดตั้งไลบรารีเพิ่ม)
require_once __DIR__ . '/mail_config.php';

function smtp_expect($fp, array $codes): string {
    $resp = '';
    while (($line = fgets($fp, 515)) !== false) {
        $resp .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') break;
    }
    if ($resp === '') throw new RuntimeException('เซิร์ฟเวอร์อีเมลไม่ตอบกลับ');
    if (!in_array((int)substr($resp, 0, 3), $codes, true)) throw new RuntimeException('SMTP: ' . trim($resp));
    return $resp;
}
function smtp_cmd($fp, string $cmd, array $codes): string {
    fwrite($fp, $cmd . "\r\n");
    return smtp_expect($fp, $codes);
}
function mime_b64(string $s): string { return '=?UTF-8?B?' . base64_encode($s) . '?='; }

/** ส่งอีเมล HTML 1 ฉบับ คืนค่า [สำเร็จไหม, ข้อความ error] */
function send_mail(string $to, string $subject, string $html): array {
    if (MAIL_USER === '' || MAIL_PASS === '') return [false, 'ยังไม่ได้ตั้งค่า MAIL_USER / MAIL_PASS ใน mail_config.php'];
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return [false, 'อีเมลผู้รับไม่ถูกต้อง'];

    $ctx = stream_context_create(['ssl' => [
        'verify_peer' => MAIL_VERIFY_SSL, 'verify_peer_name' => MAIL_VERIFY_SSL, 'allow_self_signed' => !MAIL_VERIFY_SSL,
    ]]);
    $fp = @stream_socket_client((MAIL_SECURE === 'ssl' ? 'ssl://' : 'tcp://') . MAIL_HOST . ':' . MAIL_PORT, $en, $es, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) return [false, "เชื่อมต่อเซิร์ฟเวอร์อีเมลไม่ได้ ($es)"];
    stream_set_timeout($fp, 15);

    try {
        smtp_expect($fp, [220]);
        $me = preg_replace('/[^A-Za-z0-9.-]/', '', (string)gethostname()) ?: 'localhost';
        smtp_cmd($fp, "EHLO $me", [250]);
        if (MAIL_SECURE === 'tls') {
            smtp_cmd($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('เปิดการเข้ารหัส TLS ไม่สำเร็จ');
            smtp_cmd($fp, "EHLO $me", [250]);
        }
        smtp_cmd($fp, 'AUTH LOGIN', [334]);
        smtp_cmd($fp, base64_encode(MAIL_USER), [334]);
        smtp_cmd($fp, base64_encode(MAIL_PASS), [235]);
        smtp_cmd($fp, 'MAIL FROM:<' . MAIL_USER . '>', [250]);
        smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtp_cmd($fp, 'DATA', [354]);

        $headers = [
            'Date: ' . date('r'),
            'From: ' . mime_b64(MAIL_FROM_NAME) . ' <' . MAIL_USER . '>',
            'To: <' . $to . '>',
            'Subject: ' . mime_b64($subject),
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . (substr(strrchr(MAIL_USER, '@'), 1) ?: 'localhost') . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($html), 76, "\r\n") . "\r\n.\r\n");
        smtp_expect($fp, [250]);
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return [true, ''];
    } catch (Throwable $e) {
        @fclose($fp);
        return [false, $e->getMessage()];
    }
}

/** สร้างอีเมลแจ้งผลคำร้อง คืนค่า [หัวข้อ, HTML] */
function build_status_mail(array $r, string $status, string $note, bool $hasResult): array {
    $labels = ['pending' => 'รอตรวจสอบ', 'processing' => 'กำลังดำเนินการ', 'approved' => 'อนุมัติแล้ว', 'rejected' => 'ไม่อนุมัติ'];
    $colors = ['pending' => '#e69500', 'processing' => '#1b6fd1', 'approved' => '#1e9e4b', 'rejected' => '#d32f2f'];
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

    $lead = [
        'processing' => 'เจ้าหน้าที่ได้รับคำร้องของคุณแล้ว และกำลังดำเนินการตรวจสอบ',
        'approved'   => ($r['request_type'] ?? '') === 'ขอจบการศึกษา' ? 'คำร้องขอจบการศึกษาของคุณได้รับการอนุมัติแล้ว กรุณาเข้าสู่ระบบ ที่แท็บ "ประวัติคำร้อง" แล้วกด "พิมพ์แบบคำร้อง" เพื่อนำไปยื่นต่อฝ่ายทะเบียน' : ($hasResult ? 'คำร้องของคุณได้รับการอนุมัติแล้ว สามารถดาวน์โหลดเอกสารได้ที่เมนู "ประวัติคำร้อง" ในระบบ'
                                   : 'คำร้องของคุณได้รับการอนุมัติแล้ว ขณะนี้เอกสารยังไม่พร้อมให้ดาวน์โหลด กรุณาติดตามสถานะในระบบอีกครั้ง'),
        'rejected'   => 'ขออภัย คำร้องของคุณไม่ได้รับการอนุมัติ โปรดดูเหตุผลด้านล่าง หากมีข้อสงสัยสามารถติดต่อฝ่ายทะเบียนได้',
        'pending'    => 'คำร้องของคุณอยู่ระหว่างรอตรวจสอบ',
    ][$status] ?? '';
    $c = $colors[$status] ?? '#555';
    $noteBox = $note !== '' ? '<div style="margin-top:16px;padding:12px 16px;background:#fdf6f4;border-left:4px solid #c79a3e;border-radius:8px;font-size:14px"><b>หมายเหตุจากเจ้าหน้าที่</b><br>' . nl2br($e($note)) . '</div>' : '';

    $html = '<!DOCTYPE html><html><body style="margin:0;background:#f6efed;font-family:Tahoma,Arial,sans-serif;color:#2a1414">'
      . '<div style="max-width:560px;margin:24px auto;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 4px 20px rgba(90,7,7,.12)">'
      . '<div style="background:#6d0000;color:#fff;padding:20px 24px"><div style="font-size:18px;font-weight:bold">ระบบคำร้องออนไลน์</div><div style="font-size:13px;opacity:.85">ฝ่ายทะเบียน วิทยาลัยเทคโนโลยีชลบุรี</div></div>'
      . '<div style="padding:24px">'
      . '<p style="margin:0 0 6px;font-size:15px">เรียน ' . $e($r['fullname']) . '</p>'
      . '<p style="margin:0 0 16px;font-size:15px;line-height:1.6">' . $e($lead) . '</p>'
      . '<table style="width:100%;border-collapse:collapse;font-size:14px">'
      . '<tr><td style="padding:8px 0;color:#7d3a3a;width:120px">เลขที่คำร้อง</td><td style="padding:8px 0"><b>' . $e($r['ref_number']) . '</b></td></tr>'
      . '<tr><td style="padding:8px 0;color:#7d3a3a">ประเภทคำร้อง</td><td style="padding:8px 0">' . $e($r['request_type']) . '</td></tr>'
      . '<tr><td style="padding:8px 0;color:#7d3a3a">สถานะ</td><td style="padding:8px 0"><span style="display:inline-block;padding:3px 12px;border-radius:99px;background:' . $c . ';color:#fff;font-size:13px">' . $e($labels[$status] ?? $status) . '</span></td></tr>'
      . '</table>' . $noteBox
      . '<p style="margin:22px 0 0"><a href="' . $e(SITE_URL) . '" style="display:inline-block;background:#a30000;color:#fff;text-decoration:none;padding:11px 22px;border-radius:10px;font-size:14px">เข้าสู่ระบบเพื่อตรวจสอบ</a></p>'
      . '</div><div style="padding:14px 24px;background:#faf5f3;font-size:12px;color:#8a6a6a">อีเมลนี้ส่งอัตโนมัติจากระบบ กรุณาอย่าตอบกลับ</div></div></body></html>';

    return ['[ระบบคำร้องออนไลน์] คำร้อง ' . $r['ref_number'] . ': ' . ($labels[$status] ?? $status), $html];
}
