# ระบบรับพระกริ่งมงคลธรรม

Web App (PWA) สำหรับญาติโยมลงทะเบียน บันทึกการปฏิบัติ ศีล · ทาน · สมาธิ และติดตามความคืบหน้าจนครบเงื่อนไขรับพระกริ่ง

## โครงสร้าง
```
app/                 ← ตัวเว็บ (อัปโหลดขึ้น hosting โฟลเดอร์นี้)
  index.php          หน้าแรก (สาธารณะ)
  rules.php          กติกาฉบับเต็ม
  register.php       สมัคร ขั้น 1–2
  auth.php           เข้าสู่ระบบ (เบอร์โทร + PIN) / ออกจากระบบ
  log.php            บันทึกวันนี้
  progress.php       ความคืบหน้า
  ticket.php         บัตรคิว (Phase 3)
  media.php          เปิดรูป/สลิปแบบเช็กสิทธิ์
  lib/               core, progress, layout, icons, upload
  schema.sql         โครงสร้างฐานข้อมูล
  config.sample.php  ตัวอย่างค่าตั้ง (copy เป็น config.php)
design_handoff/      แบบหน้าจอจาก Claude Design
mongkrontum-webapp-plan.md  แผนระบบ + กติกา
```

## ติดตั้ง
1. สร้าง Database MySQL (utf8mb4) แล้ว Import `app/schema.sql` ผ่าน phpMyAdmin
2. Copy `app/config.sample.php` → `app/config.php` แล้วใส่ค่า DB จริง
3. อัปโหลดโฟลเดอร์ `app/` ขึ้น hosting (แนะนำ subdomain แยก + HTTPS)
4. ให้โฟลเดอร์ `STORAGE_DIR` เขียนได้ (ค่าเริ่มต้น `app/storage/` ถูกบล็อกด้วย `.htaccess` — ถ้าย้ายไปนอก public_html ได้จะดีที่สุด)
5. ตั้ง Admin: `UPDATE users SET role='admin' WHERE phone='0xxxxxxxxx';`

ต้องการ PHP 8.0+ (pdo_mysql, fileinfo)
