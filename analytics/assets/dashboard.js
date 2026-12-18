// QuietCount · Chris Hoppe · MIT-Lizenz · dev.chrishoppe.de
(function () {
  'use strict';

  var palette = ['#0b1f3a','#3d6bb3','#f5b941','#9fb1cc','#c6a15a','#5f7fa8','#d9dfe8','#8a5a00'];
  var state = { data: null, filters: {} };
  var fmt = new Intl.NumberFormat('de-DE');

  // Farben, die vom hellen oder dunklen Design abhängen (siehe --chart-ink und --heat-rgb im CSS).
  function cssVar(name, fallback) {
    var v = window.getComputedStyle ? getComputedStyle(document.documentElement).getPropertyValue(name) : '';
    v = String(v || '').trim();
    return v || fallback;
  }
  function chartInk() { return cssVar('--chart-ink', '#0b1f3a'); }
  function paletteColor(i) { return i % palette.length === 0 ? chartInk() : palette[i % palette.length]; }

  // ---------- Filter per Klick ----------
  // Ein Klick auf einen Eintrag (Seite, Quelle, Land ...) filtert das ganze Dashboard nach den
  // Sitzungen, auf die er zutrifft. Filter gelten nur in diesem Tab (sessionStorage).
  var FILTER_LABELS = {source:'Quelle', referrer:'Referrer', country:'Land', city:'Stadt', region:'Region', browser:'Browser', os:'System', device:'Gerät', language:'Sprache', utm_source:'UTM Source', utm_medium:'UTM-Medium', utm_campaign:'Kampagne', page:'Seite', entry:'Einstieg', exit:'Ausstieg', event:'Event', goal:'Ziel', link:'Link', search:'Suche'};
  var FILTER_DIMS = {sourceLegend:'source', countryBars:'country', cityBars:'city', deviceLegend:'device', browserBars:'browser', osBars:'os', languageBars:'language', pageTable:'page', entryTable:'entry', exitTable:'exit', slowTable:'page', referrerTable:'referrer', utmSourceTable:'utm_source', utmMediumTable:'utm_medium', utmCampaignTable:'utm_campaign', eventTable:'event', goalTable:'goal', outboundTable:'link', downloadTable:'link', contactTable:'link', notFoundTable:'page', searchTable:'search'};
  var FILTER_STORAGE_KEY = 'quietcount_filters';
  try {
    var savedFilters = JSON.parse(window.sessionStorage.getItem(FILTER_STORAGE_KEY) || '{}');
    if (savedFilters && typeof savedFilters === 'object') Object.keys(savedFilters).forEach(function (k) {
      if (FILTER_LABELS[k] && typeof savedFilters[k] === 'string') state.filters[k] = savedFilters[k];
    });
  } catch (e) {}
  function saveFilters() { try { window.sessionStorage.setItem(FILTER_STORAGE_KEY, JSON.stringify(state.filters)); } catch (e) {} }
  function filterAttrs(listId, value) {
    var dim = FILTER_DIMS[listId];
    if (!dim) return '';
    var v = String(value == null ? '' : value);
    var active = state.filters[dim] === v;
    return ' data-fdim="' + dim + '" data-fval="' + escapeHtml(v) + '" tabindex="0" role="button" aria-pressed="' + (active ? 'true' : 'false') + '" title="' + escapeHtml(active ? 'Filter aufheben' : 'Nach „' + v + '“ filtern') + '"';
  }
  function filterClass(listId, value) {
    var dim = FILTER_DIMS[listId];
    if (!dim) return '';
    return ' is-filterable' + (state.filters[dim] === String(value == null ? '' : value) ? ' is-active' : '');
  }
  function setFilter(dim, value) {
    if (value === null) delete state.filters[dim]; else state.filters[dim] = value;
    saveFilters();
    try { window.localStorage.setItem('qc_filter_tip_seen', '1'); } catch (e) {}
    renderFilterBar();
    load();
  }
  function renderFilterBar() {
    var bar = $('filterBar'); if (!bar) return;
    var keys = Object.keys(state.filters);
    var tip = $('filterTip');
    if (tip) {
      var seen = false;
      try { seen = window.localStorage.getItem('qc_filter_tip_seen') === '1'; } catch (e) {}
      tip.classList.toggle('hidden', seen || keys.length > 0);
    }
    bar.classList.toggle('hidden', !keys.length);
    if (!keys.length) { bar.innerHTML = ''; return; }
    bar.innerHTML = '<span class="filter-bar-label"><i class="bi bi-funnel-fill" aria-hidden="true"></i> Gefiltert nach</span>' +
      keys.map(function (k) {
        return '<button type="button" class="filter-chip" data-remove-filter="' + k + '" title="Filter entfernen"><span class="filter-chip-dim">' + escapeHtml(FILTER_LABELS[k]) + ':</span> <span class="filter-chip-value">' + escapeHtml(state.filters[k]) + '</span> <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden"> entfernen</span></button>';
      }).join('') +
      (keys.length > 1 ? '<button type="button" class="filter-clear" data-remove-filter="*">Alle entfernen</button>' : '');
  }
  function addRequestParams(url) {
    Object.keys(state.filters).forEach(function (k) { url.searchParams.set('f_' + k, state.filters[k]); });
    if (window.ANALYTICS_CONFIG.share) url.searchParams.set('share', window.ANALYTICS_CONFIG.share);
  }

  function $(id) { return document.getElementById(id); }
  function escapeHtml(v) {
    return String(v == null ? '' : v).replace(/[&<>'"]/g, function (c) {
      return ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'})[c];
    });
  }
  function n(v) { return fmt.format(Math.round(Number(v || 0))); }
  function ms(v) { return v ? n(v) + '\u202fms' : '-'; }
  function seconds(v) {
    v = Math.round(Number(v || 0));
    if (v <= 0) return '-';
    var m = Math.floor(v / 60), s = v % 60;
    return m ? (m + 'min ' + String(s).padStart(2,'0') + 's') : (s + 's');
  }
  function setText(id, val) {
    document.querySelectorAll('[id="' + id + '"]').forEach(function(el){ el.textContent = val; });
  }
  // Veraenderung gegenueber dem Vorzeitraum als kleines Etikett neben dem Wert.
  // mode: "pct" = relative Aenderung, "pp" = Prozentpunkte; lowerIsBetter kehrt die Farben um.
  function prevLabel(prev) {
    if (!prev) return '';
    if (prev.hours === 24) return 'die 24 Stunden davor';
    var d = function (s) { var p = String(s || '').split('-'); return p.length === 3 ? p[2] + '.' + p[1] + '.' : s; };
    return prev.from === prev.to ? d(prev.from) : d(prev.from) + '–' + d(prev.to);
  }
  function setDelta(id, cur, prev, opts) {
    opts = opts || {};
    document.querySelectorAll('[id="' + id + '"]').forEach(function (el) {
      var wrap = el.parentNode && el.parentNode.classList && el.parentNode.classList.contains('metric-valuewrap') ? el.parentNode : null;
      if (!wrap) {
        wrap = document.createElement('span');
        wrap.className = 'metric-valuewrap';
        el.parentNode.insertBefore(wrap, el);
        wrap.appendChild(el);
      }
      var badge = wrap.querySelector('.metric-delta');
      if (!badge) { badge = document.createElement('span'); badge.className = 'metric-delta'; wrap.appendChild(badge); }
      var c = Number(cur || 0), p = prev == null ? null : Number(prev || 0);
      // Bei Dauer, Ladezeit & Co. bedeutet 0 "keine Messwerte": Dann lieber kein Vergleich.
      if (p === null || (opts.mode !== 'pp' && p === 0 && c === 0) || (opts.needBoth && (p === 0 || c === 0))) { badge.hidden = true; return; }
      var diff, text;
      if (opts.mode === 'pp') {
        diff = Math.round((c - p) * 10) / 10;
        text = String(Math.abs(diff)).replace('.', ',') + ' Pp';
      } else if (p === 0) {
        diff = 1; text = 'neu';
      } else {
        diff = Math.round((c - p) / p * 100);
        text = fmt.format(Math.abs(diff)) + ' %';
      }
      var dir = diff > 0 ? 'up' : (diff < 0 ? 'down' : 'flat');
      var tone = dir === 'flat' ? 'neutral' : (((dir === 'up') !== !!opts.lowerIsBetter) ? 'good' : 'bad');
      badge.hidden = false;
      badge.className = 'metric-delta is-' + tone;
      badge.textContent = dir === 'flat'
        ? '± 0' + (opts.mode === 'pp' ? ' Pp' : ' %')
        : (dir === 'up' ? '▲ ' : '▼ ') + text;
      badge.title = 'Vorher: ' + (opts.format ? opts.format(p) : n(p)) + ' (' + (opts.label || 'Vorzeitraum') + ')';
    });
  }
  function total(items) {
    return (items||[]).reduce(function(s,x){ return s + Number(x.value||0); }, 0);
  }

  function countryFlag(label) {
    var raw = String(label || '').trim();
    if (!raw || /unbekannt|unknown|not set|none/i.test(raw)) return '🏳️';
    var upper = raw.toUpperCase();
    if (/^[A-Z]{2}$/.test(upper)) {
      return upper.replace(/./g, function(c){ return String.fromCodePoint(127397 + c.charCodeAt(0)); });
    }
    var key = raw.toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/\./g, '').replace(/\s+/g, ' ').trim();
    var map = {
      'deutschland':'DE','germany':'DE','bundesrepublik deutschland':'DE',
      'osterreich':'AT','austria':'AT','schweiz':'CH','switzerland':'CH',
      'vereinigte staaten':'US','usa':'US','united states':'US','united states of america':'US',
      'vereinigtes konigreich':'GB','grossbritannien':'GB','great britain':'GB','united kingdom':'GB','uk':'GB',
      'frankreich':'FR','france':'FR','italien':'IT','italy':'IT','spanien':'ES','spain':'ES',
      'niederlande':'NL','netherlands':'NL','belgien':'BE','belgium':'BE','polen':'PL','poland':'PL',
      'danemark':'DK','denmark':'DK','schweden':'SE','sweden':'SE','norwegen':'NO','norway':'NO',
      'finnland':'FI','finland':'FI','irland':'IE','ireland':'IE','portugal':'PT',
      'tschechien':'CZ','czechia':'CZ','czech republic':'CZ','ungarn':'HU','hungary':'HU',
      'rumanien':'RO','romania':'RO','slowakei':'SK','slovakia':'SK','slowenien':'SI','slovenia':'SI',
      'kroatien':'HR','croatia':'HR','griechenland':'GR','greece':'GR','turkei':'TR','turkey':'TR',
      'kanada':'CA','canada':'CA','mexiko':'MX','mexico':'MX','brasilien':'BR','brazil':'BR',
      'argentinien':'AR','argentina':'AR','australien':'AU','australia':'AU','neuseeland':'NZ','new zealand':'NZ',
      'japan':'JP','china':'CN','indien':'IN','india':'IN','singapur':'SG','singapore':'SG',
      'sudafrika':'ZA','south africa':'ZA'
    };
    var code = map[key];
    if (!code) return '🌐';
    return code.replace(/./g, function(c){ return String.fromCodePoint(127397 + c.charCodeAt(0)); });
  }
  function emptyHtml(t) {
    return '<div class="empty"><i class="bi bi-inbox"></i><span>' + escapeHtml(t||'Keine Daten vorhanden') + '</span></div>';
  }

  
  function localIso(d) {
    var y  = d.getFullYear();
    var mo = String(d.getMonth()+1).padStart(2,'0');
    var da = String(d.getDate()).padStart(2,'0');
    return y + '-' + mo + '-' + da;
  }

  
  function localTime(isoStr) {
    if (!isoStr) return '-';
    return isoStr.slice(11, 16) || '-';
  }

  var rangeModeIsQuick = true;

  function shouldUseHourlyRange() {
    return !!($('quickRange') && $('quickRange').value === '24h' && rangeModeIsQuick);
  }

  // Von/Bis für eine Schnellauswahl ('24h', '3', '7', ...), immer relativ zu heute.
  function rangeForQuick(value) {
    var to   = new Date();
    var from = new Date();
    if (String(value) === '24h') {
      from = new Date(to.getTime() - 24 * 60 * 60 * 1000);
    } else {
      var days = Number(value || 7);
      if (!Number.isFinite(days) || days < 1) days = 7;
      from.setDate(to.getDate() - (days - 1));
    }
    return { from: localIso(from), to: localIso(to) };
  }

  // Die zuletzt gewählte Auswahl merkt sich der Browser dauerhaft (localStorage): Sie gilt auch in einem
  // neuen Tab und nach einem Neustart. Der Standardfilter aus der Integrations-Seite greift beim ersten
  // Öffnen und wieder, sobald er dort geändert wird.
  var RANGE_STORAGE_KEY = 'quietcount_range';

  function saveRange() {
    try {
      var to = $('dateTo') ? $('dateTo').value : '';
      var today = localIso(new Date());
      window.localStorage.setItem(RANGE_STORAGE_KEY, JSON.stringify({
        defaultDays: String(window.ANALYTICS_CONFIG.defaultDays || '7'),
        mode: rangeModeIsQuick ? 'quick' : 'manual',
        quick: $('quickRange') ? $('quickRange').value : '',
        from: $('dateFrom') ? $('dateFrom').value : '',
        to: to,
        // Endet ein eigener Zeitraum heute, ist „bis heute“ gemeint: Das Ende rückt an späteren Tagen mit.
        toToday: to === today,
        // „Heute bis heute“ bleibt auch an späteren Tagen der jeweils heutige Tag.
        onlyToday: to === today && ($('dateFrom') ? $('dateFrom').value : '') === today
      }));
    } catch (e) {}
  }

  function restoreRange() {
    var saved = null;
    try { saved = JSON.parse(window.localStorage.getItem(RANGE_STORAGE_KEY) || 'null'); } catch (e) {}
    if (!saved || typeof saved !== 'object') return false;
    // Wurde der Standardfilter inzwischen geändert, gilt wieder der neue Standard.
    if (saved.defaultDays !== String(window.ANALYTICS_CONFIG.defaultDays || '7')) return false;
    var select = $('quickRange');
    var validDate = /^\d{4}-\d{2}-\d{2}$/;
    if (saved.mode === 'manual' && validDate.test(saved.from || '') && validDate.test(saved.to || '')) {
      rangeModeIsQuick = false;
      if (select) select.value = 'manual';
      $('dateFrom').value = saved.onlyToday ? localIso(new Date()) : saved.from;
      $('dateTo').value = saved.toToday ? localIso(new Date()) : saved.to;
      return true;
    }
    if (saved.mode === 'quick' && select && saved.quick && saved.quick !== 'manual'
        && select.querySelector('option[value="' + saved.quick + '"]')) {
      rangeModeIsQuick = true;
      select.value = saved.quick;
      var r = rangeForQuick(saved.quick);
      $('dateFrom').value = r.from;
      $('dateTo').value = r.to;
      return true;
    }
    return false;
  }

  // Die Leiste mit den Zeitraum-Knöpfen spiegelt das (versteckte) Auswahlfeld #quickRange.
  function syncRangeUi() {
    var select = $('quickRange');
    var value = select ? String(select.value) : '';
    document.querySelectorAll('.range-seg [data-range]').forEach(function(btn){
      var on = btn.getAttribute('data-range') === value;
      btn.classList.toggle('active', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    var bar = document.querySelector('.range-bar');
    if (bar) bar.classList.toggle('is-manual', value === 'manual');
    updateRangeToggle();
  }

  // Mobil ist die Zeitraum-Auswahl eingeklappt; der Knopf zeigt den aktuellen Zeitraum.
  function formatDay(iso) {
    var p = String(iso || '').split('-');
    return p.length === 3 ? p[2] + '.' + p[1] + '.' + p[0] : '';
  }
  function updateRangeToggle() {
    var out = $('rangeToggleValue');
    var select = $('quickRange');
    if (!out || !select) return;
    var value = String(select.value);
    if (value !== 'manual') {
      var btn = document.querySelector('.range-seg [data-range="' + value + '"]');
      out.textContent = btn ? btn.textContent : value;
      return;
    }
    var from = formatDay($('dateFrom') && $('dateFrom').value), to = formatDay($('dateTo') && $('dateTo').value);
    if (!from || !to) { out.textContent = 'Manuell'; return; }
    if (from === to) { out.textContent = from; return; }
    if (from.slice(6) === to.slice(6)) from = from.slice(0, 6);
    out.textContent = from + ' – ' + to;
  }
  function setRangeOpen(open) {
    var bar = document.querySelector('.range-bar');
    var toggle = $('rangeToggle');
    if (!bar || !toggle) return;
    bar.classList.toggle('is-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  function initDates() {
    if (restoreRange()) return;
    var r = rangeForQuick(String(window.ANALYTICS_CONFIG.defaultDays || '7'));
    if ($('dateFrom') && !$('dateFrom').value) $('dateFrom').value = r.from;
    if ($('dateTo')   && !$('dateTo').value)   $('dateTo').value   = r.to;
  }

  function apiUrl() {
    var url = new URL(window.ANALYTICS_CONFIG.apiUrl, window.location.href);
    if ($('dateFrom')) url.searchParams.set('from', $('dateFrom').value);
    if ($('dateTo'))   url.searchParams.set('to',   $('dateTo').value);
    if (shouldUseHourlyRange()) url.searchParams.set('hours', '24');
    url.searchParams.set('tz', Intl.DateTimeFormat().resolvedOptions().timeZone);
    addRequestParams(url);
    return url.toString();
  }
  function exportUrl() {
    var url = new URL(window.ANALYTICS_CONFIG.exportUrl, window.location.href);
    if ($('dateFrom')) url.searchParams.set('from', $('dateFrom').value);
    if ($('dateTo'))   url.searchParams.set('to',   $('dateTo').value);
    if (shouldUseHourlyRange()) url.searchParams.set('hours', '24');
    url.searchParams.set('tz', Intl.DateTimeFormat().resolvedOptions().timeZone);
    addRequestParams(url);
    return url.toString();
  }

  async function load() {
    // Schnellauswahl immer relativ zu heute: Bleibt das Dashboard über Mitternacht offen, rückt der Zeitraum mit.
    var quick = $('quickRange');
    if (rangeModeIsQuick && quick && quick.value !== 'manual') {
      var r = rangeForQuick(quick.value);
      if ($('dateFrom').value !== r.from || $('dateTo').value !== r.to) { $('dateFrom').value = r.from; $('dateTo').value = r.to; updateRangeToggle(); }
    }
    saveRange();
    document.body.classList.add('loading');
    try {
      var res = await fetch(apiUrl(), {credentials:'same-origin'});
      // Anmeldung abgelaufen oder Teilen-Link gesperrt: Seite neu laden, dann erscheint die Anmeldung.
      // Höchstens einmal in 15 Sekunden, damit daraus nie eine Schleife wird.
      if (res.status === 401) {
        var last = 0;
        try { last = Number(window.sessionStorage.getItem('quietcount_reload') || 0); } catch (e) {}
        if (Date.now() - last > 15000) {
          try { window.sessionStorage.setItem('quietcount_reload', String(Date.now())); } catch (e) {}
          window.location.reload();
          return;
        }
      }
      if (!res.ok) throw new Error('HTTP ' + res.status);
      state.data = await res.json();
      render(state.data);
    } catch(e) {
      var el = $('errorBox');
      if (el) { el.classList.remove('hidden'); el.textContent = 'Fehler beim Laden: ' + e.message; }
    } finally {
      document.body.classList.remove('loading');
    }
  }

  function render(data) {
    $('demoBanner').classList.toggle('hidden', !data.demo);
    if ($('firstRunBanner')) $('firstRunBanner').classList.toggle('hidden', !data.first_run);
    $('errorBox').classList.add('hidden');

    setText('kpiVisitors',  n(data.kpis.visitors));
    setText('kpiPageviews', n(data.kpis.pageviews));
    setText('kpiSessions',  n(data.kpis.sessions));
    setText('kpiLive',      n(data.kpis.live));
    setText('kpiDuration',  seconds(data.kpis.avg_duration));
    // Ohne Besuche gibt es keine Absprungrate und keine Seiten pro Besuch: "-" statt einer irreführenden 0.
    var noSessions = !Number(data.kpis.sessions || 0);
    setText('kpiBounce',    noSessions ? '-' : String(data.kpis.bounce_rate||0).replace('.',',') + '%');
    setText('kpiPps',       noSessions ? '-' : String(data.kpis.pages_per_session||0).replace('.',','));
    setText('kpiLoad',      ms(data.kpis.avg_load_time));
    setText('kpiScroll',    data.kpis.avg_scroll_depth ? data.kpis.avg_scroll_depth.toFixed(0) + '%' : '-');
    setText('kpiEvents',    n(data.kpis.events));
    setText('kpiErrors',    n(data.kpis.errors));
    if ($('kpiErrors')) $('kpiErrors').classList.toggle('has-errors', Number(data.kpis.errors || 0) > 0);
    var pk = data.previous ? data.previous.kpis : null, pl = prevLabel(data.previous);
    var g = function (k) { return pk ? pk[k] : null; };
    var pct = function (v) { return String(v).replace('.', ',') + '%'; };
    setDelta('kpiVisitors', data.kpis.visitors, g('visitors'), {label: pl});
    setDelta('kpiSessions', data.kpis.sessions, g('sessions'), {label: pl});
    setDelta('kpiPageviews', data.kpis.pageviews, g('pageviews'), {label: pl});
    setDelta('kpiDuration', data.kpis.avg_duration, g('avg_duration'), {label: pl, needBoth: true, format: seconds});
    setDelta('kpiBounce', data.kpis.bounce_rate, g('bounce_rate'), {label: pl, mode: 'pp', lowerIsBetter: true, format: pct});
    setDelta('kpiPps', data.kpis.pages_per_session, g('pages_per_session'), {label: pl, needBoth: true, format: function (v) { return String(v).replace('.', ','); }});
    setDelta('kpiLoad', data.kpis.avg_load_time, g('avg_load_time'), {label: pl, needBoth: true, lowerIsBetter: true, format: ms});

    var genAt = data.generated_at ? new Date(data.generated_at) : null;
    setText('lastUpdated', genAt ? 'Stand: ' + genAt.toLocaleString('de-DE', {day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit'}) : '-');

    renderLine('trafficChart',   data.series || [], data.series_granularity || 'day', data.notes || []);
    renderNotes(data);
    // Der Titel sagt, ob das Diagramm Tage oder (bei einem einzelnen Tag) Stunden zeigt.
    setText('trafficTitle', data.series_granularity === 'hour' ? 'Traffic pro Stunde' : 'Traffic pro Tag');
    renderDonut('sourceDonut',   'sourceLegend',  data.tops.sources   || []);
    renderMoreBars('countryBars', data.tops.countries || []);
    var cities = data.tops.cities || [];
    if (!data.demo && data.tops.cities_enabled === false) {
      cities = cities.filter(function(x){ return !/^unbekannt$/i.test(String(x.label||'')); });
      renderMoreBars('cityBars', cities);
      if (!cities.length) { var cityEl = $('cityBars'); if (cityEl) cityEl.innerHTML = emptyHtml('Städte sind ausgeschaltet. Einschalten unter Integration → Konfiguration.'); }
    } else {
      renderMoreBars('cityBars', cities);
    }
    renderDonut('deviceDonut',   'deviceLegend',  data.tops.devices   || []);
    renderMoreBars('browserBars',  data.tops.browsers  || []);
    renderMoreBars('osBars',       data.tops.os        || []);
    renderMoreBars('languageBars', data.tops.languages || []);
    renderMoreTable('pageTable',  data.tops.pages       || [], ['Seite','Aufrufe'], null, true);
    renderMoreTable('entryTable', data.tops.entry_pages || [], ['Einstieg','Besuche'], null, true);
    renderMoreTable('exitTable',  data.tops.exit_pages  || [], ['Ausstieg','Besuche'], null, true);
    renderMoreIconBars('referrerTable', data.tops.referrers || [], 'referrer', 'Keine externen Referrer-Domains erfasst');
    renderMoreIconBars('utmSourceTable', data.tops.utm_sources || [], 'utm', campaignEmptyHtml);
    renderMoreIconBars('utmMediumTable', data.tops.utm_mediums || [], 'medium', campaignEmptyHtml);
    renderMoreIconBars('utmCampaignTable', data.tops.utm_campaigns || [], 'campaign', campaignEmptyHtml);
    renderMoreTable('eventTable',    data.tops.events       || [], ['Event','Anzahl'], 'Noch keine Events erfasst');
    renderMoreTable('errorTable',    data.tops.errors       || [], ['Fehler','Anzahl'], 'Keine Fehler erfasst');
    renderMoreTable('outboundTable', data.tops.outbound     || [], ['Website','Klicks'], 'Noch keine Klicks auf Links zu anderen Websites');
    renderMoreTable('downloadTable', data.tops.downloads    || [], ['Datei','Klicks'], 'Noch keine Downloads');
    renderMoreTable('contactTable',  data.tops.contacts     || [], ['Kontakt','Klicks'], 'Noch keine Klicks auf E-Mail- oder Telefon-Links');
    renderMore('notFoundTable', data.tops.not_found || [], renderNotFound);
    // Die Karte fehlt, wenn „Suchbegriffe erfassen“ aus ist (dann tut renderMore nichts).
    renderMoreTable('searchTable', data.tops.searches || [], ['Suchbegriff','Suchen'], 'Noch keine Suchen erfasst');
    renderTable('slowTable',     data.tops.slow_pages   || [], ['Seite','Ø Ladezeit (ms)'], null, true);
    renderPerformance(data.performance || {});
    renderHeatmap(data.heatmap || []);
    renderRecent(data.recent  || []);
    renderGoals(data.goals || [], data.previous);
  }

  function renderLine(id, series, granularity, notes) {
    granularity = granularity === 'hour' ? 'hour' : 'day';
    // Notizen hängen an einem Tag; in der Stundenansicht stehen sie nur in der Liste unter dem Diagramm.
    var notesByDay = {};
    if (granularity === 'day') (notes || []).forEach(function (nt) { (notesByDay[nt.date] = notesByDay[nt.date] || []).push(nt.text); });
    var el = $(id); if (!el) return;
    if (!series.length) { el.innerHTML = emptyHtml(); return; }
    var isMobile = window.matchMedia && window.matchMedia('(max-width: 820px)').matches;
    var isSmall = window.matchMedia && window.matchMedia('(max-width: 520px)').matches;
    var measuredWidth = Math.round(el.getBoundingClientRect ? el.getBoundingClientRect().width : 0);
    var W = Math.max(isMobile ? 320 : 900, measuredWidth || (isMobile ? 760 : 1600));
    var H = isMobile ? (isSmall ? 230 : 250) : 270;
    var plotLeft = isMobile ? 34 : 36;
    var plotRight = W - (isMobile ? 4 : 2);
    var plotTop = isMobile ? 16 : 18;
    var plotBottom = isMobile ? (H - 42) : 218;
    var vals = series.map(function(d){ return Number(d.pageviews||0); });
    var rawMax = Math.max.apply(null, vals.concat([1]));
    function niceStep(max) {
      if (max <= 5) return 1;
      if (max <= 10) return 2;
      if (max <= 30) return 5;
      if (max <= 80) return 10;
      if (max <= 160) return 20;
      if (max <= 400) return 50;
      if (max <= 800) return 100;
      var pow = Math.pow(10, Math.floor(Math.log10(max)) - 1);
      return Math.max(1, Math.ceil(max / 5 / pow) * pow);
    }
    var tickStep = niceStep(rawMax);
    // Mindestens zwei Abschnitte; die Achse endet genau auf der obersten Linie,
    // sonst ragt eine Hilfslinie über das Diagramm hinaus (z. B. bei nur 1 Aufruf).
    var tickCount = Math.max(2, Math.ceil(rawMax / tickStep));
    var max = tickCount * tickStep;
    var step = (plotRight - plotLeft) / Math.max(1, series.length-1);
    var plotHeight = plotBottom - plotTop;
    var pts  = series.map(function(d,i){
      return [plotLeft + i*step, plotBottom - (Number(d.pageviews||0)/max)*plotHeight];
    });
    var line = pts.map(function(p){ return p[0].toFixed(1)+','+p[1].toFixed(1); }).join(' ');
    var area = plotLeft+','+plotBottom+' '+line+' '+plotRight+','+plotBottom;
    var grid = '';
    for (var i=0; i<=tickCount; i++) {
      var value = i * tickStep;
      var gy = plotBottom - (value / max) * plotHeight;
      grid += '<line class="grid-line" x1="'+plotLeft+'" x2="'+plotRight+'" y1="'+gy.toFixed(1)+'" y2="'+gy.toFixed(1)+'"/>';
      grid += '<text class="traffic-y-label" x="'+(plotLeft - 12)+'" y="'+(gy + 4).toFixed(1)+'" text-anchor="end">'+escapeHtml(n(value))+'</text>';
    }
    function shortDateLabel(value, item) {
      if (item && item.label) return String(item.label);
      if (granularity === 'hour') {
        var m = String(value || '').match(/(\d{2}:\d{2})/);
        return m ? m[1] : String(value || '').slice(-5);
      }
      var parts = String(value || '').split('-');
      if (parts.length === 3) return parts[2] + '.' + parts[1] + '.';
      return String(value || '').slice(5);
    }
    var labs = '';
    var targetLabels = isMobile ? (series.length > 20 ? 3 : 4) : (series.length > 20 ? 5 : 6);
    var every = Math.max(1, Math.ceil(series.length / targetLabels));
    series.forEach(function(d,i){
      if (i%every===0 || i===series.length-1) {
        var anchor = i === 0 ? 'start' : (i === series.length-1 ? 'end' : 'middle');
        labs += '<text class="traffic-axis-label" x="'+(plotLeft+i*step).toFixed(1)+'" y="'+(plotBottom + 33)+'" text-anchor="'+anchor+'">'+escapeHtml(shortDateLabel(d.date, d))+'</text>';
      }
    });
    function longDateLabel(value, item) {
      if (item && item.tooltip_label) return String(item.tooltip_label);
      if (granularity === 'hour') return String(value || '');
      var parts = String(value || '').split('-');
      if (parts.length === 3) return parts[2] + '.' + parts[1] + '.' + parts[0];
      return String(value || '');
    }
    var hover = '';
    var marks = '';
    series.forEach(function (d, i) {
      if (!notesByDay[d.date]) return;
      var x = (plotLeft + i * step).toFixed(1);
      marks += '<line class="traffic-note-line" x1="'+x+'" x2="'+x+'" y1="'+plotTop+'" y2="'+plotBottom+'"/>' +
        '<circle class="traffic-note-mark" cx="'+x+'" cy="'+plotBottom+'" r="5"/>';
    });
    function clip(t, max) { t = String(t || ''); return t.length > max ? t.slice(0, max - 1) + '…' : t; }
    var hitWidth = Math.max(24, Math.min(120, step || 80));
    series.forEach(function(d,i){
      var x = plotLeft + i*step;
      var y = pts[i][1];
      var dayNotes = notesByDay[d.date] || [];
      var noteLines = dayNotes.slice(0, 2).map(function (t) { return clip(t, isMobile ? 26 : 34); });
      if (dayNotes.length > 2) noteLines[1] = clip(noteLines[1], isMobile ? 18 : 26) + ' (+' + (dayNotes.length - 1) + ')';
      var tooltipW = noteLines.length ? (isMobile ? 210 : 260) : (isMobile ? 156 : 178);
      var tooltipH = 58 + noteLines.length * 18;
      var tx = Math.max(plotLeft, Math.min(plotRight - tooltipW, x - tooltipW / 2));
      var ty = Math.max(8, y - 14 - tooltipH);
      var pageviews = Number(d.pageviews || 0);
      var visitors = Number(d.visitors || 0);
      hover += '<g class="traffic-hover-point" tabindex="0">' +
        '<rect class="traffic-hitarea" x="'+(x-hitWidth/2).toFixed(1)+'" y="'+plotTop+'" width="'+hitWidth.toFixed(1)+'" height="'+(plotBottom-plotTop)+'"/>' +
        '<line class="traffic-hover-line" x1="'+x.toFixed(1)+'" x2="'+x.toFixed(1)+'" y1="'+plotTop+'" y2="'+plotBottom+'"/>' +
        '<circle class="traffic-hover-dot" cx="'+x.toFixed(1)+'" cy="'+y.toFixed(1)+'" r="6"/>' +
        '<g class="traffic-tooltip">' +
          '<rect class="traffic-tooltip-box" x="'+tx.toFixed(1)+'" y="'+ty.toFixed(1)+'" width="'+tooltipW+'" height="'+tooltipH+'" rx="14"/>' +
          '<text class="traffic-tooltip-date" x="'+(tx+14).toFixed(1)+'" y="'+(ty+22).toFixed(1)+'">'+escapeHtml(longDateLabel(d.date, d))+'</text>' +
          '<text class="traffic-tooltip-value" x="'+(tx+14).toFixed(1)+'" y="'+(ty+43).toFixed(1)+'">'+escapeHtml(n(visitors))+' Besucher · '+escapeHtml(n(pageviews))+' Aufrufe</text>' +
          noteLines.map(function (t, k) { return '<text class="traffic-tooltip-note" x="'+(tx+14).toFixed(1)+'" y="'+(ty+63+k*18).toFixed(1)+'">'+escapeHtml(t)+'</text>'; }).join('') +
        '</g>' +
      '</g>';
    });
    el.innerHTML =
      '<svg class="svg-chart" viewBox="0 0 '+W+' '+H+'" width="100%" height="'+H+'" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Traffic Verlauf">' +
      '<defs>' +
        '<linearGradient id="areaGradient" x1="0" y1="0" x2="0" y2="1">' +
          '<stop offset="0%"   stop-color="'+chartInk()+'" stop-opacity=".10"/>' +
          '<stop offset="100%" stop-color="'+chartInk()+'" stop-opacity="0"/>' +
        '</linearGradient>' +
      '</defs>' +
      grid +
      '<polygon class="area-path" points="'+area+'"/>' +
      '<polyline class="line-path" points="'+line+'"/>' +
      marks + hover + labs + '</svg>';
  }

  // Notizen unter dem Diagramm: Liste für den gewählten Zeitraum, anlegen und löschen (nur angemeldet).
  function renderNotes(data) {
    var editable = !!data.notes_editable && !(window.ANALYTICS_CONFIG || {}).readOnly;
    var add = $('noteAdd'); if (add) add.hidden = !editable;
    var list = $('noteList'); if (!list) return;
    var notes = data.notes || [];
    list.hidden = !notes.length;
    list.innerHTML = notes.map(function (nt) {
      var p = String(nt.date).split('-');
      var day = p.length === 3 ? p[2] + '.' + p[1] + '.' + p[0] : nt.date;
      return '<li class="note-item"><span class="note-day">' + escapeHtml(day) + '</span><span class="note-body">' + escapeHtml(nt.text) + '</span>' +
        (editable ? '<button type="button" class="note-del" data-note-id="' + escapeHtml(nt.id) + '" aria-label="Notiz vom ' + escapeHtml(day) + ' löschen">Löschen</button>' : '') + '</li>';
    }).join('');
  }

  async function notePost(fields) {
    var cfg = window.ANALYTICS_CONFIG || {};
    var body = new FormData();
    Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
    body.append('csrf', cfg.csrf || ''); body.append('ajax', '1');
    var res = await fetch(cfg.excludeUrl, {method: 'POST', body: body, credentials: 'same-origin'});
    var out = await res.json().catch(function () { return {}; });
    if (!res.ok || !out.ok) throw new Error(out.error || ('HTTP ' + res.status));
    return out;
  }

  function setNoteForm(open) {
    var form = $('noteForm'), add = $('noteAdd'); if (!form) return;
    form.hidden = !open;
    if (add) add.setAttribute('aria-expanded', open ? 'true' : 'false');
    $('noteError').hidden = true;
    if (!open) return;
    // Vorschlag: heute, wenn heute im Zeitraum liegt, sonst der letzte Tag des Zeitraums.
    var today = localIso(new Date()), from = $('dateFrom').value, to = $('dateTo').value;
    $('noteDate').value = (today >= from && today <= to) || !to ? today : to;
    $('noteText').value = '';
    $('noteText').focus();
  }

  function initNotes() {
    var add = $('noteAdd'), form = $('noteForm'), list = $('noteList');
    if (!add || !form || !list) return;
    add.addEventListener('click', function () { setNoteForm(form.hidden); });
    $('noteCancel').addEventListener('click', function () { setNoteForm(false); add.focus(); });
    form.addEventListener('keydown', function (e) { if (e.key === 'Escape') { setNoteForm(false); add.focus(); } });
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var btns = form.querySelectorAll('button');
      [].forEach.call(btns, function (b) { b.disabled = true; });
      try {
        await notePost({action: 'note_add', date: $('noteDate').value, text: $('noteText').value});
        setNoteForm(false);
        load();
      } catch (err) {
        var box = $('noteError'); box.textContent = 'Nicht gespeichert: ' + err.message; box.hidden = false;
      } finally {
        [].forEach.call(btns, function (b) { b.disabled = false; });
      }
    });
    // Löschen in zwei Schritten: Der erste Klick fragt nach, der zweite löscht.
    list.addEventListener('click', async function (e) {
      var btn = e.target.closest('.note-del'); if (!btn) return;
      if (!btn.classList.contains('is-confirm')) {
        btn.classList.add('is-confirm'); btn.textContent = 'Wirklich löschen?';
        return;
      }
      btn.disabled = true;
      try {
        await notePost({action: 'note_delete', id: btn.getAttribute('data-note-id')});
        load();
      } catch (err) {
        btn.disabled = false; btn.textContent = 'Fehler: ' + err.message;
      }
    });
    list.addEventListener('focusout', function (e) {
      var btn = e.target.closest && e.target.closest('.note-del');
      if (btn && btn.classList.contains('is-confirm') && !btn.disabled) { btn.classList.remove('is-confirm'); btn.textContent = 'Löschen'; }
    });
  }

  function renderBars(id, items) {
    var el = $(id); if (!el) return;
    if (!items.length) { el.innerHTML = emptyHtml(); return; }
    var isCountries = id === 'countryBars';
    var cfg = window.ANALYTICS_CONFIG || {};
    var canHide = isCountries && !cfg.readOnly && !!cfg.csrf;
    var max = Math.max.apply(null, items.map(function(x){ return Number(x.value||0); }).concat([1]));
    el.innerHTML = '<div class="bar-list">' + items.map(function(x){
      var pct = Math.max(2, Math.round(Number(x.value||0)/max*100));
      var label = escapeHtml(x.label);
      var labelHtml = isCountries
        ? '<div class="bar-label country-label" title="'+label+'"><span class="country-flag">'+countryFlag(x.code||x.label)+'</span><span class="country-text">'+label+'</span></div>'
        : '<div class="bar-label" title="'+label+'">'+label+'</div>';
      return '<div class="bar-row'+filterClass(id, x.label)+'"'+filterAttrs(id, x.label)+'>' +
        labelHtml +
        '<div class="bar-track"><div class="bar-fill" style="width:'+pct+'%"></div></div>' +
        (canHide && /^[A-Z]{2}$/.test(x.code || '') ? '<button type="button" class="bar-hide" data-hide-country="'+escapeHtml(x.code)+'" data-hide-name="'+label+'" title="'+label+' ausblenden" aria-label="'+label+' ausblenden"><i class="bi bi-eye-slash" aria-hidden="true"></i></button>' : '') +
        '<div class="bar-value">'+n(x.value)+'</div></div>';
    }).join('') + '</div>';
  }

  // Länder, Städte, Browser, Betriebssysteme, Sprachen, Seiten, 404, Suche, Marketing, Events und Fehler: Die acht größten, „Mehr anzeigen“ oben rechts zeigt alle gelieferten (bis zu 25).
  // Aufgeklappt scrollt die Liste, statt die Karte zu verlängern (auf dem Handy wächst sie).
  // Wie bei „Letzte Besuche“ bleiben die Wahl und die Stelle in der Liste beim Neuladen erhalten.
  var MORE_LISTS = {countryBars: 'countryMore', cityBars: 'cityMore', browserBars: 'browserMore', osBars: 'osMore',
    languageBars: 'languageMore', pageTable: 'pageMore', entryTable: 'entryMore',
    exitTable: 'exitMore', notFoundTable: 'notFoundMore', searchTable: 'searchMore',
    referrerTable: 'referrerMore', utmSourceTable: 'utmSourceMore', utmMediumTable: 'utmMediumMore', utmCampaignTable: 'utmCampaignMore',
    eventTable: 'eventMore', errorTable: 'errorMore', outboundTable: 'outboundMore', downloadTable: 'downloadMore', contactTable: 'contactMore'};
  var moreShown = 8, moreState = {};
  Object.keys(MORE_LISTS).forEach(function (id) { moreState[id] = {more: false, items: [], draw: null}; });

  // Balkenlisten scrollen in ihrer .bar-list, Tabellen im Kasten der Karte selbst.
  function moreScrollBox(el) {
    var first = el.firstChild;
    return first && first.classList && first.classList.contains('bar-list') ? first : el;
  }

  function renderMore(id, items, draw) {
    var el = $(id), st = moreState[id]; if (!el || !st) return;
    st.items = items; st.draw = draw;
    var more = st.more && items.length > moreShown;
    var btn = $(MORE_LISTS[id]);
    if (btn) {
      btn.hidden = items.length <= moreShown;
      btn.textContent = more ? 'Weniger anzeigen' : 'Mehr anzeigen';
      btn.setAttribute('aria-expanded', more ? 'true' : 'false');
    }
    var scrolled = moreScrollBox(el).scrollTop || 0;
    el.classList.remove('is-more', 'more-scroll');
    draw(more ? items : items.slice(0, moreShown));
    if (more) {
      var box = moreScrollBox(el);
      box.classList.add('is-more');
      if (box === el) el.classList.add('more-scroll');
      if (scrolled) box.scrollTop = scrolled;
    }
  }

  function renderMoreBars(id, items) { renderMore(id, items, function (list) { renderBars(id, list); }); }
  function renderMoreIconBars(id, items, variant, emptyText) { renderMore(id, items, function (list) { renderIconBars(id, list, variant, emptyText); }); }

  function initMoreLists() {
    Object.keys(MORE_LISTS).forEach(function (id) {
      var btn = $(MORE_LISTS[id]);
      if (btn) btn.addEventListener('click', function () {
        var st = moreState[id];
        st.more = !st.more;
        if (st.draw) renderMore(id, st.items, st.draw);
      });
    });
  }

  // Länder-Karte: Das Auge blendet ein Land nach kurzer Rückfrage aus (Liste unter Integration → Ausschlüsse).
  function hideCountryAsk(btn) {
    var row = btn.closest('.bar-row'); if (!row || row.querySelector('.bar-confirm')) return;
    var name = btn.getAttribute('data-hide-name') || '';
    row.insertAdjacentHTML('beforeend', '<div class="bar-confirm" role="group" aria-label="' + escapeHtml(name) + ' ausblenden?">' +
      '<span class="bar-confirm-text">' + escapeHtml(name) + ' ausblenden?</span>' +
      '<button type="button" class="btn btn-sm btn-primary" data-hide-yes="' + escapeHtml(btn.getAttribute('data-hide-country') || '') + '">Ausblenden</button>' +
      '<button type="button" class="btn btn-sm bar-confirm-no" data-hide-no aria-label="Abbrechen" title="Abbrechen"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>');
    var yes = row.querySelector('[data-hide-yes]'); if (yes) yes.focus();
  }

  async function hideCountry(btn) {
    var cfg = window.ANALYTICS_CONFIG || {};
    var box = btn.closest('.bar-confirm'); if (!box) return;
    var code = btn.getAttribute('data-hide-yes') || '';
    [].forEach.call(box.querySelectorAll('button'), function (b) { b.disabled = true; });
    var body = new FormData();
    body.append('action', 'exclude_add'); body.append('country', code); body.append('csrf', cfg.csrf || ''); body.append('ajax', '1');
    try {
      var res = await fetch(cfg.excludeUrl, {method: 'POST', body: body, credentials: 'same-origin'});
      var out = await res.json().catch(function () { return {}; });
      if (!res.ok || !out.ok) throw new Error(out.error || ('HTTP ' + res.status));
      // War das Dashboard nach genau diesem Land gefiltert, passt der Filter nicht mehr.
      var row = box.closest('.bar-row');
      if (row && state.filters.country === row.getAttribute('data-fval')) { setFilter('country', null); return; }
      load();
    } catch (e) {
      box.innerHTML = '<span class="bar-confirm-text">Nicht gespeichert: ' + escapeHtml(e.message) + '</span><button type="button" class="btn btn-sm" data-hide-no>Schließen</button>';
    }
  }

  function setDonutCenter(donut, value) {
    var unit=donut.getAttribute('data-unit')||'';
    donut.innerHTML='<span class="donut-center"><strong>'+escapeHtml(n(value))+'</strong>'+(unit?'<small>'+escapeHtml(unit)+'</small>':'')+'</span>';
  }

  function renderDonut(donutId, legendId, items) {
    var donut=$(donutId), legend=$(legendId); if (!donut||!legend) return;
    if (!items.length) {
      donut.style.background='var(--ink-100)';
      setDonutCenter(donut, 0);
      legend.innerHTML=emptyHtml(); return;
    }
    var sum=total(items)||1, deg=0;
    var parts=items.map(function(x,i){
      var next=deg+(Number(x.value||0)/sum)*360;
      var part=paletteColor(i)+' '+deg.toFixed(2)+'deg '+next.toFixed(2)+'deg';
      deg=next; return part;
    });
    donut.style.background='conic-gradient('+parts.join(',')+')';
    setDonutCenter(donut, sum);
    donut._donut = {items: items, sum: sum, legendId: legendId};
    donut.insertAdjacentHTML('beforeend', '<span class="donut-tip" role="tooltip" hidden></span>');
    if (!donut._donutBound) bindDonut(donut);
    legend.innerHTML='<div class="legend">'+items.map(function(x,i){
      return '<div class="legend-row'+filterClass(legendId, x.label)+'"'+filterAttrs(legendId, x.label)+'>' +
        '<div class="legend-name">' +
          '<span class="legend-dot" style="background:'+paletteColor(i)+'"></span>' +
          '<span class="legend-label" title="'+escapeHtml(x.label)+'">'+escapeHtml(x.label)+'</span>' +
        '</div>' +
        '<span class="legend-value"><span>'+n(x.value)+'</span><span class="legend-percent">'+Math.round((Number(x.value||0)/sum)*100)+'%</span></span></div>';
    }).join('')+'</div>';
  }

  // Ringdiagramm: Beim Überfahren eines Abschnitts erscheint ein kleiner Hinweis mit Name, Zahl und
  // Anteil, die passende Zeile der Legende wird hervorgehoben. Ein Klick filtert wie die Legende.
  // Auf dem Handy zeigt das erste Tippen den Hinweis, ein zweites Tippen auf denselben Abschnitt filtert.
  function donutIndexAt(donut, e) {
    var d = donut._donut; if (!d || !d.items.length) return -1;
    var r = donut.getBoundingClientRect();
    var dx = e.clientX - (r.left + r.width / 2), dy = e.clientY - (r.top + r.height / 2);
    var dist = Math.sqrt(dx * dx + dy * dy) / r.width;
    if (dist > 0.5 || dist < 0.35) return -1;
    var angle = Math.atan2(dx, -dy) * 180 / Math.PI;
    if (angle < 0) angle += 360;
    var deg = 0;
    for (var i = 0; i < d.items.length; i++) {
      deg += (Number(d.items[i].value || 0) / d.sum) * 360;
      if (angle < deg) return i;
    }
    return d.items.length - 1;
  }

  function donutShow(donut, i, e) {
    var d = donut._donut, tip = donut.querySelector('.donut-tip');
    var rows = $(d.legendId) ? $(d.legendId).querySelectorAll('.legend-row') : [];
    [].forEach.call(rows, function (row, k) { row.classList.toggle('is-hover', k === i); });
    donut.style.cursor = i >= 0 && FILTER_DIMS[d.legendId] ? 'pointer' : '';
    donut._hover = i;
    if (!tip) return;
    if (i < 0) { tip.hidden = true; return; }
    var x = d.items[i], r = donut.getBoundingClientRect();
    tip.innerHTML = '<span class="legend-dot" style="background:' + paletteColor(i) + '"></span><strong>' + escapeHtml(x.label) + '</strong><span>' +
      n(x.value) + ' · ' + Math.round((Number(x.value || 0) / d.sum) * 100) + ' %</span>';
    tip.style.left = (e.clientX - r.left) + 'px';
    tip.style.top = (e.clientY - r.top) + 'px';
    tip.hidden = false;
  }

  function bindDonut(donut) {
    donut._donutBound = true;
    var touch = false;
    donut.addEventListener('pointerdown', function (e) { touch = e.pointerType !== 'mouse'; });
    document.addEventListener('pointerdown', function (e) {
      if (donut._hover >= 0 && !donut.contains(e.target)) donutShow(donut, -1, e);
    });
    donut.addEventListener('pointermove', function (e) {
      if (e.pointerType === 'mouse') donutShow(donut, donutIndexAt(donut, e), e);
    });
    donut.addEventListener('pointerleave', function (e) {
      if (e.pointerType === 'mouse') donutShow(donut, -1, e);
    });
    donut.addEventListener('click', function (e) {
      var i = donutIndexAt(donut, e);
      if (i < 0) { donutShow(donut, -1, e); return; }
      if (touch && donut._hover !== i) { donutShow(donut, i, e); return; }
      var rows = $(donut._donut.legendId) ? $(donut._donut.legendId).querySelectorAll('.legend-row[data-fdim]') : [];
      if (rows[i]) rows[i].click();
    });
  }

  function referrerIcon(label) {
    var host = String(label || '').toLowerCase().replace(/^www\./, '');
    var icon = 'bi-globe2', cls = 'ref-generic', text = '';
    if (host.indexOf('google.') >= 0) { icon = 'bi-google'; cls = 'ref-google'; text = ''; }
    else if (host.indexOf('instagram.') >= 0) { icon = 'bi-instagram'; cls = 'ref-instagram'; }
    else if (host.indexOf('facebook.') >= 0 || host.indexOf('fb.') >= 0) { icon = 'bi-facebook'; cls = 'ref-facebook'; }
    else if (host.indexOf('linkedin.') >= 0) { icon = 'bi-linkedin'; cls = 'ref-linkedin'; }
    else if (host.indexOf('youtube.') >= 0 || host.indexOf('youtu.be') >= 0) { icon = 'bi-youtube'; cls = 'ref-youtube'; }
    else if (host.indexOf('bing.') >= 0) { icon = 'bi-search'; cls = 'ref-bing'; }
    else if (host.indexOf('duckduckgo.') >= 0) { icon = 'bi-search'; cls = 'ref-duck'; }
    else if (host.indexOf('ecosia.') >= 0) { icon = ''; cls = 'ref-ecosia'; text = 'E'; }
    else if (host.indexOf('wikipedia.') >= 0) { icon = ''; cls = 'ref-wikipedia'; text = 'W'; }
    else if (host.indexOf('chatgpt.') >= 0 || host.indexOf('openai.') >= 0) { icon = ''; cls = 'ref-openai'; text = '◎'; }
    else if (host.indexOf('pinterest.') >= 0) { icon = 'bi-pinterest'; cls = 'ref-pinterest'; }
    else if (host.indexOf('reddit.') >= 0) { icon = 'bi-reddit'; cls = 'ref-reddit'; }
    else if (host.indexOf('tiktok.') >= 0) { icon = 'bi-music-note-beamed'; cls = 'ref-tiktok'; }
    else if (host.indexOf('x.com') >= 0 || host.indexOf('twitter.') >= 0) { icon = 'bi-twitter-x'; cls = 'ref-x'; }
    return '<span class="referrer-icon '+cls+'">' + (icon ? '<i class="bi '+icon+'"></i>' : escapeHtml(text)) + '</span>';
  }


  function marketingIcon(label, variant) {
    var raw = String(label || '').trim();
    var host = raw.toLowerCase();
    var icon = variant === 'campaign' ? 'bi-megaphone' : 'bi-tag';
    var cls = variant === 'campaign' ? 'marketing-campaign' : 'marketing-utm';
    if (variant === 'medium') {
      icon = 'bi-signpost-split';
      if (/^(social|social-media|social_media|sm|organic_social|paid_social)$/.test(host)) { icon = 'bi-share'; }
      else if (/^(cpc|ppc|paid|display|banner|ads?|cpm|retargeting)$/.test(host)) { icon = 'bi-badge-ad'; }
    }
    if (host.indexOf('newsletter') >= 0 || host.indexOf('mail') >= 0 || host.indexOf('email') >= 0) { icon = 'bi-envelope'; cls = 'marketing-email'; }
    else if (host.indexOf('meta') >= 0 || host.indexOf('facebook') >= 0) { icon = 'bi-facebook'; cls = 'marketing-facebook'; }
    else if (host.indexOf('instagram') >= 0) { icon = 'bi-instagram'; cls = 'marketing-instagram'; }
    else if (host.indexOf('google') >= 0 || host.indexOf('ads') >= 0 || host.indexOf('adwords') >= 0) { icon = 'bi-google'; cls = 'marketing-google'; }
    else if (host.indexOf('linkedin') >= 0) { icon = 'bi-linkedin'; cls = 'marketing-linkedin'; }
    else if (host.indexOf('youtube') >= 0) { icon = 'bi-youtube'; cls = 'marketing-youtube'; }
    else if (host.indexOf('tiktok') >= 0) { icon = 'bi-music-note-beamed'; cls = 'marketing-tiktok'; }
    return '<span class="marketing-icon '+cls+'"><i class="bi '+icon+'"></i></span>';
  }

  function renderIconBars(id, items, variant, emptyText) {
    var el = $(id); if (!el) return;
    if (!items.length) { el.innerHTML = typeof emptyText === 'function' ? emptyText() : emptyHtml(emptyText || 'Keine Daten vorhanden'); return; }
    var max = Math.max.apply(null, items.map(function(x){ return Number(x.value||0); }).concat([1]));
    el.innerHTML = '<div class="bar-list icon-bar-list">' + items.map(function(x){
      var pct = Math.max(2, Math.round(Number(x.value||0)/max*100));
      var label = String(x.label == null ? '' : x.label);
      var escapedLabel = escapeHtml(label);
      var iconHtml = variant === 'referrer' ? referrerIcon(label) : marketingIcon(label, variant);
      return '<div class="bar-row icon-bar-row'+filterClass(id, label)+'"'+filterAttrs(id, label)+'>' +
        '<div class="bar-label icon-bar-label" title="'+escapedLabel+'">'+iconHtml+'<span class="icon-bar-text">'+escapedLabel+'</span></div>' +
        '<div class="bar-track"><div class="bar-fill" style="width:'+pct+'%"></div></div>' +
        '<div class="bar-value">'+n(x.value)+'</div></div>';
    }).join('') + '</div>';
  }

  function projectUrlForPath(path) {
    var raw = String(path == null ? '' : path).trim();
    if (!raw) raw = '/';
    var base = String((window.ANALYTICS_CONFIG && window.ANALYTICS_CONFIG.projectDomain) || '').trim();
    if (!base) base = window.location.hostname || '';
    if (!base) return raw;
    // Ohne Angabe gilt https; läuft das Dashboard auf derselben Adresse, deren Protokoll.
    if (!/^https?:\/\//i.test(base)) base = (base.toLowerCase() === window.location.host.toLowerCase() ? window.location.protocol : 'https:') + '//' + base;
    base = base.replace(/\/+$/, '');
    if (/^https?:\/\//i.test(raw)) {
      try {
        var u = new URL(raw);
        raw = (u.pathname || '/') + (u.search || '') + (u.hash || '');
      } catch (e) {
        raw = '/';
      }
    }
    if (raw.charAt(0) === '#') raw = '/' + raw;
    if (raw.charAt(0) !== '/') raw = '/' + raw;
    // #qc-skip: Der Tracker zählt diesen Aufruf (und den Rest des Tabs) nicht mit.
    return base + raw + (raw.indexOf('#') === -1 ? '#qc-skip' : '&qc-skip');
  }

  function renderMoreTable(id, items, headers, emptyText, linkPaths) {
    renderMore(id, items, function (list) { renderTable(id, list, headers, emptyText, linkPaths); });
  }

  function renderTable(id, items, headers, emptyText, linkPaths, variant) {
    var el=$(id); if (!el) return;
    if (!items.length) { el.innerHTML=emptyHtml(emptyText || 'Keine Daten vorhanden'); return; }
    el.innerHTML='<table class="table"><thead><tr>'+
      '<th>'+escapeHtml(headers[0])+'</th>'+
      '<th style="text-align:right">'+escapeHtml(headers[1])+'</th>'+
      '</tr></thead><tbody>'+
      items.map(function(x){
        var label = String(x.label == null ? '' : x.label);
        var escapedLabel = escapeHtml(label);
        // Der Text filtert, das kleine Symbol daneben öffnet die Seite auf der Website.
        var labelHtml = linkPaths
          ? '<span class="path-text">'+escapedLabel+'</span><a class="row-ext" href="'+escapeHtml(projectUrlForPath(label))+'" target="_blank" rel="noopener noreferrer" title="Seite öffnen" aria-label="Seite '+escapedLabel+' öffnen"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>'
          : escapedLabel;
        if (variant === 'referrer') {
          labelHtml = '<span class="referrer-label">' + referrerIcon(label) + '<span class="referrer-domain">' + escapedLabel + '</span></span>';
        }
        var rowClass = filterClass(id, label).trim();
        return '<tr'+(rowClass ? ' class="'+rowClass+'"' : '')+filterAttrs(id, label)+'>'+
          '<td class="truncate">'+labelHtml+'</td>'+
          '<td style="text-align:right">'+n(x.value)+'</td></tr>';
      }).join('')+
      '</tbody></table>';
  }

  // Nicht gefundene Seiten: Adresse (filtert nach Seite), Aufrufe und häufigste Herkunft.
  function renderNotFound(items) {
    var el = $('notFoundTable'); if (!el) return;
    if (!items.length) {
      el.innerHTML = emptyHtml('Keine Aufrufe nicht gefundener Seiten');
      return;
    }
    el.innerHTML = '<table class="table nf-table"><thead><tr><th>Adresse</th><th class="num">Aufrufe</th><th class="nf-src">Häufigste Herkunft</th></tr></thead><tbody>' +
      items.map(function (x) {
        var label = String(x.label == null ? '' : x.label);
        var rowClass = filterClass('notFoundTable', label).trim();
        return '<tr' + (rowClass ? ' class="' + rowClass + '"' : '') + filterAttrs('notFoundTable', label) + '>' +
          '<td class="truncate"><span class="path-text">' + escapeHtml(label) + '</span></td>' +
          '<td class="num">' + n(x.value) + '</td>' +
          '<td class="truncate nf-src">' + escapeHtml(x.source || '') + '</td></tr>';
      }).join('') + '</tbody></table>';
  }

  function setRating(id, value, good, poor) {
    var el = $(id); if (!el) return;
    var v = Number(value);
    el.classList.remove('good', 'warn', 'bad');
    if (!value || !Number.isFinite(v)) { el.textContent = ''; return; }
    var cls = v <= good ? 'good' : (v <= poor ? 'warn' : 'bad');
    el.classList.add(cls);
    el.textContent = cls === 'good' ? 'gut' : (cls === 'warn' ? 'prüfen' : 'kritisch');
  }

  function renderPerformance(p) {
    setText('perfLoad', ms(p.load_time));
    setText('perfFcp',  ms(p.fcp));
    setText('perfLcp',  ms(p.lcp));
    setText('perfCls',  p.cls ? String(p.cls).replace('.',',') : '-');
    setText('perfInp',  ms(p.inp));
    setRating('perfLoadRating', p.load_time, 2500, 4000);
    setRating('perfFcpRating',  p.fcp, 1800, 3000);
    setRating('perfLcpRating',  p.lcp, 2500, 4000);
    setRating('perfClsRating',  p.cls, 0.1, 0.25);
    setRating('perfInpRating',  p.inp, 200, 500);
  }

  function renderHeatmap(rows) {
    var el=$('heatmap'); if (!el) return;
    var days=['Mo','Di','Mi','Do','Fr','Sa','So'];
    var heatRgb=cssVar('--heat-rgb', '11,31,58');
    var max=1;
    rows.forEach(function(r){ (r||[]).forEach(function(v){ if(v>max) max=v; }); });
    var html='<div class="heat-corner"></div>';
    for (var h=0; h<24; h++) {
      var major = (h % 3 === 0);
      var six = (h % 6 === 0);
      var label = major ? String(h).padStart(2,'0') : '';
      html+='<div class="heat-hour '+(major?'is-major':'is-minor')+(six?' is-six':'')+' '+(h>=12?'extra-hour':'')+'">'+label+'</div>';
    }
    for (var d=0; d<7; d++) {
      html+='<div class="heat-label">'+days[d]+'</div>';
      for (var hour=0; hour<24; hour++) {
        var v=rows[d]&&rows[d][hour]?rows[d][hour]:0;
        var a=v?(0.06+(v/max)*0.75):0.03;
        html+='<div class="heat-cell '+(hour>=12?'extra-hour':'')+'" role="img" '+
          'data-day="'+d+'" data-hour="'+hour+'" data-value="'+v+'" '+
          'aria-label="'+escapeHtml(HEAT_DAYS[d]+', '+hour+'–'+(hour+1)+' Uhr: '+n(v)+(Number(v)===1?' Aufruf':' Aufrufe'))+'" '+
          'style="background:rgba('+heatRgb+','+a.toFixed(3)+')"></div>';
      }
    }
    el.innerHTML=html;
    bindHeatmap(el);
  }

  // Aktivität: Beim Überfahren eines Felds erscheint derselbe Hinweis wie bei den Ringdiagrammen,
  // auf dem Handy beim Antippen. Ein Tippen daneben schließt ihn.
  var HEAT_DAYS = ['Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag','Sonntag'];
  function heatTipText(d, hour, v) {
    return '<strong>'+HEAT_DAYS[d]+', '+hour+'–'+(hour+1)+' Uhr</strong> <span>'+n(v)+(Number(v)===1?' Aufruf':' Aufrufe')+'</span>';
  }

  function heatShow(el, cell) {
    var card = el.closest('.card'); if (!card) return;
    var tip = card.querySelector('.heat-tip');
    if (!tip) { card.insertAdjacentHTML('beforeend', '<span class="heat-tip" role="tooltip" hidden></span>'); tip = card.querySelector('.heat-tip'); }
    var prev = el.querySelector('.heat-cell.is-hover');
    if (prev && prev !== cell) prev.classList.remove('is-hover');
    el._heatCell = cell || null;
    if (!cell) { tip.hidden = true; return; }
    cell.classList.add('is-hover');
    tip.innerHTML = heatTipText(Number(cell.dataset.day), Number(cell.dataset.hour), Number(cell.dataset.value));
    tip.hidden = false;
    var cr = card.getBoundingClientRect(), r = cell.getBoundingClientRect();
    var half = tip.offsetWidth / 2, pad = 8;
    var x = r.left + r.width / 2 - cr.left;
    x = Math.max(half + pad, Math.min(cr.width - half - pad, x));
    tip.style.left = x + 'px';
    tip.style.top = (r.top - cr.top) + 'px';
  }

  function bindHeatmap(el) {
    if (el._heatBound) { heatShow(el, null); return; }
    el._heatBound = true;
    el.addEventListener('pointermove', function (e) {
      if (e.pointerType !== 'mouse') return;
      var cell = e.target.closest('.heat-cell');
      if (cell !== el._heatCell) heatShow(el, cell);
    });
    el.addEventListener('pointerleave', function (e) { if (e.pointerType === 'mouse') heatShow(el, null); });
    el.addEventListener('click', function (e) {
      var cell = e.target.closest('.heat-cell');
      heatShow(el, cell && cell !== el._heatCell ? cell : (cell && e.pointerType === 'mouse' ? cell : null));
    });
    document.addEventListener('pointerdown', function (e) { if (el._heatCell && !el.contains(e.target)) heatShow(el, null); });
    var scroller = el.parentElement;
    if (scroller) scroller.addEventListener('scroll', function () { if (el._heatCell) heatShow(el, null); }, {passive: true});
  }

  function iconForDevice(d) {
    if (/^mobil/i.test(d)) return 'bi-phone';
    if (/tablet/i.test(d)) return 'bi-tablet';
    return 'bi-display';
  }

  // Letzte Besuche: Die fünf neuesten, je Besuch eine Zeile, auf Klick der Weg durch die Seiten.
  // „Mehr anzeigen“ oben rechts zeigt alle gelieferten (bis zu 25). Aufgeklappte Besuche, die Wahl
  // „Weitere“ und die Stelle in der Liste bleiben beim automatischen Neuladen (jede Minute) erhalten.
  var openVisits = {};
  var recentShown = 5, recentMore = false, recentItems = [];

  function visitTime(iso) {
    if (!iso) return '-';
    var today = localIso(new Date());
    if (iso.slice(0, 10) === today) return iso.slice(11, 16);
    return iso.slice(8, 10) + '.' + iso.slice(5, 7) + '., ' + iso.slice(11, 16);
  }

  function visitEventIcon(label) {
    if (/^Download: /.test(label)) return 'bi-file-earmark-arrow-down';
    if (/^E-Mail: /.test(label)) return 'bi-envelope';
    if (/^Telefon: /.test(label)) return 'bi-telephone';
    if (/^Link zu /.test(label)) return 'bi-box-arrow-up-right';
    if (/^Formular/.test(label)) return 'bi-send';
    return 'bi-lightning-charge';
  }

  function renderRecent(items) {
    var el=$('recentList'); if (!el) return;
    recentItems = items;
    var more = recentMore && items.length > recentShown;
    var btn = $('recentMore');
    if (btn) {
      btn.hidden = items.length <= recentShown;
      btn.textContent = more ? 'Weniger anzeigen' : 'Mehr anzeigen';
      btn.setAttribute('aria-expanded', more ? 'true' : 'false');
    }
    if (!items.length) { el.innerHTML=emptyHtml(); return; }
    var before = el.firstChild, scrolled = before && before.scrollTop ? before.scrollTop : 0;
    el.innerHTML='<div class="recent-list visit-list'+(more ? ' is-more' : '')+'">'+(more ? items : items.slice(0, recentShown)).map(function(v){
      var id = String(v.id || '').replace(/[^a-z0-9]/gi, '');
      var open = !!openVisits[id];
      var title = v.pageviews > 1 && v.exit && v.exit !== v.entry
        ? escapeHtml(v.entry)+'<span class="visit-arrow" aria-label="bis"> → </span>'+escapeHtml(v.exit)
        : escapeHtml(v.entry);
      var pages = v.pageviews === 1 ? '1 Seite' : n(v.pageviews)+' Seiten';
      var dur = Number(v.duration || 0) > 0 ? ' · '+seconds(v.duration) : '';
      // Heißen Stadt und Land gleich (Singapur, Hongkong), steht der Name nur einmal da.
      var sameName = v.city && v.country && String(v.city).toLowerCase() === String(v.country).toLowerCase();
      var place = (v.city && !/^unbekannt$/i.test(v.city) && !sameName ? escapeHtml(v.city)+', ' : '')+escapeHtml(v.country||'Unbekannt');
      var goals = (v.goals || []);
      var badges = '<span class="badge'+(v.live ? ' visit-live' : '')+'">'+(v.live ? '<span class="live-dot" aria-hidden="true"></span>live · ' : '')+escapeHtml(visitTime(v.time))+'</span>'+
        (goals.length ? '<span class="badge badge-success" title="'+escapeHtml(goals.join(', '))+'"><i class="bi bi-flag-fill" aria-hidden="true"></i>'+(goals.length === 1 ? escapeHtml(goals[0]) : goals.length+' Ziele')+'</span>' : '');
      var steps = (v.more ? '<div class="visit-step visit-more">… '+(v.more === 1 ? '1 früherer Schritt' : n(v.more)+' frühere Schritte')+'</div>' : '')+
        (v.steps || []).map(function(s){
          var when = '<span class="visit-step-time">'+escapeHtml(visitTime(s.time))+'</span>';
          if (s.path != null) {
            return '<div class="visit-step"><a class="table-link path-link" href="'+escapeHtml(projectUrlForPath(s.path))+'" target="_blank" rel="noopener noreferrer">'+escapeHtml(s.path)+'</a>'+when+'</div>';
          }
          return '<div class="visit-step visit-event"><span><i class="bi '+visitEventIcon(s.event || '')+'" aria-hidden="true"></i> '+escapeHtml(s.event || '')+'</span>'+when+'</div>';
        }).join('');
      return '<div class="visit'+(open ? ' is-open' : '')+'" data-visit="'+id+'">'+
        '<button type="button" class="recent-item visit-row" aria-expanded="'+(open ? 'true' : 'false')+'" aria-controls="visit-'+id+'">'+
          '<span class="recent-icon"><i class="bi '+iconForDevice(v.device||'')+'" aria-hidden="true"></i></span>'+
          '<span class="visit-main">'+
            '<span class="recent-title">'+title+'</span>'+
            '<span class="recent-meta">'+pages+dur+' · <span class="recent-flag">'+countryFlag(v.country_code||v.country||'')+'</span> '+place+
              ' · '+escapeHtml(v.source||'Direkt')+' · '+escapeHtml(v.browser||'')+'</span>'+
          '</span>'+
          '<span class="visit-side">'+badges+'</span>'+
          '<i class="bi bi-chevron-down visit-chevron" aria-hidden="true"></i>'+
        '</button>'+
        '<div class="visit-steps" id="visit-'+id+'"'+(open ? '' : ' hidden')+'>'+steps+'</div>'+
      '</div>';
    }).join('')+'</div>';
    if (more && scrolled) el.firstChild.scrollTop = scrolled;
  }

  function initRecent() {
    var el = $('recentList'); if (!el) return;
    var btn = $('recentMore');
    if (btn) btn.addEventListener('click', function () {
      recentMore = !recentMore;
      renderRecent(recentItems);
    });
    el.addEventListener('click', function (e) {
      var row = e.target.closest ? e.target.closest('.visit-row') : null;
      if (!row) return;
      var box = row.parentNode, id = box.getAttribute('data-visit');
      var open = !box.classList.contains('is-open');
      box.classList.toggle('is-open', open);
      row.setAttribute('aria-expanded', open ? 'true' : 'false');
      var steps = box.querySelector('.visit-steps');
      if (steps) steps.hidden = !open;
      if (open) openVisits[id] = true; else delete openVisits[id];
    });
  }
  function deltaBadge(cur, prev) {
    if (prev == null) return '';
    var c = Number(cur || 0), p = Number(prev || 0);
    if (p === 0 && c === 0) return '';
    // Bei kleinen Zahlen (beide unter 5) wirkt eine Prozentangabe dramatischer, als sie ist
    // (1 statt 2 wäre „▼ 50 %“): Dann steht die Differenz da, also „▼ 1“.
    var small = p > 0 && c < 5 && p < 5;
    var diff, text;
    if (p === 0) { diff = 1; text = 'neu'; }
    else if (small) { diff = c - p; text = fmt.format(Math.abs(diff)); }
    else { diff = Math.round((c - p) / p * 100); text = fmt.format(Math.abs(diff)) + ' %'; }
    var dir = diff > 0 ? 'up' : (diff < 0 ? 'down' : 'flat');
    var tone = dir === 'flat' ? 'neutral' : (dir === 'up' ? 'good' : 'bad');
    return '<span class="metric-delta is-' + tone + '" title="Vorher: ' + n(p) + '">' + (dir === 'flat' ? (small ? '± 0' : '± 0 %') : (dir === 'up' ? '▲ ' : '▼ ') + text) + '</span>';
  }
  function pctText(v) { return String(Math.round(Number(v || 0) * 10) / 10).replace('.', ',') + ' %'; }

  // Leere UTM-Karten: Angemeldet mit Verweis auf den Baukasten für Kampagnen-Links, im Teilen-Link nur der Hinweis.
  function campaignEmptyHtml() {
    var cfg = window.ANALYTICS_CONFIG || {};
    return '<div class="empty"><i class="bi bi-megaphone"></i><span>Noch keine Besuche über Kampagnen-Links' +
      (cfg.readOnly ? '' : '. <a class="table-link" href="' + escapeHtml(cfg.campaignUrl || 'integration.php#kampagnen') + '">Kampagnen-Link erstellen</a>') +
      '</span></div>';
  }

  function renderGoals(goals, previous) {
    var el = $('goalTable'); if (!el) return;
    var cfg = window.ANALYTICS_CONFIG || {};
    if (!goals.length) {
      // Angemeldet steht nur, wo man Ziele anlegt; der Teilen-Link kann das nicht und sagt nur, dass es keine gibt.
      el.innerHTML = '<div class="empty goal-empty"><i class="bi bi-flag"></i><span>' +
        (cfg.readOnly ? 'Noch keine Ziele angelegt' : 'Unter <a class="table-link" href="' + escapeHtml(cfg.integrationUrl || 'integration.php#goals') + '">Integration → Ziele</a> legst du fest, was als Abschluss zählt, zum Beispiel die Danke-Seite nach einer Anfrage') +
        '</span></div>';
      return;
    }
    var prevGoals = previous && previous.goals ? previous.goals : null;
    el.innerHTML = '<table class="table goal-table"><thead><tr><th>Ziel</th><th class="num">Abschlüsse</th><th class="num">Conversion-Rate</th><th class="goal-best" title="Quelle mit den meisten Abschlüssen">Beste Quelle</th></tr></thead><tbody>' +
      goals.map(function (g, i) {
        var best = g.sources && g.sources.length ? g.sources[0] : null;
        // Gleichstand bei den Abschlüssen: Die Rate entscheidet, die anderen stehen als „+N weitere“ mit Tooltip daneben.
        var tied = best ? Math.max(1, Number(g.tied || 1)) : 0;
        var tieTitle = tied > 1 ? 'Gleich viele Abschlüsse (' + n(best.conversions) + '): ' + g.sources.filter(function (s) { return s.conversions === best.conversions; }).map(function (s) { return s.label + ' ' + pctText(s.rate); }).join(', ') + (tied > g.sources.length ? ' …' : '') : '';
        var rowClass = filterClass('goalTable', g.name).trim();
        return '<tr' + (rowClass ? ' class="' + rowClass + '"' : '') + filterAttrs('goalTable', g.name) + '>' +
          '<td class="truncate"><strong class="goal-name">' + escapeHtml(g.name) + '</strong><small class="goal-def">' + (g.type === 'event' ? 'Event ' : 'Seite ') + escapeHtml(g.value) + '</small></td>' +
          '<td class="num"><span class="goal-cell">' + deltaBadge(g.conversions, prevGoals ? prevGoals[i] : null) + '<span class="goal-num">' + n(g.conversions) + '</span></span></td>' +
          '<td class="num">' + pctText(g.rate) + '</td>' +
          '<td class="goal-best"' + (tieTitle ? ' title="' + escapeHtml(tieTitle) + '"' : '') + '>' + (best ? escapeHtml(best.label) + ' <span class="goal-best-rate">' + pctText(best.rate) + '</span>' + (tied > 1 ? ' <span class="goal-best-more">+' + (tied - 1) + ' weitere</span>' : '') : '–') + '</td></tr>';
      }).join('') + '</tbody></table>';
  }

  function runBackup() {
    var btn = $('createBackup');
    if (!btn || !window.ANALYTICS_CONFIG.backupUrl) return;
    var original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Backup...';
    fetch(window.ANALYTICS_CONFIG.backupUrl, { method: 'POST', credentials: 'same-origin' })
      .then(function(res){ return res.json().then(function(data){ return { ok: res.ok, data: data }; }); })
      .then(function(result){
        if (!result.ok || !result.data || !result.data.success) {
          throw new Error((result.data && result.data.error) ? result.data.error : 'Backup fehlgeschlagen');
        }
        alert('Backup erstellt: ' + result.data.file + '\nDateien: ' + result.data.files);
      })
      .catch(function(err){ alert(err.message || 'Backup fehlgeschlagen'); })
      .finally(function(){ btn.disabled = false; btn.innerHTML = original; });
  }

  function bind() {
    document.querySelectorAll('.range-seg [data-range]').forEach(function(btn){
      btn.addEventListener('click', function(){
        var select = $('quickRange');
        if (!select) return;
        select.value = btn.getAttribute('data-range');
        select.dispatchEvent(new Event('change'));
        if (btn.getAttribute('data-range') !== 'manual') setRangeOpen(false);
      });
    });
    if ($('rangeToggle')) $('rangeToggle').addEventListener('click', function(){
      setRangeOpen(this.getAttribute('aria-expanded') !== 'true');
    });
    $('applyRange').addEventListener('click', function(){ updateRangeToggle(); setRangeOpen(false); load(); });
    if ($('exportCsv')) $('exportCsv').addEventListener('click', function(){ window.location.href=exportUrl(); });
    document.addEventListener('click', function(e){
      var remove = e.target.closest && e.target.closest('[data-remove-filter]');
      if (remove) {
        var key = remove.getAttribute('data-remove-filter');
        if (key === '*') { state.filters = {}; saveFilters(); renderFilterBar(); load(); }
        else setFilter(key, null);
        return;
      }
      if (e.target.closest && e.target.closest('a')) return;
      var hideBtn = e.target.closest && e.target.closest('.bar-hide, [data-hide-yes], [data-hide-no], .bar-confirm');
      if (hideBtn) {
        if (hideBtn.matches('.bar-hide')) hideCountryAsk(hideBtn);
        else if (hideBtn.matches('[data-hide-yes]')) hideCountry(hideBtn);
        else if (hideBtn.matches('[data-hide-no]')) { var box = hideBtn.closest('.bar-confirm'); if (box) box.remove(); }
        return;
      }
      var row = e.target.closest && e.target.closest('[data-fdim]');
      if (!row) return;
      var dim = row.getAttribute('data-fdim'), val = row.getAttribute('data-fval');
      setFilter(dim, state.filters[dim] === val ? null : val);
    });
    document.addEventListener('keydown', function(e){
      if (e.key !== 'Enter' && e.key !== ' ') return;
      if (!e.target.getAttribute || !e.target.getAttribute('data-fdim')) return;
      e.preventDefault();
      e.target.click();
    });
    if (window.matchMedia) {
      var scheme = window.matchMedia('(prefers-color-scheme: dark)');
      var rerender = function(){ if (state.data) render(state.data); };
      if (scheme.addEventListener) scheme.addEventListener('change', rerender); else if (scheme.addListener) scheme.addListener(rerender);
      window.addEventListener('qc-theme', rerender);
    }
    if ($('createBackup')) $('createBackup').addEventListener('click', runBackup);
    if ($('dateFrom')) $('dateFrom').addEventListener('change', function(){ rangeModeIsQuick = false; if ($('quickRange')) $('quickRange').value = 'manual'; syncRangeUi(); });
    if ($('dateTo')) $('dateTo').addEventListener('change', function(){ rangeModeIsQuick = false; if ($('quickRange')) $('quickRange').value = 'manual'; syncRangeUi(); });
    $('quickRange').addEventListener('change', function(){
      var value = String(this.value || '30');
      syncRangeUi();
      if (value === 'manual') {
        // Ein eigener Zeitraum beginnt mit dem heutigen Tag (von heute bis heute); Datum danach frei wählbar.
        // Ist schon ein eigener Zeitraum gewählt, bleibt er beim erneuten Klick auf „Manuell“ stehen.
        if (!rangeModeIsQuick) { updateRangeToggle(); return; }
        rangeModeIsQuick = false;
        var today = localIso(new Date());
        $('dateFrom').value = today;
        $('dateTo').value = today;
        updateRangeToggle();
        load();
        return;
      }
      rangeModeIsQuick = true;
      var r = rangeForQuick(value);
      $('dateFrom').value = r.from;
      $('dateTo').value   = r.to;
      updateRangeToggle();
      load();
    });
    document.querySelectorAll('.nav a[href^="#"]').forEach(function(a){
      a.addEventListener('click', function(e){
        document.querySelectorAll('.nav a').forEach(function(x){ x.classList.remove('active'); });
        a.classList.add('active');
        closeMobileMenu();
        // "Übersicht" springt ganz nach oben, damit die Zeitraum-Auswahl sichtbar bleibt.
        if (a.getAttribute('href') === '#top') {
          e.preventDefault();
          window.scrollTo(0, 0);
          if (history.replaceState) history.replaceState(null, '', location.pathname + location.search);
        }
      });
    });

    var mobileToggle = document.querySelector('.mobile-menu-toggle');
    var mobileBackdrop = document.querySelector('.mobile-menu-backdrop');

    function closeMobileMenu() {
      document.body.classList.remove('mobile-menu-open');
      if (mobileToggle) mobileToggle.setAttribute('aria-expanded', 'false');
    }

    function openMobileMenu() {
      document.body.classList.add('mobile-menu-open');
      if (mobileToggle) mobileToggle.setAttribute('aria-expanded', 'true');
    }

    if (mobileToggle) {
      mobileToggle.addEventListener('click', function(){
        if (document.body.classList.contains('mobile-menu-open')) closeMobileMenu();
        else openMobileMenu();
      });
    }
    if (mobileBackdrop) mobileBackdrop.addEventListener('click', closeMobileMenu);
    document.addEventListener('keydown', function(e){
      if (e.key === 'Escape') closeMobileMenu();
    });
  }

  document.addEventListener('DOMContentLoaded', function(){
    initDates();
    syncRangeUi();
    renderFilterBar();
    bind();
    initRecent();
    initMoreLists();
    initNotes();
    load();
    setInterval(load, 60000);
  });
})();
