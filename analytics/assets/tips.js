// QuietCount · Chris Hoppe · MIT-Lizenz · dev.chrishoppe.de
// Hinweise auf allen Seiten: Statt des grauen Browser-Hinweises (title) erscheint beim Überfahren
// oder per Tab-Taste dasselbe blaue Badge wie bei den Diagrammen. Der Text wird beim ersten Überfahren
// aus title nach data-tip verschoben, damit der Browser seinen eigenen Hinweis nicht zusätzlich zeigt.
// Filterbare Balken und Zeilen zeigen den vollen Namen und was ein Klick bewirkt. Elemente mit
// data-tip-name und data-tip-action (etwa der Knopf „Darstellung“) zeigen beides nebeneinander.
(function () {
  'use strict';
  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
    });
  }

  function init() {
    var root = document.body; if (!root) return;
    var tip = document.createElement('div');
    tip.className = 'qc-tip'; tip.setAttribute('role', 'tooltip'); tip.hidden = true;
    root.appendChild(tip);
    var current = null;

    function adopt(el) {
      var t = el.getAttribute('title');
      el.removeAttribute('title');
      if (!t) return;
      el.setAttribute('data-tip', t);
      if (!el.hasAttribute('aria-label') && (el.getAttribute('role') === 'button' || !el.textContent.trim())) el.setAttribute('aria-label', t);
    }
    // Das Element, zu dem ein Hinweis gehört: Knöpfe und Links behalten ihren eigenen Hinweis,
    // alles andere in einem filterbaren Balken oder einer Zeile zeigt den Filter-Hinweis.
    function target(node) {
      var el = node && node.closest ? node.closest('[title], [data-tip], [data-tip-name], [data-fdim]') : null;
      if (!el || el === tip) return null;
      if (el.hasAttribute('title')) adopt(el);
      var f = el.closest('[data-fdim]');
      if (f && f !== el && !el.matches('button, a')) { el = f; if (el.hasAttribute('title')) adopt(el); }
      if (el.hasAttribute('data-fdim')) el.querySelectorAll('[title]').forEach(adopt);
      return el;
    }
    function content(el) {
      if (el.hasAttribute('data-fdim')) {
        var label = el.querySelector('.bar-label[data-tip], .legend-label[data-tip]');
        var name = label ? label.getAttribute('data-tip') : (el.getAttribute('data-fval') || '');
        var action = el.getAttribute('aria-pressed') === 'true' ? 'Filter aufheben' : 'Klicken zum Filtern';
        return '<strong>' + esc(name) + '</strong><span>' + action + '</span>';
      }
      if (el.hasAttribute('data-tip-name')) {
        return '<strong>' + esc(el.getAttribute('data-tip-name')) + '</strong><span>' + esc(el.getAttribute('data-tip-action') || '') + '</span>';
      }
      var t = el.getAttribute('data-tip');
      return t ? '<span class="qc-tip-text">' + esc(t) + '</span>' : '';
    }
    function show(el, x) {
      var html = el ? content(el) : '';
      current = html ? el : null;
      if (!html) { tip.hidden = true; return; }
      tip.innerHTML = html;
      tip.hidden = false;
      var r = el.getBoundingClientRect(), w = tip.offsetWidth, h = tip.offsetHeight, gap = 8, pad = 8;
      var cx = (x != null && r.width > 160) ? x : r.left + r.width / 2;
      var left = Math.max(pad, Math.min(window.innerWidth - w - pad, cx - w / 2));
      var top = r.top - h - gap;
      if (top < pad) top = r.bottom + gap;
      tip.style.left = Math.round(left) + 'px';
      tip.style.top = Math.round(top) + 'px';
    }
    function hide() { current = null; tip.hidden = true; }

    document.addEventListener('pointermove', function (e) {
      if (e.pointerType !== 'mouse') return;
      var el = target(e.target);
      if (el !== current || (el && el.getBoundingClientRect().width > 160)) show(el, e.clientX);
    });
    document.documentElement.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') hide(); });
    document.addEventListener('pointerdown', hide);
    document.addEventListener('focusin', function (e) {
      var el = e.target.matches && e.target.matches(':focus-visible') ? target(e.target) : null;
      if (el) show(el, null); else hide();
    });
    document.addEventListener('focusout', hide);
    // Beim Scrollen verschwindet der Hinweis; hat das Element den Tastatur-Fokus, wandert er mit.
    window.addEventListener('scroll', function () {
      if (current && current.contains(document.activeElement)) show(current, null); else hide();
    }, {passive: true, capture: true});
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
