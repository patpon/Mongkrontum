// พระกริ่งมงคลธรรม — Service Worker
// เปลี่ยนเลขเวอร์ชันทุกครั้งที่แก้ app.css / ไอคอน เพื่อล้าง cache เก่า
const CACHE = 'mongkol-v28';
const CORE  = [
  '/app.css',
  '/manifest.json',
  '/assets/icon-192.png',
  '/assets/logo-96.png',
];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(CORE)).catch(() => {}));
  self.skipWaiting();
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  const url = new URL(req.url);

  // ข้าม: ไม่ใช่ GET, cross-origin (Google Fonts ให้ browser จัดการเอง)
  if (req.method !== 'GET') return;
  if (url.origin !== self.location.origin) return;

  // ห้าม cache ข้อมูลส่วนตัว (สลิป/รูป) และหน้าที่มีข้อมูลผู้ใช้
  if (url.pathname.startsWith('/media.php')) return;

  // asset นิ่ง: cache-first
  if (url.pathname.startsWith('/assets/') || url.pathname === '/app.css') {
    e.respondWith(
      caches.match(req).then((hit) => hit || fetch(req).then((res) => {
        if (res.ok) {   // เก็บเฉพาะที่โหลดสำเร็จ — ห้ามจำหน้า 403/404 (12 ธ.ค. 69: app.css 403 แล้วถูก cache ค้าง)
          const copy = res.clone();
          caches.open(CACHE).then((c) => c.put(req, copy));
        }
        return res;
      }))
    );
    return;
  }

  // หน้าสาธารณะเท่านั้น (หน้าแรก/กติกา): network-first, offline ค่อยใช้ cache
  // หน้าที่มีข้อมูลส่วนตัว (log/progress/register) ไม่เก็บลง cache
  const PUBLIC_PAGES = ['/', '/index.php', '/rules.php'];
  if (!PUBLIC_PAGES.includes(url.pathname)) return;
  e.respondWith(
    fetch(req).then((res) => {
      if (res.ok && res.type === 'basic') {
        const copy = res.clone();
        caches.open(CACHE).then((c) => c.put(req, copy));
      }
      return res;
    }).catch(() => caches.match(req))
  );
});
