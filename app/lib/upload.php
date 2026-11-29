<?php
// อัปโหลดรูป/สลิป → เก็บใน STORAGE_DIR (เปิดตรงไม่ได้ ต้องผ่าน media.php)

const UPLOAD_MAX_BYTES = 10 * 1024 * 1024;   // 10 MB
const UPLOAD_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/heic' => 'heic',
    'image/heif' => 'heic',
    'application/pdf' => 'pdf',
];

/**
 * @param string $field ชื่อ input type=file
 * @param string $sub   โฟลเดอร์ย่อย เช่น 'slips' / 'practice'
 * @return array{ok:bool, path?:string, error?:string, empty?:bool}
 *         path = path แบบ relative กับ STORAGE_DIR (เก็บลง DB)
 */
function save_upload(string $field, string $sub): array {
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'empty' => true];
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'อัปโหลดไฟล์ไม่สำเร็จ กรุณาลองใหม่'];
    }
    if ($f['size'] > UPLOAD_MAX_BYTES) {
        return ['ok' => false, 'error' => 'ไฟล์ใหญ่เกิน 10 MB'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(UPLOAD_TYPES[$mime])) {
        return ['ok' => false, 'error' => 'รองรับเฉพาะรูปภาพ (JPG, PNG, HEIC) หรือ PDF'];
    }
    $dir = rtrim(STORAGE_DIR, '/\\') . '/' . $sub . '/' . date('Y-m');
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
        return ['ok' => false, 'error' => 'ระบบเก็บไฟล์ไม่ได้ กรุณาแจ้งทีมงาน'];
    }
    $name = uid() . '_' . bin2hex(random_bytes(8)) . '.' . UPLOAD_TYPES[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        return ['ok' => false, 'error' => 'บันทึกไฟล์ไม่สำเร็จ กรุณาลองใหม่'];
    }
    return ['ok' => true, 'path' => $sub . '/' . date('Y-m') . '/' . $name];
}

function storage_abs(string $rel): ?string {
    if (str_contains($rel, '..')) return null;
    $p = rtrim(STORAGE_DIR, '/\\') . '/' . $rel;
    return is_file($p) ? $p : null;
}
