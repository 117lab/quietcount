// QuietCount · Chris Hoppe · MIT-Lizenz · dev.chrishoppe.de
(function () {
  'use strict';

  var script = document.currentScript || (function () {
    var scripts = document.getElementsByTagName('script');
    return scripts[scripts.length - 1];
  })();
  if (!script) return;

  var site = script.getAttribute('data-site') || 'default';
  var endpoint = script.getAttribute('data-endpoint');
  try {
    endpoint = endpoint || new URL('collect.php', script.src).href;
  } catch (e) {
    endpoint = endpoint || '/analytics/collect.php';
  }

  var trackAnalytics = script.getAttribute('data-track-analytics') === '1';
  if (!trackAnalytics && location.pathname.indexOf('/analytics/') === 0) return;

  var optOutKey = 'sa_rum_disabled_' + site;
  function rumMode() {
    try { return String(new URLSearchParams(location.search || '').get('rum') || '').toLowerCase(); } catch (e) { return ''; }
  }
  function optOutGet() {
    try { return window.localStorage && localStorage.getItem(optOutKey) === '1'; } catch (e) { return false; }
  }
  function optOutSet(value) {
    try {
      if (!window.localStorage) return;
      if (value) localStorage.setItem(optOutKey, '1');
      else localStorage.removeItem(optOutKey);
    } catch (e) {}
  }

  // Gerät dauerhaft ausgenommen (Schalter auf der Integrationsseite, gilt für alle Site-IDs dieser Domain).
  var deviceIgnoreKey = 'qc_ignore_device';
  function deviceIgnored() {
    try { return window.localStorage && localStorage.getItem(deviceIgnoreKey) === '1'; } catch (e) { return false; }
  }

  // Der Schalter verschwindet gleich wieder aus der Adresszeile, damit ihn niemand versehentlich
  // weitergibt (und so bei anderen die Zählung ab- oder anschaltet).
  function rumClean() {
    try {
      var u = new URL(location.href);
      u.searchParams.delete('rum');
      history.replaceState(history.state, '', u.pathname + u.search + u.hash);
    } catch (e) {}
  }

  var rum = rumMode();
  if (rum === 'enable' || rum === 'disable') rumClean();
  if (rum === 'enable') {
    optOutSet(false);
    try { if (window.localStorage) localStorage.removeItem(deviceIgnoreKey); } catch (e) {}
  }
  if (rum === 'disable') {
    optOutSet(true);
    return;
  }
  if (optOutGet() || deviceIgnored()) return;

  // Aufrufe über Links aus dem Dashboard tragen die Markierung #qc-skip. Sie werden nicht gezählt,
  // ebenso alle weiteren Seiten in diesem Tab. Die Markierung verschwindet gleich wieder aus der Adresse.
  var skipTabKey = 'qc_skip_tab';
  // Erkannt wird die Markierung auch an Adressen, die schon einen Anker haben:
  // #anker&qc-skip, #anker#qc-skip oder #qc-skip#anker.
  var skipMatch = /(^#|[#&])qc-skip(?=[#&]|$)/.exec(location.hash || '');
  if (skipMatch) {
    try { window.sessionStorage.setItem(skipTabKey, '1'); } catch (e) {}
    var restHash = location.hash.slice(0, skipMatch.index) + location.hash.slice(skipMatch.index + skipMatch[0].length);
    if (restHash && restHash.charAt(0) !== '#') restHash = '#' + restHash.slice(1);
    // Bleibt ein Anker übrig, wird er über location.replace gesetzt: Ohne Neuladen und ohne neuen
    // Verlaufseintrag, aber mit einem echten hashchange und dem Sprung zum Anker. So reagieren auch
    // Seiten, die den Anker schon vor dem Tracker gelesen haben (z. B. #eintrag-123&qc-skip als
    // Ganzes) und auf hashchange hören. replaceState allein löst kein hashchange aus.
    var cleanUrl = location.pathname + location.search + (restHash.length > 1 ? restHash : '');
    try {
      if (restHash.length > 1) location.replace(cleanUrl);
      else history.replaceState(history.state, '', cleanUrl);
    } catch (e) {
      try { history.replaceState(history.state, '', cleanUrl); } catch (e2) {}
    }
    return;
  }
  try { if (window.sessionStorage && sessionStorage.getItem(skipTabKey) === '1') return; } catch (e) {}

  // Do-Not-Track und Global Privacy Control: Nichts speichern, nichts senden. Mit data-respect-dnt="0"
  // (und RESPECT_DO_NOT_TRACK = false in config.php) lässt sich das abschalten.
  var respectDnt = script.getAttribute('data-respect-dnt') !== '0';
  if (respectDnt && (navigator.doNotTrack === '1' || window.doNotTrack === '1' || navigator.globalPrivacyControl === true)) return;

  // pageStartedAt: Seitenaufruf.
  // segmentStartedAt: Beginn der aktuell sichtbaren Phase; jede Phase wird per pageleave gemeldet.
  var pageStartedAt = Date.now();
  var segmentStartedAt = pageStartedAt;
  var maxScroll = 0;
  var sentLeave = false;
  var perfSent = false;
  var perf = { load_time: null, fcp: null, lcp: null, cls: null, inp: null };

  function randomId() {
    if (window.crypto && crypto.getRandomValues) {
      var arr = new Uint32Array(4);
      crypto.getRandomValues(arr);
      return Array.prototype.map.call(arr, function (n) { return n.toString(16); }).join('');
    }
    return String(Date.now()) + String(Math.random()).slice(2);
  }

  function storageGet(type, key) {
    try { return window[type].getItem(key); } catch (e) { return null; }
  }
  function storageSet(type, key, value) {
    try { window[type].setItem(key, value); } catch (e) {}
  }

  // Eine Sitzung endet nach 30 Minuten ohne Aktivität; danach beginnt beim nächsten Seitenaufruf eine neue,
  // auch wenn der Tab die ganze Zeit offen war.
  var sessionTimeoutMs = 30 * 60 * 1000;
  var sessionKey = 'sa_session_' + site;
  var sessionSeenKey = 'sa_session_seen_' + site;
  var sessionId = storageGet('sessionStorage', sessionKey);
  var sessionSeen = parseInt(storageGet('sessionStorage', sessionSeenKey) || '0', 10);
  function touchSession() {
    var now = Date.now();
    // Vor jedem Signal prüfen: Liegt die letzte Aktivität zu lange zurück, beginnt eine neue Sitzung.
    if (!sessionId || !sessionSeen || now - sessionSeen > sessionTimeoutMs) {
      sessionId = randomId();
      storageSet('sessionStorage', sessionKey, sessionId);
    }
    sessionSeen = now;
    storageSet('sessionStorage', sessionSeenKey, String(now));
  }

  var returningEnabled = script.getAttribute('data-returning-visitors') === '1';
  var visitorId = '';
  var returning = false;
  if (returningEnabled) {
    var visitorKey = 'sa_visitor_' + site;
    visitorId = storageGet('localStorage', visitorKey);
    if (visitorId) returning = true;
    if (!visitorId) {
      visitorId = randomId();
      storageSet('localStorage', visitorKey, visitorId);
    }
  }

  function getUtm() {
    var p = new URLSearchParams(location.search || '');
    return {
      source: p.get('utm_source') || '',
      medium: p.get('utm_medium') || '',
      campaign: p.get('utm_campaign') || '',
      term: p.get('utm_term') || '',
      content: p.get('utm_content') || ''
    };
  }

  function clientInfo() {
    return {
      language: navigator.language || '',
      timezone: (Intl.DateTimeFormat && Intl.DateTimeFormat().resolvedOptions().timeZone) || '',
      screen: (window.screen && screen.width && screen.height) ? (screen.width + 'x' + screen.height) : '',
      viewport: window.innerWidth + 'x' + window.innerHeight,
      color_depth: window.screen && screen.colorDepth ? String(screen.colorDepth) : ''
    };
  }

  function cleanHash() {
    var h = location.hash || '';
    if (!h || h === '#') return '';

    try { h = decodeURIComponent(h); } catch (e) {}
    h = h.replace(/[\r\n\t]/g, '').trim();
    if (!/^#[A-Za-z0-9][A-Za-z0-9_.:-]{1,160}$/.test(h)) return '';
    return h;
  }

  function cleanQuery() {
    var q = location.search || '';
    if (!q || q === '?') return '';
    q = q.replace(/[\r\n\t]/g, '').trim();
    if (q.length > 500) q = q.slice(0, 500);
    return q;
  }

  function basePath() {
    return location.pathname || '/';
  }

  function pathWithHash() {
    return basePath() + cleanHash();
  }

  function fullClientPath() {
    return basePath() + cleanQuery() + cleanHash();
  }

  function payload(type, extra) {
    extra = extra || {};
    var data = {
      site: site,
      type: type,
      url: location.href,
      path: basePath(),
      query: cleanQuery(),
      hash: cleanHash(),
      path_with_hash: pathWithHash(),
      full_path: fullClientPath(),
      title: document.title || '',
      referrer: document.referrer || '',
      session_id: sessionId,
      visitor_id: visitorId,
      returning: returning,
      utm: getUtm(),
      client: clientInfo(),
      metrics: extra.metrics || {},
      event: extra.event || {},
      error: extra.error || {}
    };
    // Ferngesteuerte Browser (Puppeteer, Playwright, Selenium) setzen navigator.webdriver.
    // collect.php verwirft solche Aufrufe, solange Bots ignoriert werden.
    try { if (navigator.webdriver === true) data.automated = true; } catch (e) {}
    return data;
  }

  function send(type, extra, useBeacon) {
    touchSession();
    var body = JSON.stringify(payload(type, extra));
    if (useBeacon && navigator.sendBeacon) {
      try {
        var blob = new Blob([body], { type: 'application/json' });
        if (navigator.sendBeacon(endpoint, blob)) return;
      } catch (e) {}
    }
    try {
      fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: body,
        keepalive: !!useBeacon,
        credentials: 'omit'
      }).catch(function () {});
    } catch (e) {}
  }

  function updateScroll() {
    var doc = document.documentElement;
    var body = document.body;
    var scrollTop = window.pageYOffset || doc.scrollTop || body.scrollTop || 0;
    var height = Math.max(body.scrollHeight, doc.scrollHeight, body.offsetHeight, doc.offsetHeight, body.clientHeight, doc.clientHeight);
    var viewport = window.innerHeight || doc.clientHeight || 0;
    var pct = height <= viewport ? 100 : Math.round(((scrollTop + viewport) / height) * 100);
    if (pct > maxScroll) maxScroll = Math.min(100, pct);
  }

  function leave() {
    if (sentLeave) return;
    sentLeave = true;
    // Seit über 30 Minuten kein Signal mehr (Seite offen, aber niemand hat sie bedient): Der Besuch ist
    // schon zu Ende. Ein Verlassen-Signal bekäme jetzt eine neue Sitzung ohne Seitenaufruf.
    if (sessionExpired(Date.now())) return;
    updateScroll();
    send('pageleave', { metrics: { duration: Math.round((Date.now() - segmentStartedAt) / 1000), scroll_depth: maxScroll } }, true);
    if (!perfSent) {
      perfSent = true;
      send('perf', { metrics: perf }, true);
    }
  }

  // Nach Tab-Wechsel oder Rückkehr aus dem Back-/Forward-Cache neue sichtbare Phase beginnen.
  function resume() {
    if (!sentLeave) return;
    sentLeave = false;
    segmentStartedAt = Date.now();
    lastActiveAt = segmentStartedAt;
    // Rückkehr nach mehr als 30 Minuten: Neue Sitzung mit eigenem Seitenaufruf, sonst ginge der Besuch verloren.
    if (sessionExpired(segmentStartedAt)) restartPage(segmentStartedAt);
  }

  function sessionExpired(now) {
    return !!sessionSeen && now - sessionSeen > sessionTimeoutMs;
  }

  function restartPage(now) {
    pageStartedAt = now;
    segmentStartedAt = now;
    maxScroll = 0;
    updateScroll();
    send('pageview', { metrics: {} }, false);
  }

  // Bedienung der Seite: Mausrad, Taste, Mausklick, Berührung. Gemerkt wird nur der Zeitpunkt im Speicher
  // der Seite; gesendet oder im Browser gespeichert wird davon nichts.
  var lastActiveAt = pageStartedAt;
  function active() {
    var now = Date.now();
    lastActiveAt = now;
    // Die Seite war die ganze Zeit zu sehen, wurde aber über 30 Minuten nicht bedient und hat deshalb keine
    // Signale mehr gesendet: Wie bei der Rückkehr in den Tab beginnt ein neuer Besuch mit eigenem Seitenaufruf.
    if (!sentLeave && sessionExpired(now)) restartPage(now);
  }
  ['wheel', 'keydown', 'mousedown', 'touchstart'].forEach(function (name) {
    window.addEventListener(name, active, { passive: true, capture: true });
  });

  window.addEventListener('scroll', updateScroll, { passive: true });
  window.addEventListener('pagehide', leave);
  window.addEventListener('pageshow', function (event) {
    if (event.persisted) resume();
  });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') leave();
    else if (document.visibilityState === 'visible') resume();
  });

  // Herzschlag alle 30 Sekunden, solange die Seite zu sehen ist und in den letzten 30 Minuten bedient wurde.
  // So zählt auch langes Lesen mit gelegentlichem Scrollen ganz; ein vergessener offener Tab sendet nicht endlos.
  var heartbeatIntervalMs = 30000;
  var heartbeatMaxMs = 30 * 60 * 1000;
  function heartbeat() {
    if (sentLeave) return;
    if (document.visibilityState && document.visibilityState !== 'visible') return;
    var now = Date.now();
    var segmentElapsed = now - segmentStartedAt;
    if (segmentElapsed < heartbeatIntervalMs || now - lastActiveAt > heartbeatMaxMs) return;
    updateScroll();
    send('heartbeat', { metrics: { duration: Math.round(segmentElapsed / 1000), scroll_depth: maxScroll } }, false);
  }
  window.setInterval(heartbeat, heartbeatIntervalMs);

  window.addEventListener('error', function (event) {
    send('error', { error: { message: event.message || 'JavaScript error', source: event.filename || '', line: event.lineno || null, column: event.colno || null } }, true);
  });
  window.addEventListener('unhandledrejection', function (event) {
    var reason = event.reason;
    var message = reason && reason.message ? reason.message : String(reason || 'Unhandled promise rejection');
    send('error', { error: { message: message, source: 'promise', line: null, column: null } }, true);
  });

  function cleanText(value, max) {
    value = String(value || '').replace(/\s+/g, ' ').trim();
    if (value.length > max) value = value.slice(0, max - 1) + '…';
    return value;
  }

  function cssPath(el) {
    if (!el || !el.tagName) return '';
    if (el.id) return '#' + cleanText(el.id, 80);
    var parts = [];
    while (el && el.nodeType === 1 && el !== document.body && parts.length < 4) {
      var part = el.tagName.toLowerCase();
      var cls = (el.className && typeof el.className === 'string') ? el.className.split(/\s+/).filter(Boolean).slice(0, 2) : [];
      if (cls.length) part += '.' + cls.join('.');
      parts.unshift(part);
      el = el.parentElement;
    }
    return parts.join(' > ');
  }

  function findTrackableClickTarget(start) {
    var el = start;
    while (el && el !== document) {
      if (el.matches && (
        el.matches('[data-track-event]') ||
        el.matches('[data-track-click]') ||
        el.matches('[data-track-modal]') ||
        el.matches('[data-bs-toggle="modal"]') ||
        el.matches('[data-toggle="modal"]') ||
        el.matches('[aria-haspopup="dialog"]') ||
        el.matches('a[href^="#"]') ||
        el.matches('a[href]') ||
        el.matches('button') ||
        el.matches('input[type="button"], input[type="submit"]') ||
        el.matches('[role="button"]') ||
        el.matches('[onclick]')
      )) return el;
      el = el.parentNode;
    }
    return null;
  }

  function isCloseClickTarget(el, label) {
    if (!el || !el.getAttribute) return false;
    
    if (el.getAttribute('data-track-event') || el.getAttribute('data-track-click')) return false;

    var closeSelector = '[data-bs-dismiss="modal"], [data-dismiss="modal"], [data-close], [data-modal-close], .btn-close, .modal-close, .close';
    try {
      if (el.matches && el.matches(closeSelector)) return true;
      if (el.closest && el.closest(closeSelector)) return true;
    } catch (e) {}

    var aria = cleanText(el.getAttribute('aria-label') || el.getAttribute('title') || '', 80).toLowerCase();
    var text = cleanText(label || el.textContent || el.value || '', 80).toLowerCase();
    var value = (aria || text).replace(/ß/g, 'ss');
    return value === 'schliessen' || value === 'schließen' || value === 'close' || value === 'x' || value === '×';
  }

  // Ausgehende Links, Downloads, E-Mail- und Telefon-Links bekommen eine eigene Kategorie,
  // damit das Dashboard sie getrennt zeigen kann. Bei Links werden Parameter (?…) nicht übertragen.
  var downloadExt = /\.(pdf|zip|rar|7z|gz|tgz|tar|dmg|exe|msi|pkg|apk|ipa|iso|docx?|xlsx?|pptx?|odt|ods|odp|csv|txt|rtf|epub|mobi|mp3|wav|m4a|mp4|mov|avi|webm|ics|vcf|key|numbers|pages|svg|psd|ai|eps|json|xml)$/i;
  function linkEvent(el) {
    if (!el || !el.tagName || el.tagName.toLowerCase() !== 'a' || !el.getAttribute('href')) return null;
    if (el.getAttribute('data-track-event')) return null;
    var protocol = String(el.protocol || '').toLowerCase();
    var href = el.getAttribute('href') || '';
    if (protocol === 'mailto:') {
      var addr = cleanText(decodeSafe(href.replace(/^mailto:/i, '').split('?')[0]), 160).toLowerCase();
      return { name: 'E-Mail: ' + addr, category: 'E-Mail', label: 'mailto:' + addr };
    }
    if (protocol === 'tel:') {
      var num = cleanText(decodeSafe(href.replace(/^tel:/i, '')).replace(/[^0-9+*#]/g, ''), 60);
      return { name: 'Telefon: ' + num, category: 'Telefon', label: 'tel:' + num };
    }
    if (protocol !== 'http:' && protocol !== 'https:') return null;
    var target = (el.origin || (protocol + '//' + el.host)) + (el.pathname || '/');
    var file = '';
    if (el.hasAttribute('download') || downloadExt.test(el.pathname || '')) {
      file = el.getAttribute('download') || decodeSafe(String(el.pathname || '').split('/').pop() || '');
    }
    if (file) return { name: 'Download: ' + cleanText(file, 120), category: 'Download', label: cleanText(target, 240) };
    if (el.hostname && el.hostname !== location.hostname) {
      return { name: 'Outbound: ' + el.hostname.replace(/^www\./i, ''), category: 'Outbound-Klick', label: cleanText(target, 240) };
    }
    return null;
  }
  function decodeSafe(value) {
    try { return decodeURIComponent(value); } catch (e) { return String(value || ''); }
  }

  var pendingSubmitClick = null;

  document.addEventListener('click', function (event) {
    var el = findTrackableClickTarget(event.target);
    if (!el) return;
    if (el.closest && el.closest('[data-track-ignore]')) return;

    var linkInfo = linkEvent(el);
    if (linkInfo) {
      send('click', { event: { name: cleanText(linkInfo.name, 160), category: linkInfo.category, label: linkInfo.label, value: null } }, true);
      return;
    }

    var href = el.getAttribute && el.getAttribute('href') ? el.getAttribute('href') : '';
    var isOutbound = false;
    try { isOutbound = !!(el.hostname && el.hostname !== location.hostname); } catch (e) {}

    var configuredName = el.getAttribute && el.getAttribute('data-track-event');
    var label = (el.getAttribute && (el.getAttribute('data-track-label') || el.getAttribute('aria-label') || el.getAttribute('title'))) ||
      href || el.value || el.textContent || cssPath(el) || 'Element';
    if (isCloseClickTarget(el, label)) return;

    var shortLabel = cleanText(label, 64);
    var name = configuredName || (isOutbound ? ('Outbound: ' + (el.hostname || shortLabel)) : ('Klick: ' + shortLabel));
    var sendClick = function () {
      send('click', { event: {
        name: cleanText(name, 160),
        category: isOutbound ? 'Outbound-Klick' : 'Klick',
        label: cleanText(label, 240),
        value: null
      } }, true);
    };

    // Absende-Knopf eines Formulars: Wird das Formular gesendet, zählt nur "Formular gesendet" und
    // nicht zusätzlich der Klick. Das submit-Ereignis folgt direkt auf den Klick, deshalb wartet der
    // Klick einen Moment. Ohne Absenden (z. B. Pflichtfeld leer) oder mit eigenem data-track-event
    // wird der Klick wie gewohnt gezählt.
    var submitForm = null;
    try { if (!configuredName && el.form && (el.type === 'submit' || el.type === 'image')) submitForm = el.form; } catch (e) {}
    if (submitForm) {
      if (pendingSubmitClick) { clearTimeout(pendingSubmitClick.timer); pendingSubmitClick.run(); }
      pendingSubmitClick = { form: submitForm, run: sendClick, timer: setTimeout(function () { pendingSubmitClick = null; sendClick(); }, 0) };
      return;
    }
    sendClick();
  }, true);

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || !form.tagName || form.tagName.toLowerCase() !== 'form') return;
    if (pendingSubmitClick && pendingSubmitClick.form === form) { clearTimeout(pendingSubmitClick.timer); pendingSubmitClick = null; }
    var name = form.getAttribute('data-track-event') || form.getAttribute('name') || form.getAttribute('id') || 'Formular gesendet';
    send('formsubmit', { event: { name: name, category: 'Form', label: location.pathname, value: 1 } }, true);
  }, true);

  // Ladezeiten zaehlen nur, solange die Seite sichtbar war (wie bei Googles Web Vitals):
  // In einem Hintergrund-Tab wartet der Browser mit dem Zeichnen, dann wuerden FCP/LCP
  // die Zeit bis zum Anklicken des Tabs messen statt der echten Ladezeit.
  var firstHiddenTime = (document.visibilityState === 'hidden' && !document.prerendering) ? 0 : Infinity;
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden' && firstHiddenTime === Infinity) {
      firstHiddenTime = (window.performance && performance.now) ? performance.now() : 0;
    }
  }, true);

  try {
    if ('PerformanceObserver' in window) {
      new PerformanceObserver(function (list) {
        list.getEntries().forEach(function (entry) {
          if (entry.name === 'first-contentful-paint' && entry.startTime < firstHiddenTime) perf.fcp = Math.round(entry.startTime);
        });
      }).observe({ type: 'paint', buffered: true });
      new PerformanceObserver(function (list) {
        var entries = list.getEntries();
        var last = entries[entries.length - 1];
        if (last && last.startTime < firstHiddenTime) perf.lcp = Math.round(last.startTime);
      }).observe({ type: 'largest-contentful-paint', buffered: true });
      new PerformanceObserver(function (list) {
        list.getEntries().forEach(function (entry) {
          if (!entry.hadRecentInput) perf.cls = Math.round(((perf.cls || 0) + entry.value) * 1000) / 1000;
        });
      }).observe({ type: 'layout-shift', buffered: true });
      if (PerformanceObserver.supportedEntryTypes && PerformanceObserver.supportedEntryTypes.indexOf('event') >= 0) {
        new PerformanceObserver(function (list) {
          list.getEntries().forEach(function (entry) {
            if (entry.duration && (!perf.inp || entry.duration > perf.inp)) perf.inp = Math.round(entry.duration);
          });
        }).observe({ type: 'event', durationThreshold: 40, buffered: true });
      }
    }
  } catch (e) {}

  

  // Nicht gefundene Seiten (404): Ausdrücklich per data-not-found am Skript oder window.quietcountNotFound,
  // sonst anhand eines typischen Seitentitels ("404", "Seite nicht gefunden", "Page not found").
  function isNotFoundPage() {
    try {
      if (script && script.hasAttribute && script.hasAttribute('data-not-found')) return script.getAttribute('data-not-found') !== 'false';
      if (window.quietcountNotFound === true) return true;
      return /^\s*(404\b|fehler 404|error 404|seite nicht gefunden|page not found|nicht gefunden|not found)/i.test(document.title || '');
    } catch (e) { return false; }
  }

  window.addEventListener('load', function () {
    setTimeout(function () {
      try {
        var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
        if (nav) perf.load_time = Math.round(nav.loadEventEnd || nav.duration || 0);
        else if (performance.timing) perf.load_time = Math.max(0, performance.timing.loadEventEnd - performance.timing.navigationStart);
        if (perf.load_time !== null && perf.load_time >= firstHiddenTime) perf.load_time = null;
      } catch (e) {}
      updateScroll();
      send('pageview', isNotFoundPage() ? { metrics: perf, event: { name: '404', category: '404', label: '', value: null } } : { metrics: perf }, false);
    }, 0);
  });

  var initialHash = cleanHash();
  var lastTrackedHashPath = shouldTrackHash(initialHash) ? pathWithHash() : '';
  var lastSeenHashPath = pathWithHash();
  var hashTrackTimer = null;

  function shouldTrackHash(h) {
    if (!h) return false;
    var value = String(h).replace(/^#/, '').trim();
    if (!value || value.toLowerCase() === 'top') return false;
    return true;
  }

  function trackHashPageview() {
    var h = cleanHash();
    if (!shouldTrackHash(h)) return;
    var p = pathWithHash();
    if (p === lastTrackedHashPath) return;
    lastTrackedHashPath = p;
    lastSeenHashPath = p;
    send('pageview', { metrics: { hash_pageview: 1 } }, false);
  }

  function scheduleHashPageview() {
    clearTimeout(hashTrackTimer);
    hashTrackTimer = setTimeout(trackHashPageview, 120);
  }

  window.addEventListener('hashchange', scheduleHashPageview, true);

  setInterval(function () {
    var p = pathWithHash();
    if (p !== lastSeenHashPath) {
      lastSeenHashPath = p;
      scheduleHashPageview();
    }
  }, 500);

  window.addEventListener('load', function () {
    setTimeout(trackHashPageview, 500);
  });

  window.analyticsTrack = function (name, properties) {
    properties = properties || {};
    send('event', { event: { name: name, category: properties.category || 'Custom', label: properties.label || '', value: properties.value || null } }, false);
  };
})();
