/* printform.js — สร้าง "แบบคำร้องขอจบการศึกษา" (A4) จากข้อมูลคำร้อง แล้วสั่งพิมพ์
   ใช้ร่วมกันทั้งหน้านักศึกษาและหน้าแอดมิน: printRequestForm(row) */
(function () {
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const TH_M = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];

  // ป้ายสาขาในแบบฟอร์มกระดาษ => ชื่อสาขาในระบบที่ตรงกัน
  const MAJORS = [
    ['การบัญชี', ['การบัญชี']], ['การตลาด', ['การตลาด']],
    ['เทคโนโลยีธุรกิจดิจิทัล', ['เทคโนโลยีธุรกิจดิจิทัล']], ['เทคโนโลยีสารสนเทศ', ['เทคโนโลยีสารสนเทศ']],
    ['ธุรกิจค้าปลีก/การจัดการธุรกิจค้าปลีก', ['ธุรกิจค้าปลีก', 'การจัดการธุรกิจค้าปลีก']], ['การท่องเที่ยว', ['การท่องเที่ยว']],
    ['ธุรกิจการค้าระหว่างประเทศ', ['ธุรกิจการค้าระหว่างประเทศ']], ['การจัดการธุรกิจ', ['การจัดการธุรกิจ', 'การจัดการ']],
    ['ภาษาต่างประเทศธุรกิจบริการ/ภาษาและการจัดการธุรกิจระหว่างประเทศ', ['ภาษาต่างประเทศธุรกิจบริการ', 'ภาษาและการจัดการธุรกิจระหว่างประเทศ', 'ภาษาต่างประเทศธุรกิจ', 'ภาษาต่างประเทศ']],
    ['โลจิสติกส์/การจัดการโลจิสติกส์และซัพพลายเชน', ['โลจิสติกส์', 'การจัดการโลจิสติกส์', 'การจัดการโลจิสติกส์และซัพพลายเชน']],
    ['ช่างยนต์/เทคนิคเครื่องกล', ['ช่างยนต์', 'เทคนิคเครื่องกล']], ['ช่างไฟฟ้า/ไฟฟ้า', ['ช่างไฟฟ้า', 'ช่างไฟฟ้ากำลัง', 'ไฟฟ้า']],
    ['เมคคาทรอนิกส์และหุ่นยนต์', ['เมคคาทรอนิกส์และหุ่นยนต์', 'เมคคาทรอนิกส์', 'แมคคาทรอนิกส์']], ['ยานยนต์ไฟฟ้า/เทคนิคยานยนต์ไฟฟ้า', ['ยานยนต์ไฟฟ้า', 'เทคนิคยานยนต์ไฟฟ้า']],
    ['อิเล็กทรอนิกส์', ['อิเล็กทรอนิกส์']], ['เทคนิคอุตสาหกรรม', ['เทคนิคอุตสาหกรรม']],
  ];
  const CATS = ['บริหารธุรกิจ', 'อุตสาหกรรม', 'อุตสาหกรรมท่องเที่ยว', 'อุตสาหกรรมดิจิทัลและเทคโนโลยีสารสนเทศ', 'อุตสาหกรรมโลจิสติกส์'];
  const CAT_ALIAS = { 'พาณิชยกรรม': 'บริหารธุรกิจ', 'เทคโนโลยีสารสนเทศ': 'อุตสาหกรรมดิจิทัลและเทคโนโลยีสารสนเทศ' };

  const cb = on => `<i class="cb">${on ? '✓' : ''}</i>`;
  const f = (v, w) => `<span class="f" style="--w:${w || 20}mm;flex:${w || 20} 1 ${w || 20}mm">${esc(v)}&nbsp;</span>`;
  const normMajor = s => String(s || '').trim().replace(/^สาขาวิชา|^สาขา/, '').trim();

  function parseDate(s) {           // 'dd/mm/yyyy ...' หรือ 'yyyy-mm-dd'
    s = String(s || ''); let m;
    if ((m = s.match(/^(\d{4})-(\d{2})-(\d{2})/))) return { d: +m[3], m: +m[2], y: +m[1] };
    if ((m = s.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})/))) return { d: +m[1], m: +m[2], y: +m[3] };
    return null;
  }

  function qrHtml(r) {             // QR Code ให้ฝ่ายทะเบียนสแกนตรวจสถานะคำร้องจริง
    if (!r.verify_key || !r.ref_number || typeof window.makeQrDataUrl !== 'function') return '';
    try {
      const url = new URL('verify.php?ref=' + encodeURIComponent(r.ref_number) + '&k=' + encodeURIComponent(r.verify_key), location.href).href;
      return `<div class="qr"><img src="${window.makeQrDataUrl(url, 240)}" alt="QR"><span>สแกนเพื่อตรวจสอบสถานะคำร้องในระบบ</span></div>`;
    } catch (e) { return ''; }
  }

  function render(r, photoSrc) {
    const sub = parseDate(r.created_at) || { d: new Date().getDate(), m: new Date().getMonth() + 1, y: new Date().getFullYear() };
    const bd = parseDate(r.birth_date);
    const cat = CAT_ALIAS[r.category] || r.category;
    const mj = normMajor(r.major);
    let matched = false;
    const majHtml = MAJORS.map(([label, names]) => {
      const on = names.some(n => n === mj) && !matched; if (on) matched = true;
      return `<div class="mj${label.length > 36 ? ' full' : ''}">${cb(on)} ${esc(label)}</div>`;
    }).join('');
    const other = !matched && mj ? `<div class="mj full">${cb(true)} อื่น ๆ ระบุ ${f(r.major, 70)}</div>` : '';
    const addr1 = `อยู่บ้านเลขที่ ${f(r.addr_no, 22)} หมู่ที่ ${f(r.addr_moo, 14)} ตรอก/ซอย ${f(r.addr_soi, 34)} ถนน ${f(r.addr_road, 34)}`;
    const study = r.purpose === 'study', work = r.purpose === 'work';
    const prefix = '<div class="pfhead">';

    return `
<div class="pf">
  <div class="refno">เลขที่คำร้อง: ${esc(r.ref_number || '-')}</div>
  <div class="photo">${photoSrc ? `<img src="${esc(photoSrc)}" alt="">` : '<span>ติดรูปถ่าย<br>1.5 นิ้ว</span>'}</div>
  <div class="top"><img src="cmt-logo.png" alt="" onerror="this.style.display='none'"><h1>แบบคำร้องขอจบการศึกษา</h1></div>
  <p class="r hd">เขียนที่ วิทยาลัยเทคโนโลยีชลบุรี</p>
  <p class="r hd">วันที่ ${f(sub.d, 12)} เดือน ${f(TH_M[sub.m - 1], 28)} พ.ศ. ${f(sub.y + 543, 16)}</p>
  <p class="fl">เรื่อง ขอจบการศึกษา ภาคเรียนที่ ${f(r.term, 14)} ปีการศึกษา ${f(r.academic_year, 28)}</p>
  <p>เรียน ผู้อำนวยการวิทยาลัยเทคโนโลยีชลบุรี</p>
  <p class="fl ind">ข้าพเจ้า นาย/นาง/นางสาว ${f(r.fullname, 44)} รหัสประจำตัว ${f(r.student_id, 30)} ห้อง <span class="f" style="--w:18mm;white-space:nowrap;flex:18 1 18mm">${esc(r.classroom || '')}</span></p>
  <p class="fl">${addr1}</p>
  <p class="fl">ตำบล ${f(r.addr_subdistrict, 38)} อำเภอ ${f(r.addr_district, 38)} จังหวัด ${f(r.addr_province, 38)}</p>
  <p class="fl">เลขประจำตัวประชาชน ${f(r.national_id, 52)} เบอร์ติดต่อ ${f(r.phone, 40)}</p>
  <p class="fl">เกิดวันที่ ${f(bd ? bd.d : '', 12)} เดือน ${f(bd ? TH_M[bd.m - 1] : '', 28)} พ.ศ. ${f(bd ? bd.y + 543 : '', 16)}</p>
  <p class="fl">บิดาชื่อ ${f(r.father_name, 90)} เบอร์ติดต่อ ${f(r.father_phone, 36)}</p>
  <p class="fl">มารดาชื่อ ${f(r.mother_name, 90)} เบอร์ติดต่อ ${f(r.mother_phone, 36)}</p>

  <table class="opt"><tr><td class="lb">ระดับ</td><td><div class="lv">
      <span>${cb(r.edu_level === 'ปวช.')} ปวช.</span><span>เป็นนักเรียน/นักศึกษา</span><span>${cb(r.study_mode === 'ภาคปกติ')} ภาคปกติ</span>
      <span>${cb(r.edu_level === 'ปวส.')} ปวส.</span><span></span><span>${cb(r.study_mode === 'ภาคบ่าย')} ภาคบ่าย ( ${cb(r.pm_group === '1')} ) กลุ่ม 1 ( ${cb(r.pm_group === '2')} ) กลุ่ม 2</span></div>
  </td></tr>
  <tr><td class="lb">ประเภทวิชา</td><td class="cats">${CATS.map(c => `<span>${cb(cat === c)} ${esc(c)}</span>`).join('')}</td></tr>
  <tr><td class="lb">สาขาวิชา</td><td><div class="mjs">${majHtml}${other}</div></td></tr></table>

  <p class="ind2">มีความประสงค์ขอรับระเบียนแสดงผลการเรียนที่สำเร็จการศึกษา เนื่องจาก</p>
  <p class="fl">${cb(study)} เรียนที่ ${f(study ? r.study_at : '', 120)}</p>
  <p class="fl">คณะ ${f(study ? r.study_faculty : '', 70)} สาขาวิชา ${f(study ? r.study_major : '', 70)}</p>
  <p class="fl">${cb(work)} ทำงาน ชื่อสถานประกอบการ ${f(work ? r.work_place : '', 62)} ตำแหน่ง ${f(work ? r.work_position : '', 40)}</p>
  <p class="fl">ที่ตั้ง ${f(work ? r.work_address : '', 100)} เบอร์โทร ${f(work ? r.work_phone : '', 36)}</p>
  <p class="ind">จึงเรียนมาเพื่อโปรดทราบ</p>
  <div class="sgwrap">${qrHtml(r)}<p class="c">ขอแสดงความนับถือ</p>
  <div class="sign"><span class="sl">ลงชื่อ</span><span class="f" style="--w:58mm"></span><span></span><span class="par">( ${esc(r.fullname)} )</span></div></div>

  <table class="appr"><tr>
    <td><b>คำรับรองของอาจารย์ที่ปรึกษา</b><div>${cb(false)} ข้อมูลถูกต้องครบถ้วน &nbsp; ${cb(false)} รูปถ่ายถูกต้อง</div><div class="sg">ลงชื่อ ${f('', 44)}<br>( ${f('', 40)} )<br>อาจารย์ที่ปรึกษา</div></td>
    <td><b>การชำระค่าธรรมเนียมการเรียน</b><div>${cb(false)} ครบถ้วน &nbsp; ${cb(false)} ไม่ครบ ${f('', 22)}</div><div class="sg">ลงชื่อ ${f('', 44)}<br>( ${f('', 40)} )<br>งานการเงิน</div></td></tr>
  <tr>
    <td><b>คำรับรองของนายทะเบียน</b><div>${cb(false)} ครบเกณฑ์การสำเร็จหลักสูตร</div><div>${cb(false)} เห็นควรอนุญาต</div><div class="sg">ลงชื่อ ${f('', 44)}<br>( ${f('', 40)} )<br>นายทะเบียน</div></td>
    <td><b>คำสั่งผู้อำนวยการ</b><div>${cb(false)} อนุมัติ &nbsp; ${cb(false)} ไม่อนุมัติ</div><div class="sg">ลงชื่อ ${f('', 44)}<br>( ดร.ปุญชรัสมิ์ ตันประภัสร์ )<br>ผู้อำนวยการ</div></td></tr></table>
</div>`;
  }

  const CSS = `
#pfRoot{display:none}
@media print{
  @page{size:A4;margin:8mm 13mm}
  body>*:not(#pfRoot){display:none!important}
  #pfRoot{display:block!important}
  html,body{background:#fff!important}
}
#pfBox,#pfBox *,.pf,.pf *{-webkit-text-size-adjust:100%!important;text-size-adjust:100%!important}
.pf{font-family:'Sarabun','TH Sarabun New','Kanit',Tahoma,sans-serif;font-size:10.5pt;line-height:1.32;color:#000;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.pf p{margin:0 0 1.6pt}.pf p.fl{display:flex;align-items:baseline;gap:1.5mm;white-space:nowrap}.pf p.fl .f{min-width:0;white-space:normal;overflow-wrap:anywhere}
.pf .lv{display:grid;grid-template-columns:24mm 44mm 1fr;row-gap:1pt}.pf .r{text-align:right}.pf .c{text-align:center;margin-top:3pt}.pf .ind{padding-left:14mm}.pf .ind2{padding-left:0;margin-top:5pt}
.pf .photo{position:absolute;right:0;top:0;width:28mm;height:34mm;border:1px solid #000;overflow:hidden;display:flex;align-items:center;justify-content:center;text-align:center;font-size:8.5pt;color:#444;background:#fff}.pf .photo img{width:100%;height:100%;object-fit:cover}.pf .hd{padding-right:31mm}
.pf .top{text-align:center;margin-bottom:2pt}.pf .top img{height:11mm;display:block;margin:0 auto 1mm}.pf h1{font-size:13pt;margin:0;font-weight:700}
.pf .f{min-width:var(--w,20mm);display:inline-block;border-bottom:1px dotted #000;padding:0 2mm;text-align:center;font-weight:500;line-height:1.35}
.pf .cb{display:inline-block;width:3.6mm;height:3.6mm;border:1px solid #000;vertical-align:-0.6mm;text-align:center;font-style:normal;font-size:9pt;line-height:3.4mm;font-weight:700}
.pf .opt{width:100%;border-collapse:collapse;margin:3pt 0}.pf .opt td{vertical-align:top;padding:1pt 0}.pf .opt .lb{width:24mm}
.pf .cats{display:flex;flex-wrap:wrap;gap:0 7mm}.pf .cats span{white-space:nowrap}
.pf .mjs{display:grid;grid-template-columns:1fr 1fr;gap:0 4mm}.pf .mj{font-size:10pt}.pf .mj.full{grid-column:1/-1}
.pf .sign{display:grid;grid-template-columns:auto 58mm;column-gap:1.5mm;align-items:end;width:max-content;margin:3pt auto 2pt}.pf .sign .f{min-height:13pt}.pf .sign .par{text-align:center;white-space:nowrap;margin-top:2pt}
.pf .appr tr{break-inside:avoid}.pf .appr{width:100%;border-collapse:collapse;margin-top:4pt;table-layout:fixed}
.pf .appr td{border:1px solid #000;padding:1.5mm 3mm;vertical-align:top;font-size:10pt;height:23mm}
.pf .appr b{display:block;text-align:center;margin-bottom:1pt}.pf .appr .sg{margin-top:2pt;text-align:center;line-height:1.45}
.pf{position:relative}.pf .refno{position:absolute;left:0;top:0;font-size:8pt;color:#444}.pf .sgwrap{position:relative}.pf .qr{position:absolute;left:0;top:0;bottom:0;display:flex;align-items:center;gap:2mm;font-size:7pt;line-height:1.25;color:#555}.pf .qr img{display:block;width:17mm;height:17mm;image-rendering:pixelated}.pf .qr span{max-width:20mm}
`;

  window.printRequestForm = function (row, photoSrc) {
    if (!document.getElementById('pfFont')) {
      const l = document.createElement('link'); l.id = 'pfFont'; l.rel = 'stylesheet';
      l.href = 'https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;700&display=swap'; document.head.appendChild(l);
      const s = document.createElement('style'); s.id = 'pfCss'; s.textContent = CSS; document.head.appendChild(s);
    }
    let root = document.getElementById('pfRoot');
    if (!root) { root = document.createElement('div'); root.id = 'pfRoot'; document.body.appendChild(root); }
    root.innerHTML = render(row, photoSrc);
    const img = root.querySelector('.photo img');
    const imgReady = img && !img.complete ? new Promise(res => { img.onload = img.onerror = res; }) : Promise.resolve();
    const go = () => setTimeout(() => window.print(), 150);
    Promise.all([document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve(), imgReady]).then(go);
  };

  /* ---------- ดาวน์โหลดเป็น PDF (ใช้บนมือถือที่สั่งพิมพ์ไม่ได้) ---------- */
  function loadScript(src) {
    return new Promise((res, rej) => {
      const t = document.createElement('script'); t.src = src; t.onload = res; t.onerror = () => rej(new Error('load ' + src)); document.head.appendChild(t);
    });
  }
  async function ensureH2C() {
    if (window.html2canvas) return;
    const urls = ['https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js',
                  'https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js'];
    for (const u of urls) { try { await loadScript(u); if (window.html2canvas) return; } catch (e) {} }
    throw new Error('โหลดตัวสร้าง PDF ไม่ได้ กรุณาตรวจสอบอินเทอร์เน็ต');
  }
  // สร้างไฟล์ PDF หน้าเดียว A4 จากภาพ JPEG (ไม่ต้องใช้ไลบรารี)
  function jpegToPdf(jpg, pxW, pxH) {
    const W = 595.28, H = 841.89;
    let w = W, h = W * pxH / pxW;
    if (h > H) { h = H; w = H * pxW / pxH; }
    const x = (W - w) / 2, y = 0;
    const enc = new TextEncoder(), parts = [], offs = []; let len = 0;
    const push = d => { const b = typeof d === 'string' ? enc.encode(d) : d; parts.push(b); len += b.length; };
    const obj = (n, body) => { offs[n] = len; push(n + ' 0 obj\n' + body + '\nendobj\n'); };
    push('%PDF-1.4\n');
    obj(1, '<</Type/Catalog/Pages 2 0 R>>');
    obj(2, '<</Type/Pages/Kids[3 0 R]/Count 1>>');
    obj(3, `<</Type/Page/Parent 2 0 R/MediaBox[0 0 ${W} ${H}]/Resources<</XObject<</Im0 5 0 R>>>>/Contents 4 0 R>>`);
    const cs = `q ${w.toFixed(2)} 0 0 ${h.toFixed(2)} ${x.toFixed(2)} ${(H - h - y).toFixed(2)} cm /Im0 Do Q`;
    obj(4, `<</Length ${cs.length}>>\nstream\n${cs}\nendstream`);
    offs[5] = len; push(`5 0 obj\n<</Type/XObject/Subtype/Image/Width ${pxW}/Height ${pxH}/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length ${jpg.length}>>\nstream\n`); push(jpg); push('\nendstream\nendobj\n');
    const xr = len; let t = 'xref\n0 6\n0000000000 65535 f \n';
    for (let i = 1; i <= 5; i++) t += String(offs[i]).padStart(10, '0') + ' 00000 n \n';
    push(t + `trailer\n<</Size 6/Root 1 0 R>>\nstartxref\n${xr}\n%%EOF`);
    return new Blob(parts, { type: 'application/pdf' });
  }
  window.downloadRequestPdf = async function (row, photoSrc, fileName) {
    await ensureH2C();
    if (!document.getElementById('pfCss')) {
      const s = document.createElement('style'); s.id = 'pfCss'; s.textContent = CSS; document.head.appendChild(s);
    }
    if (!document.getElementById('pfFont')) {
      const l = document.createElement('link'); l.id = 'pfFont'; l.rel = 'stylesheet';
      l.href = 'https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;700&display=swap'; document.head.appendChild(l);
    }
    const box = document.createElement('div');
    box.id = 'pfBox'; box.style.cssText = '-webkit-text-size-adjust:100%;text-size-adjust:100%;position:absolute;left:-10000px;top:0;width:794px;box-sizing:border-box;padding:30px 49px;background:#fff;color:#000';
    box.innerHTML = render(row, photoSrc);
    document.body.appendChild(box);
    try {
      const img = box.querySelector('.photo img');
      const imgReady = img && !img.complete ? new Promise(res => { img.onload = img.onerror = res; }) : Promise.resolve();
      try { await Promise.race([document.fonts.load("500 12px Sarabun"), new Promise(r => setTimeout(r, 4000))]); } catch (e) {}
      await Promise.all([document.fonts && document.fonts.ready, imgReady]);
      const cv = await window.html2canvas(box, { scale: 2, backgroundColor: '#ffffff', useCORS: true, windowWidth: 1200, logging: false });
      const dataUrl = cv.toDataURL('image/jpeg', 0.92);
      const bin = atob(dataUrl.split(',')[1]), u8 = new Uint8Array(bin.length);
      for (let i = 0; i < bin.length; i++) u8[i] = bin.charCodeAt(i);
      const blob = jpegToPdf(u8, cv.width, cv.height);
      const name = fileName || ('คำร้องขอจบการศึกษา-' + (row.ref_number || row.student_id || '') + '.pdf');
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a'); a.href = url; a.download = name; document.body.appendChild(a); a.click(); a.remove();
      // เผื่อเบราว์เซอร์มือถือบางตัวไม่ดาวน์โหลด → เปิดในแท็บใหม่
      setTimeout(() => URL.revokeObjectURL(url), 60000);
      return blob;
    } finally { box.remove(); }
  };
  window.__pfJpegToPdf = jpegToPdf;
  window.__pfRender = render;      // ใช้ทดสอบ
  window.__pfCss = CSS;
})();
