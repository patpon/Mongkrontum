# คู่มือขึ้นระบบ — Hostatom (Plesk) · mongkol.ajpatpon.com

> แพ็กเกจ Web Hosting Go PL · โดเมน ajpatpon.com · ดิสก์เหลือ ~7.5 GB (ใช้ร่วมกับเว็บอื่นในโดเมน)
> **รหัสทุกตัว (DB / Plesk) พี่ลภกรอกเองในหน้า Plesk — ห้ามใส่ในไฟล์ที่ขึ้น GitHub**
> แอปใช้ path แบบ `/log.php` → ต้องอยู่ที่ **ราก subdomain** (ไม่ใช่โฟลเดอร์ย่อยของเว็บอื่น)

ไฟล์ที่ใช้: `dist/mongkol-app-<commit>.zip` (สร้างจาก commit — ไม่มี config.php / สลิปทดสอบ)
สร้างใหม่หลังแก้โค้ด: `git archive --format=zip -o dist/mongkol-app-$(git rev-parse --short HEAD).zip HEAD:app`

---

## 1. สร้าง Subdomain
Plesk → **Websites & Domains** → **Add Subdomain**
- Subdomain name: `mongkol` · Parent: `ajpatpon.com`
- Document root: `/mongkol.ajpatpon.com` (ค่าเริ่มต้นของ Plesk — จดไว้ ใช้ในข้อ 5)
- ☐ เปิด https://mongkol.ajpatpon.com แล้วเห็นหน้า default ของ Plesk = DNS ใช้ได้

## 2. SSL (HTTPS — บังคับ เพราะมีเบอร์โทร/สลิป)
Subdomain mongkol → **SSL/TLS Certificates** → **Let's Encrypt** → ติ๊ก secure domain → Get it free
- ☐ เปิด https://mongkol.ajpatpon.com ไม่มีเตือนแม่กุญแจ
- (แอปมี `.htaccess` บังคับ http → https ให้แล้ว)

## 3. PHP Settings
Subdomain mongkol → **PHP Settings**
- PHP version: **8.2 หรือ 8.3** (ทดสอบบน 8.2) · handler แบบ FPM
- `upload_max_filesize` = **12M** · `post_max_size` = **14M** (รูปถูกย่อในมือถือแล้ว แต่ PDF สลิปอาจใหญ่)
- `display_errors` = **Off**
- ☐ extension `pdo_mysql`, `fileinfo` เปิดอยู่ (ปกติเปิดเป็นค่าเริ่มต้น)

## 4. ฐานข้อมูล (สร้างไว้แล้ว: `ajpatpon_mongkol`)
Plesk → **Databases** → ajpatpon_mongkol
- ☐ จด **Database user** และ **host** (ปุ่ม Connection Info — ปกติ host = `localhost`)
- **phpMyAdmin** → แท็บ Import → เลือกไฟล์ `D:\WWW\Mongkrontum\app\schema.sql` → Go
  - DB ใหม่ใช้ schema.sql อย่างเดียว ไม่ต้องรัน `migrations/` (schema มีกติกา 30 พ.ย. 69 ครบแล้ว)
- ☐ ตาราง `settings` มี `pickup_start_g1 = 2027-03-21`, `stock` มี total 650

## 5. อัปโหลดไฟล์
Plesk → **Files** (File Manager)
1. เข้าโฟลเดอร์ `mongkol.ajpatpon.com` → ลบไฟล์ default ของ Plesk (index.html, รูป, css) ทิ้ง
2. Upload `mongkol-app-<commit>.zip` → คลิกขวา **Extract** → ลบไฟล์ zip ทิ้ง
3. กลับไปที่ **ราก webspace** (ระดับเดียวกับ `httpdocs` และ `mongkol.ajpatpon.com`) → สร้างโฟลเดอร์ใหม่ **`mongkol_storage`**
   - อยู่นอก document root → เปิดจากเว็บตรงๆ ไม่ได้ · สลิปเปิดผ่าน `media.php` ที่เช็กสิทธิ์เท่านั้น

```
/ (webspace root ของ ajpatpon.com)
├── httpdocs/                 ← เว็บหลัก (ไม่แตะ)
├── mongkol.ajpatpon.com/     ← แตก zip ที่นี่ (index.php, log.php, lib/, assets/ …)
└── mongkol_storage/          ← สร้างใหม่ เก็บสลิป/รูป
```

