<?php
// คัดลอกไฟล์นี้เป็น admin_secret.php (ชื่อใหม่) แล้ววาง hash ของรหัสแอดมินแทนข้อความด้านล่าง
// สร้าง hash:  php -r "echo password_hash('รหัสที่ต้องการ', PASSWORD_DEFAULT);"
// ข้อดี: เขียนทับ admin_api.php ครั้งต่อไปได้เลย โดยไม่ต้องวาง hash ใหม่
return '$2y$10$XTpX8i/Jht1lWnTXNe1UAePqUXM/XXJ4TyCb5tBVyY5WSfqQP0DH.';
