# CLAUDE.md — ระบบรับพระกริ่งมงคลธรรม

> ตอบภาษาไทยเสมอ (ศัพท์ IT ใช้ English ได้) · กระชับ ทำได้จริง · ห้ามแต่งข้อมูล · แก้ไฟล์เดิม/ลบไฟล์ต้องถามก่อน

## อ่านก่อนทำงาน
- กติกา + Flow + Database: `mongkrontum-webapp-plan.md`
- แบบหน้าจอ (hi-fi, ห้ามลดขนาดตัวอักษร/ปุ่ม): `design_handoff/README.md` + `design_handoff/screenshots/`
- ตัวโค้ดอยู่ที่ `app/` (PHP 8 + MySQL + vanilla JS + PWA)

## กฎสำคัญ
- **Repo GitHub เป็น public** → ห้าม commit `app/config.php`, `app/storage/`, `TumDeeApp/`, รูป/คลิปจาก Facebook, ข้อมูลญาติโยมจริง
- `TumDeeApp/` = ต้นแบบอ้างอิงเท่านั้น ห้ามแก้ ห้ามคัดลอก `config.php` ของมัน
- ห้ามเก็บเลขบัตรประชาชน · ไฟล์สลิป/รูปเก็บใน `STORAGE_DIR` (นอก public) เปิดผ่าน `media.php` ที่เช็กสิทธิ์
- ตัดสต็อก/ให้เลขคิว ต้องใช้ TRANSACTION + `SELECT … FOR UPDATE` ที่ `stock`
- ไอคอนเป็น SVG เส้น stroke 2 (แบบ Lucide) — ห้ามใช้ emoji ในแอป
- สี/ฟอนต์ใช้ CSS variables ใน `app/app.css` เท่านั้น

## Phase
- [~] Phase 1 – MVP: หน้าแรก / สมัคร / บันทึกวันนี้ / ความคืบหน้า + PWA + schema (โค้ดเสร็จ — ยังไม่ได้ทดสอบบน PHP/MySQL จริง)
- [ ] Phase 2 – Admin: ตรวจสลิป, อนุมัติ, เลขคิว, ตัดสต็อก, Export Excel
- [ ] Phase 3 – นัดรอบรับ + QR + จัดส่ง, PDF ผลการปฏิบัติ
- [ ] Phase 4 – LINE OA

## ยังรอคำตอบจากพระอาจารย์ (ห้ามเดาแทน)
- วันที่ประกาศโพสต์ → `settings.earliest_start_date`
- คิวเรียงตามอะไร / ค่าส่ง / รอบรับที่วัด / ใครเป็น Admin
- ศีล 8 นับแทนศีล 5 ได้ไหม → `settings.sila8_counts_as_sila5` (ตอนนี้ = 0 นับแยก)