## 6. สร้าง config.php (พี่ลภทำเอง)
ใน `mongkol.ajpatpon.com/` → คัดลอก `config.sample.php` เป็น **`config.php`** → Edit แก้ 5 บรรทัด:

```php
define('DB_HOST', 'localhost');            // ตาม Connection Info ข้อ 4
define('DB_NAME', 'ajpatpon_mongkol');
define('DB_USER', '<Database user ข้อ 4>');
define('DB_PASS', '<รหัส DB — พี่ลภพิมพ์เอง>');
define('STORAGE_DIR', dirname(__DIR__) . '/mongkol_storage');   // = โฟลเดอร์ข้อ 5.3
```
- `APP_DEBUG` ต้องเป็น `false`
- ถ้า STORAGE_DIR ใช้ไม่ได้ (Plesk จำกัด open_basedir) → แจ้ง Claude ให้ดูทางเลือก

## 7. ทดสอบหลังขึ้น (มือถือจริง)
- ☐ https://mongkol.ajpatpon.com — หน้าแรก: พระคงเหลือ 650 · กลุ่ม 1 **21–27 มี.ค. 2570** · กลุ่ม 2 **รอประกาศ**
- ☐ /rules.php — กติกา 3 รอบ, รับแทนไม่ได้, ข้อความพระอาจารย์
- ☐ สมัครบัญชีของพี่ลภเอง (กลุ่ม 1) → แนบสลิปรูปจากมือถือ → ขึ้น "ย่อเหลือ … KB"
- ☐ บันทึกวันนี้: ศีล 5 + สมาธิ 30 นาที + ทำบุญ "อื่นๆ" 35 บาท → บันทึกได้ · หน้าความคืบหน้าขึ้นตัวเลข
- ☐ ไฟล์สลิปไปอยู่ใน `mongkol_storage/` (ไม่ใช่ใน mongkol.ajpatpon.com/storage)
- ☐ เปิดไฟล์ลับต้องไม่ได้ (403/404): `/config.php` · `/schema.sql` · `/lib/core.php` · `/storage/`
- ☐ ลองติดตั้งเป็นแอป (Add to Home Screen) บน Android / iPhone

## 8. ตั้ง Admin + ค่าตั้ง
phpMyAdmin → แท็บ SQL:
```sql
UPDATE users SET role='admin' WHERE phone='0xxxxxxxxx';   -- เบอร์ของพี่ลภ (10 หลัก ไม่มีขีด)
```
- ถ้าพระอาจารย์ให้วันประกาศโพสต์แล้ว: `UPDATE settings SET value='2026-12-01' WHERE \`key\`='earliest_start_date';` (ตัวอย่างวันที่)
- ยอดต่อรอบเมื่อได้ตัวเลขจริง: `UPDATE settings SET value='40' WHERE \`key\`='default_round_capacity';`
- (หน้า Admin จริงมาใน Phase 2)

## 9. หลังขึ้นระบบ
- ☑ **เปลี่ยนรหัส DB ใหม่** ใน Plesk (รหัสเดิมเคยพิมพ์ในแชท) → แก้ `DB_PASS` ใน config.php ให้ตรง — **พี่ลภทำแล้ว 10 ธ.ค. 69** (เช็กหน้าแรกดึงข้อมูลจาก DB ได้ปกติ)
- ☐ Plesk → **Backup Manager** ตั้ง backup อัตโนมัติ (DB + ไฟล์) อย่างน้อยวันละครั้ง
- ☐ ดูพื้นที่ดิสก์ทุกสัปดาห์ (หน้า Usage Statistics ของ Hostatom)

## อัปเดตโค้ดรอบถัดไป
1. แก้ + ทดสอบบน Docker → commit
2. สร้าง zip ใหม่ (คำสั่งด้านบน) → อัปโหลดทับใน `mongkol.ajpatpon.com/` (**ไม่ทับ config.php** — zip ไม่มีไฟล์นี้อยู่แล้ว)
3. ถ้ามีไฟล์ใน `migrations/` ใหม่ → รันใน phpMyAdmin
4. ถ้าแก้ `app.css` / ไอคอน → เปลี่ยน `CACHE` ใน `sw.js` (เช่น mongkol-v2) ให้มือถือโหลดใหม่ · แก้ `resize.js` → เปลี่ยน `?v=` ใน log.php / register.php
