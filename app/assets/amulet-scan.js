// หลังบ้าน — ช่อง "โค้ดองค์พระ": พิมพ์เลขบนองค์พระ / ยิงด้วยเครื่องสแกน (พิมพ์ลิงก์ QR เข้ามาเอง) / ปุ่ม "สแกน" เปิดกล้องในหน้าเว็บ
// ปุ่ม [data-scan-for="inputId"] · ช่อง input[data-amulet="จำนวนหลัก"] (มี #inputId-preview แสดงเลขที่อ่านได้)
(function () {
  function loadLib(cb) {
    if (window.jsQR) return cb();
    var s = document.createElement('script');
    s.src = '/assets/jsqr.js?v=1';
    s.onload = cb;
    s.onerror = function () { alert('โหลดตัวสแกนไม่ได้ — พิมพ์เลขบนองค์พระแทน'); };
    document.head.appendChild(s);
  }

  function preview(input) {
    var out = document.getElementById(input.id + '-preview');
    if (!out) return;
    var v = input.value, m = v.match(/[?&]c=(\d+)/) || v.match(/(\d+)\D*$/);
    out.textContent = m ? 'อ่านได้: โค้ดองค์พระ ' + String(parseInt(m[1], 10)).padStart(+input.getAttribute('data-amulet') || 4, '0') : '';
  }

  function openScanner(input) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      alert('เครื่องนี้เปิดกล้องในหน้าเว็บไม่ได้ — พิมพ์เลขบนองค์พระแทน'); return;
    }
    var box = document.createElement('div');
    box.className = 'scan-overlay';
    box.innerHTML = '<div class="scan-bar"><b>สแกน QR หลังกล่องพระ</b><button type="button" class="btn-sm">ปิด</button></div>'
                  + '<video playsinline muted></video><div class="scan-hint">เล็ง QR ให้อยู่กลางจอ</div>';
    document.body.appendChild(box);
    var video = box.querySelector('video'), stream = null, stopped = false;
    var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });

    function close() {
      stopped = true;
      if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
      box.remove();
    }
    box.querySelector('button').addEventListener('click', close);

    function tick() {
      if (stopped) return;
      if (video.readyState >= 2 && video.videoWidth) {
        var sc = Math.min(1, 640 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * sc);
        canvas.height = Math.round(video.videoHeight * sc);
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var r = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
        if (r && r.data) {
          input.value = r.data;
          if (navigator.vibrate) navigator.vibrate(80);
          close();
          preview(input);
          input.focus();
          return;
        }
      }
      requestAnimationFrame(tick);
    }

    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
      .then(function (s) { stream = s; video.srcObject = s; video.play(); loadLib(tick); })
      .catch(function () { close(); alert('เปิดกล้องไม่ได้ (ต้องกดอนุญาตกล้อง) — พิมพ์เลขบนองค์พระแทน'); });
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-scan-for]');
    if (!b) return;
    e.preventDefault();
    var input = document.getElementById(b.getAttribute('data-scan-for'));
    if (input) openScanner(input);
  });
  document.addEventListener('input', function (e) {
    if (e.target.matches && e.target.matches('[data-amulet]')) preview(e.target);
  });
})();
