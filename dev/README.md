# ทดสอบในเครื่องด้วย Docker

```powershell
docker compose -f dev/docker-compose.yml up -d --build
```
เปิด http://localhost:8080 · schema.sql ถูก import อัตโนมัติตอนสร้าง DB ครั้งแรก

| คำสั่ง | ทำอะไร |
|---|---|
| `docker compose -f dev/docker-compose.yml stop` | หยุดชั่วคราว (ข้อมูลยังอยู่) |
| `docker compose -f dev/docker-compose.yml down -v` | ลบทิ้งทั้งหมด รวม DB (ครั้งหน้าจะ import schema ใหม่) |
| `docker compose -f dev/docker-compose.yml exec db mariadb -umongkol_user -pdevpass_local_only mongkol_db` | เข้า SQL |

- `config.docker.php` ถูก mount ทับเป็น `config.php` ใน container — ไม่ต้องสร้าง `app/config.php` ในเครื่อง
- รหัสในไฟล์นี้ใช้ได้เฉพาะ container ในเครื่อง ห้ามใช้บน server จริง
- DB เปิดที่พอร์ต 3307 (ใช้ HeidiSQL/DBeaver ต่อได้)

## บัญชีทดสอบ (สร้างตอนทดสอบ 29 พ.ย. 2569 — มีเฉพาะใน DB ของ Docker)
| เบอร์ | PIN | สถานะ |
|---|---|---|
| 081-234-5678 | 271828 | กลุ่ม 1.1 · ครบเงื่อนไขแล้ว (seed ข้อมูลย้อนหลัง) |
| 089-876-5432 | 314159 | กลุ่ม 2.2 · เพิ่งเริ่ม 29 พ.ย. 2569 |
| 086-111-2222 | 246810 | กลุ่ม 2.1 · สมัคร 30 พ.ย. 69 แต่ปฏิบัติมาก่อน (เริ่ม 20 พ.ย.) → ทดสอบกรอกย้อนช่วง 7 วันแรก |
| 080-000-0001 | 125641 | **Admin** (Phase 2 · 30 พ.ย. 69) → เข้าระบบแล้วไป `/admin/` |
| 086-111-3003 | 5555 | **สามเณร** · ทดสอบยกเว้นข้อศีล (มี 2 ข้อ: ทาน + ภาวนา) |
| 086-111-3001 | 5555 | ฆราวาส กลุ่ม 2 · เทียบกับสามเณร (3 ข้อ) |

> 2 ธ.ค. 69: รัน `migrations/2026-12-02-daily-notes.sql` (บันทึกสั้นๆ รายวัน) ใน Docker แล้ว

> Phase 2: รัน `migrations/2026-12-01-phase2-admin.sql` ใน Docker แล้ว · หลังทดสอบ ใบ 1–3 = อนุมัติแล้ว (คิว 1–3) มีประกาศทดสอบ 1 รายการ

> DB ที่สร้างก่อน 30 พ.ย. 69 ต้องรัน `migrations/2026-11-30-rules-update.sql` (ค่าตั้งกติกาใหม่) — รันใน Docker แล้ว
