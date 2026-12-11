/* Espace contrats : zone de signature, envoi du code, copie du lien */
(function () {
  'use strict';

  // Zone de signature (doigt, stylet ou souris)
  document.querySelectorAll('[data-pad]').forEach(function (canvas) {
    var form = canvas.closest('form');
    var sortie = form.querySelector('[data-pad-valeur]');
    var ctx = canvas.getContext('2d');
    var trace = false, vide = true, dernier = null;

    function dimensionner() {
      var r = canvas.getBoundingClientRect(), ratio = Math.max(window.devicePixelRatio || 1, 2);
      var ancien = vide ? null : canvas.toDataURL();
      canvas.width = Math.round(r.width * ratio);
      canvas.height = Math.round(r.height * ratio);
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#1d2a4a'; ctx.lineWidth = 2.4;
      if (ancien) { var img = new Image(); img.onload = function () { ctx.drawImage(img, 0, 0, r.width, r.height); }; img.src = ancien; }
    }
    function point(e) { var r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    canvas.addEventListener('pointerdown', function (e) {
      e.preventDefault(); canvas.setPointerCapture(e.pointerId); trace = true; dernier = point(e);
      ctx.beginPath(); ctx.arc(dernier.x, dernier.y, 1.1, 0, Math.PI * 2); ctx.fillStyle = ctx.strokeStyle; ctx.fill();
    });
    canvas.addEventListener('pointermove', function (e) {
      if (!trace) return; e.preventDefault(); var p = point(e);
      ctx.beginPath(); ctx.moveTo(dernier.x, dernier.y); ctx.lineTo(p.x, p.y); ctx.stroke(); dernier = p; vide = false;
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (t) { canvas.addEventListener(t, function () { trace = false; }); });
    form.querySelector('[data-pad-effacer]').addEventListener('click', function () {
      ctx.clearRect(0, 0, canvas.width, canvas.height); vide = true; sortie.value = '';
    });
    window.addEventListener('resize', dimensionner);
    dimensionner();

    form.addEventListener('submit', function (e) {
      if (!vide) {
        // Recadre la signature sur un fond blanc pour un PDF net
        var w = canvas.width, h = canvas.height, data = ctx.getImageData(0, 0, w, h).data;
        var x0 = w, y0 = h, x1 = 0, y1 = 0;
        for (var y = 0; y < h; y += 2) for (var x = 0; x < w; x += 2) {
          if (data[(y * w + x) * 4 + 3] > 20) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; }
        }
        var m = 12; x0 = Math.max(0, x0 - m); y0 = Math.max(0, y0 - m); x1 = Math.min(w, x1 + m); y1 = Math.min(h, y1 + m);
        var cw = Math.max(1, x1 - x0), ch = Math.max(1, y1 - y0), echelle = Math.min(1, 900 / cw, 400 / ch);
        var out = document.createElement('canvas');
        out.width = Math.round(cw * echelle); out.height = Math.round(ch * echelle);
        var o = out.getContext('2d'); o.fillStyle = '#fff'; o.fillRect(0, 0, out.width, out.height);
        o.drawImage(canvas, x0, y0, cw, ch, 0, 0, out.width, out.height);
        sortie.value = out.toDataURL('image/png');
      } else if (form.hasAttribute('data-pad-requis')) {
        e.preventDefault();
        alert('Merci de tracer votre signature dans le cadre.');
      }
    });
  });

  // Boutons « effacer » des choix uniques
  document.querySelectorAll('[data-effacer]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('input[name="' + b.getAttribute('data-effacer') + '"]').forEach(function (i) { i.checked = false; });
    });
  });

  // Envoi du code de vérification par e-mail
  var btnCode = document.querySelector('[data-code-url]');
  if (btnCode) {
    var msg = document.querySelector('[data-code-msg]');
    btnCode.addEventListener('click', function () {
      var champ = document.querySelector('[name="c[email]"]');
      var fd = new FormData();
      fd.append('action', 'code');
      fd.append('email', champ ? champ.value : '');
      btnCode.disabled = true; msg.textContent = 'Envoi en cours…';
      fetch(btnCode.getAttribute('data-code-url'), { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) { msg.textContent = d.message; if (d.ok) btnCode.textContent = 'Renvoyer un code'; })
        .catch(function () { msg.textContent = 'Erreur réseau, réessayez.'; })
        .finally(function () { setTimeout(function () { btnCode.disabled = false; }, 45000); });
    });
  }

  // Copier le lien
  document.querySelectorAll('[data-copier]').forEach(function (b) {
    b.addEventListener('click', function () {
      var champ = document.querySelector(b.getAttribute('data-copier'));
      champ.select();
      (navigator.clipboard ? navigator.clipboard.writeText(champ.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
      b.textContent = 'Copié !';
    });
  });
})();
