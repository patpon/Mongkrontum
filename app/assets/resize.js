// ย่อรูปในเครื่องก่อนอัปโหลด — ประหยัดพื้นที่ hosting + อัปโหลดเร็วบนเน็ตมือถือ
// ใช้กับ <input type="file" data-resize data-resize-label="idของข้อความชื่อไฟล์">
// - รูป: ด้านยาวไม่เกิน 1600px, JPEG 80%  (รูปเล็กอยู่แล้ว ≤ 400 KB ไม่แตะ)
// - PDF / รูปที่ browser เปิดไม่ได้ (เช่น HEIC บน Chrome) / ย่อแล้วใหญ่กว่าเดิม → ส่งต้นฉบับ
// - ระหว่างย่อ ปุ่ม submit ในฟอร์มจะถูกปิดไว้ชั่วคราว
(function () {
  'use strict';
  var MAX_SIDE = 1600, QUALITY = 0.8, SKIP_BELOW = 400 * 1024;

  function kb(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.round(n / 1024) + ' KB'; }

  function viaImg(file) {
    return new Promise(function (res, rej) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () { URL.revokeObjectURL(url); res(img); };
      img.onerror = function () { URL.revokeObjectURL(url); rej(new Error('decode')); };
      img.src = url;
    });
  }

  function load(file) {
    if (window.createImageBitmap) {
      return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () { return viaImg(file); });
    }
    return viaImg(file);
  }

  function shrink(file) {
    if (!file || file.type === 'application/pdf' || file.type === 'image/gif') return Promise.resolve(file);
    return load(file).then(function (img) {
      var w = img.width, h = img.height, s = Math.min(1, MAX_SIDE / Math.max(w, h));
      if (s === 1 && file.size <= SKIP_BELOW) { if (img.close) img.close(); return file; }
      var c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(w * s));
      c.height = Math.max(1, Math.round(h * s));
      var ctx = c.getContext('2d');
      ctx.fillStyle = '#fff';                      // PNG โปร่งใส → พื้นขาว
      ctx.fillRect(0, 0, c.width, c.height);
      ctx.drawImage(img, 0, 0, c.width, c.height);
      if (img.close) img.close();
      return new Promise(function (res) {
        c.toBlob(function (b) {
          if (!b || b.size >= file.size) return res(file);
          var name = (file.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg';
          try { res(new File([b], name, { type: 'image/jpeg', lastModified: Date.now() })); }
          catch (e) { res(file); }               // browser เก่าที่สร้าง File ไม่ได้
        }, 'image/jpeg', QUALITY);
      });
    }).catch(function () { return file; });
  }

  function setBusy(form, busy) {
    if (!form) return;
    form.querySelectorAll('button[type=submit]').forEach(function (b) {
      if (busy) { b.dataset.wasDisabled = b.disabled ? '1' : ''; b.disabled = true; }
      else if (!b.dataset.wasDisabled) { b.disabled = false; }
    });
  }

  document.addEventListener('change', function (e) {
    var input = e.target;
    if (!input.matches || !input.matches('input[type=file][data-resize]')) return;
    var file = input.files && input.files[0];
    if (!file) return;
    var label = input.dataset.resizeLabel ? document.getElementById(input.dataset.resizeLabel) : null;
    if (label) label.textContent = 'กำลังเตรียมรูป…';
    setBusy(input.form, true);

    shrink(file).then(function (out) {
      if (out !== file) {
        try {
          var dt = new DataTransfer();
          dt.items.add(out);
          input.files = dt.files;                 // ไม่ยิง change ซ้ำ
        } catch (err) { out = file; }             // แทนไฟล์ไม่ได้ → ส่งต้นฉบับ
      }
      if (label) {
        label.textContent = 'เลือกแล้ว: ' + file.name
          + (out !== file ? ' (ย่อเหลือ ' + kb(out.size) + ')' : ' (' + kb(file.size) + ')');
      }
    }).finally(function () { setBusy(input.form, false); });
  });

  window.MongkolResize = { shrink: shrink };     // ไว้ทดสอบ
})();
