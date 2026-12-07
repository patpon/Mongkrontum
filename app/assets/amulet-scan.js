// หลังบ้าน — สแกน QR ด้วยกล้องในหน้าเว็บ (jsQR)
// 1) ช่อง "โค้ดองค์พระ": พิมพ์เลขบนองค์พระ / ยิงด้วยเครื่องสแกน (พิมพ์ลิงก์ QR เข้ามาเอง) / ปุ่ม "สแกน" เปิดกล้อง
//    ปุ่ม [data-scan-for="inputId"] · ช่อง input[data-amulet="จำนวนหลัก"] (มี #inputId-preview แสดงเลขที่อ่านได้)
// 2) หน้าเช็กอิน: ปุ่ม [data-scan-checkin] สแกน QR บัตรคิว → เปิด /admin/checkin.php?t=TOKEN ในแท็บนี้
(function () {
  function loadLib(cb, fallback) {
    if (window.jsQR) return cb();
    var s = document.createElement('script');
    s.src = '/assets/jsqr.js?v=1';
    s.onload = cb;
    s.onerror = function () { alert('โหลดตัวสแกนไม่ได้ — ' + fallback); };
    document.head.appendChild(s);
  }

  function preview(input) {
    var out = document.getElementById(input.id + '-preview');
    if (!out) return;
    var v = input.value, m = v.match(/[?&]c=(\d+)/) || v.match(/(\d+)\D*$/);
    out.textContent = m ? 'อ่านได้: โค้ดองค์พระ ' + String(parseInt(m[1], 10)).padStart(+input.getAttribute('data-amulet') || 4, '0') : '';
  }

  // opt.title หัวแถบ · opt.fallback วิธีอื่นถ้าใช้กล้องไม่ได้ · opt.onResult(text, setHint) คืน true = ปิดกล้อง, false = สแกนต่อ
  function openScanner(opt) {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      alert('เครื่องนี้เปิดกล้องในหน้าเว็บไม่ได้ — ' + opt.fallback); return;
    }
    var box = document.createElement('div');
    box.className = 'scan-overlay';
    box.innerHTML = '<div class="scan-bar"><b></b><button type="button" class="btn-sm">ปิด</button></div>'
                  + '<video playsinline muted></video><div class="scan-hint">เล็ง QR ให้อยู่กลางจอ</div>';
    box.querySelector('b').textContent = opt.title;
    document.body.appendChild(box);
    var video = box.querySelector('video'), hint = box.querySelector('.scan-hint');
    var stream = null, stopped = false, pauseUntil = 0, lastBad = '';
    var canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', { willReadFrequently: true });

    function close() {
      stopped = true;
      if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
      box.remove();
    }
    function setHint(msg) { hint.textContent = msg; }
    box.querySelector('button').addEventListener('click', close);

    function tick() {
      if (stopped) return;
      if (Date.now() >= pauseUntil && video.readyState >= 2 && video.videoWidth) {
        var sc = Math.min(1, 640 / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * sc);
        canvas.height = Math.round(video.videoHeight * sc);
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var r = window.jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' });
        if (r && r.data && r.data !== lastBad) {
          if (navigator.vibrate) navigator.vibrate(80);
          if (opt.onResult(r.data, setHint)) { close(); return; }
          lastBad = r.data;                 // QR ผิดอันเดิม ไม่ต้องเตือนซ้ำทุกเฟรม
          pauseUntil = Date.now() + 1500;
        }
      }
      requestAnimationFrame(tick);
    }

    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
      .then(function (s) { stream = s; video.srcObject = s; video.play(); loadLib(tick, opt.fallback); })
      .catch(function () { close(); alert('เปิดกล้องไม่ได้ (ต้องกดอนุญาตกล้อง) — ' + opt.fallback); });
  }

  function scanAmulet(input) {
    openScanner({
      title: 'สแกน QR หลังกล่องพระ',
      fallback: 'พิมพ์เลขบนองค์พระแทน',
      onResult: function (text) {
        input.value = text;
        preview(input);
        input.focus();
        return true;
      }
    });
  }

  function scanTicket() {
    openScanner({
      title: 'สแกน QR บัตรคิว',
      fallback: 'ค้นด้วยเลขคิว / เบอร์โทรแทน',
      onResult: function (text, setHint) {
        var m = text.match(/[?&]t=([a-f0-9]{32})\b/);
        if (m) {
          setHint('อ่านบัตรคิวได้แล้ว กำลังเปิด…');
          window.location.href = '/admin/checkin.php?t=' + m[1];
          return true;
        }
        setHint(/[?&]c=\d+/.test(text)
          ? 'นี่คือ QR องค์พระ ไม่ใช่บัตรคิว — เล็ง QR ในบัตรคิวของสมาชิก'
          : 'QR นี้ไม่ใช่บัตรคิว — เล็ง QR ในบัตรคิวของสมาชิก');
        return false;
      }
    });
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-scan-for], [data-scan-checkin]');
    if (!b) return;
    e.preventDefault();
    if (b.hasAttribute('data-scan-checkin')) { scanTicket(); return; }
    var input = document.getElementById(b.getAttribute('data-scan-for'));
    if (input) scanAmulet(input);
  });
  document.addEventListener('input', function (e) {
    if (e.target.matches && e.target.matches('[data-amulet]')) preview(e.target);
  });
})();
