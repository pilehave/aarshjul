// Årshjul: lidt JavaScript til formularen og eksport af hjulet som PNG/PDF.
(function () {
  'use strict';

  // --- Formular: vis kun felterne til den valgte gentagelsesregel ---
  var rec = document.getElementById('recurrence');
  function updateRules() {
    document.querySelectorAll('[data-rules]').forEach(function (el) {
      var on = el.getAttribute('data-rules').split(' ').indexOf(rec.value) !== -1;
      el.hidden = !on;
      el.querySelectorAll('input, select').forEach(function (i) { i.disabled = !on; });
    });
  }
  if (rec) { rec.addEventListener('change', updateRules); updateRules(); }

  // --- Formular: slutdato og varighed holdes i sync (begge datoer medregnes) ---
  var startIn = document.getElementById('start_date');
  var endIn = document.getElementById('period_end');
  var durIn = document.getElementById('duration_days');
  if (startIn && endIn && durIn) {
    var DAY = 86400000;
    var parse = function (v) { return /^\d{4}-\d{2}-\d{2}$/.test(v) ? Date.parse(v + 'T00:00:00Z') : NaN; };
    var fmt = function (t) { return new Date(t).toISOString().slice(0, 10); };
    var syncEnd = function () {
      var s = parse(startIn.value), d = parseInt(durIn.value, 10);
      if (!isNaN(s) && d >= 1) endIn.value = fmt(s + (d - 1) * DAY);
      if (!isNaN(s)) endIn.min = startIn.value;
    };
    var syncDuration = function () {
      var s = parse(startIn.value), e = parse(endIn.value);
      if (isNaN(s) || isNaN(e)) return;
      if (e < s) { endIn.value = startIn.value; e = s; }
      durIn.value = Math.round((e - s) / DAY) + 1;
    };
    startIn.addEventListener('change', syncEnd);
    durIn.addEventListener('input', syncEnd);
    endIn.addEventListener('change', syncDuration);
    if (!isNaN(parse(startIn.value))) endIn.min = startIn.value;
  }

  // --- Formular: vis farven for den valgte kategori ---
  var cat = document.getElementById('category_id');
  var swatch = document.getElementById('category-swatch');
  if (cat && swatch) {
    var updateSwatch = function () {
      swatch.style.background = cat.selectedOptions[0].getAttribute('data-color') || '#fff';
    };
    cat.addEventListener('change', updateSwatch);
    updateSwatch();
  }

  // --- Formular: vælg personer (eller brugere til "Find en dato") ved at skrive navnet; valgte vises som "navn ×," i feltet ---
  // data-people er listen at vælge fra, data-name navnet på de skjulte felter, data-empty teksten, når intet matcher
  document.querySelectorAll('.tokens[data-people]').forEach(function (picker) {
    var all = JSON.parse(picker.getAttribute('data-people'));
    var fieldName = picker.getAttribute('data-name') || 'people[]';
    var emptyText = picker.getAttribute('data-empty') || 'Ingen personer matcher. Opret dem under "Personer".';
    var placeholder = picker.getAttribute('data-placeholder') || 'fx Anne Holm';
    var input = picker.querySelector('.token-input');
    var list = picker.querySelector('.token-suggest');
    var active = -1;
    var chosen = function () {
      return Array.prototype.map.call(picker.querySelectorAll('input[type=hidden]'), function (i) { return +i.value; });
    };
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
    var updatePlaceholder = function () { input.placeholder = picker.querySelector('.token') ? '' : placeholder; };
    var hide = function () {
      list.hidden = true; active = -1;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
    };
    var highlight = function (n) {
      var items = list.querySelectorAll('li[data-id]');
      if (!items.length) return;
      active = (n + items.length) % items.length;
      items.forEach(function (li, i) { li.classList.toggle('active', i === active); li.setAttribute('aria-selected', i === active ? 'true' : 'false'); });
      input.setAttribute('aria-activedescendant', items[active].id); // skærmlæseren læser det markerede forslag op
      items[active].scrollIntoView({ block: 'nearest' });
    };
    var suggest = function () {
      var q = input.value.trim().toLowerCase();
      var taken = chosen();
      var hits = all.filter(function (p) { return taken.indexOf(p.id) === -1 && p.name.toLowerCase().indexOf(q) !== -1; });
      if (!q && !hits.length) { hide(); return; }
      list.innerHTML = hits.length
        ? hits.map(function (p) { return '<li role="option" id="' + picker.id + '-opt-' + p.id + '" aria-selected="false" data-id="' + p.id + '">' + esc(p.name) + '</li>'; }).join('')
        : '<li class="none" role="option" aria-disabled="true">' + esc(emptyText) + '</li>';
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      input.removeAttribute('aria-activedescendant');
      active = -1;
      if (hits.length && q) highlight(0);
    };
    var add = function (id) {
      var p = all.filter(function (x) { return x.id === id; })[0];
      if (!p || chosen().indexOf(id) !== -1) return;
      var t = document.createElement('span');
      t.className = 'token';
      t.innerHTML = esc(p.name) + '<button type="button" class="token-x" title="Fjern ' + esc(p.name) + '" aria-label="Fjern ' + esc(p.name) + '">×</button>'
        + '<input type="hidden" name="' + esc(fieldName) + '" value="' + p.id + '">';
      picker.insertBefore(t, input);
      input.value = '';
      updatePlaceholder();
      input.focus();
      suggest(); // vis de resterende personer, så den næste kan vælges med det samme
    };
    picker.addEventListener('click', function (ev) {
      var x = ev.target.closest('.token-x');
      if (x) { x.parentNode.remove(); updatePlaceholder(); input.focus(); suggest(); return; }
      if (ev.target === picker || ev.target === input) { input.focus(); if (list.hidden) suggest(); }
    });
    list.addEventListener('mousedown', function (ev) {
      ev.preventDefault(); // behold fokus i feltet
      var li = ev.target.closest('li[data-id]');
      if (li) add(+li.getAttribute('data-id'));
    });
    input.addEventListener('input', suggest);
    input.addEventListener('focus', suggest);
    input.addEventListener('blur', hide);
    input.addEventListener('keydown', function (ev) {
      var items = list.querySelectorAll('li[data-id]');
      if (ev.key === 'ArrowDown') { ev.preventDefault(); if (list.hidden) suggest(); highlight(active + 1); }
      else if (ev.key === 'ArrowUp') { ev.preventDefault(); highlight(active - 1); }
      else if (ev.key === 'Enter' || ev.key === ',') {
        if (ev.key === 'Enter' && list.hidden && !input.value) return; // lad Enter sende formularen som normalt
        ev.preventDefault();
        if (!list.hidden && items[active]) add(+items[active].getAttribute('data-id'));
      }
      else if (ev.key === 'Escape') { hide(); }
      else if (ev.key === 'Backspace' && !input.value) {
        var tokens = picker.querySelectorAll('.token');
        if (tokens.length) { tokens[tokens.length - 1].remove(); updatePlaceholder(); suggest(); }
      }
    });
  });

  // --- Formular: tilføj/fjern rækker med links og forslag til "Find en dato". data-add-link er id'et på rækkernes beholder ---
  // En ny række er en kopi af den sidste, tømt undtagen felterne med data-keep (fx tidspunkterne i et forslag)
  function addLinkRow(box) {
    var rows = box.querySelectorAll('.link-row');
    var row = rows[rows.length - 1].cloneNode(true);
    row.querySelectorAll('input:not([data-keep])').forEach(function (i) { i.value = ''; });
    box.appendChild(row);
    return row;
  }
  document.addEventListener('click', function (ev) {
    var add = ev.target.closest('[data-add-link]');
    if (add) { addLinkRow(document.getElementById(add.getAttribute('data-add-link'))); return; }
    if (!ev.target.matches('[data-remove-row]')) return;
    var row = ev.target.closest('.link-row');
    if (row.parentNode.querySelectorAll('.link-row').length > 1) row.remove(); else row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
  });

  // --- Formular: Find en dato (se Poll). Er afsnittet slået fra, er det disabled, så intet af det sendes med ---
  var pollBox = document.getElementById('poll');
  var pollOpen = document.getElementById('poll-open');
  if (pollBox && pollOpen) {
    var draftBox = document.getElementById('hidden');
    var setPoll = function (on) {
      pollBox.hidden = !on;
      pollBox.disabled = !on;
      pollOpen.hidden = on;
    };
    pollOpen.addEventListener('click', function () {
      setPoll(true);
      if (draftBox) draftBox.checked = true; // indtil datoen er fundet, er begivenheden en kladde
      document.getElementById('poll-users-input').focus();
    });
    document.getElementById('poll-remove').addEventListener('click', function () {
      if (!confirm('Fjern "Find en dato"? Forslag og svar slettes, når du gemmer.')) return;
      setPoll(false);
      pollOpen.focus();
    });
    // En startdato udfylder slutdatoen, hvis den er tom eller før startdatoen
    pollBox.addEventListener('change', function (ev) {
      if (ev.target.name !== 'poll_start_date[]') return;
      var end = ev.target.closest('.poll-row').querySelector('[name="poll_end_date[]"]');
      if (!end.value || end.value < ev.target.value) end.value = ev.target.value;
    });
    // "Brug": forslagets datoer bliver begivenhedens, og tidspunktet sættes efter titlen (samme regel som Poll::titleWithTime).
    // Et klik på det valgte forslag fjerner valget igen (datoen og titlen ændres ikke tilbage)
    var chosenIn = document.getElementById('poll-chosen');
    var pollStatus = document.getElementById('poll-status');
    pollBox.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-poll-use]');
      if (!btn) return;
      var undo = chosenIn.value === btn.getAttribute('data-poll-use');
      chosenIn.value = undo ? '' : btn.getAttribute('data-poll-use');
      pollBox.querySelectorAll('[data-poll-use]').forEach(function (b) {
        var on = !undo && b === btn;
        b.textContent = on ? 'Valgt ✓' : 'Brug';
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.closest('tr').classList.toggle('is-chosen', on);
      });
      if (undo) {
        pollStatus.textContent = 'Valget er fjernet. Når du gemmer, kan der svares igen.';
        return;
      }
      startIn.value = btn.getAttribute('data-start');
      startIn.dispatchEvent(new Event('change'));
      endIn.value = btn.getAttribute('data-end');
      endIn.dispatchEvent(new Event('change'));
      var title = document.querySelector('.event-form input[name="title"]');
      title.value = title.value.replace(/\s+$/, '').replace(/ kl\. \d{2}\.\d{2}(–\d{2}\.\d{2})?$/, '') + btn.getAttribute('data-time');
      if (draftBox) draftBox.checked = false;
      pollStatus.textContent = 'Datoen er overført, tidspunktet står efter titlen, og "Vis ikke på årshjul" er slået fra. Gem for at lukke for flere svar.';
    });
  }

  // --- Kategorier: vælges en baggrundsfarve, sættes fluebenet i "Baggrund", ellers gemmes farven ikke ---
  document.addEventListener('input', function (ev) {
    if (!ev.target.matches('.ring-color input[type=color]')) return;
    var box = ev.target.closest('.ring-color').querySelector('input[type=checkbox]');
    if (box) box.checked = true;
  });

  // --- Forside: beskrivelser vises med 2 linjer; "Vis mere" kun når teksten faktisk er længere ---
  var descs = document.querySelectorAll('.occ-desc');
  function updateDescToggles() {
    descs.forEach(function (d) {
      if (d.classList.contains('is-open')) return;
      d.nextElementSibling.hidden = d.scrollHeight <= d.clientHeight + 1;
    });
  }
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('.occ-more');
    if (!btn) return;
    var open = btn.previousElementSibling.classList.toggle('is-open');
    btn.textContent = open ? 'Vis mindre' : 'Vis mere';
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  window.addEventListener('resize', updateDescToggles);
  updateDescToggles();

  // --- Forside: skjul/vis begivenhedslisten, så hjulet kan blive større ---
  var toggleList = document.getElementById('toggle-list');
  if (toggleList) {
    var root = document.documentElement;
    var syncToggle = function () {
      var hidden = root.classList.contains('list-hidden');
      toggleList.textContent = hidden ? 'Vis begivenheder' : 'Skjul begivenheder';
      toggleList.setAttribute('aria-expanded', hidden ? 'false' : 'true');
    };
    toggleList.addEventListener('click', function () {
      var hidden = root.classList.toggle('list-hidden');
      try { localStorage.setItem('aarshjul.listHidden', hidden ? '1' : '0'); } catch (e) {}
      syncToggle();
      updateDescToggles(); // en skjult liste kan ikke måles, så tjek igen, når den vises
    });
    syncToggle();
  }

  // --- Forside: klik på en begivenhed i hjulet åbner en modal med detaljerne i stedet for redigering ---
  var modal = document.getElementById('occ-modal');
  var occData = document.getElementById('occ-data');
  var wheelEl = document.getElementById('wheel');
  if (modal && occData && wheelEl && modal.showModal) {
    var details = JSON.parse(occData.textContent);
    var canEdit = modal.getAttribute('data-can-edit') === '1'; // læsere ser flueben og noter, men kan ikke ændre dem
    var field = function (name) { return modal.querySelector('[data-f="' + name + '"]'); };
    // Et symbol (✓, ⏳, →), som skærmlæsere springer over, evt. erstattet af en skjult tekst, fulgt af teksten
    var withSymbol = function (el, symbol, srText, text) {
      var s = document.createElement('span');
      s.setAttribute('aria-hidden', 'true');
      s.textContent = symbol;
      el.appendChild(s);
      if (srText) {
        var sr = document.createElement('span');
        sr.className = 'sr-only';
        sr.textContent = srText;
        el.appendChild(sr);
      }
      el.appendChild(document.createTextNode(' ' + text));
    };
    var showRow = function (name, on) { modal.querySelectorAll('[data-row="' + name + '"]').forEach(function (el) { el.hidden = !on; }); };
    var openOcc = function (d) {
      field('title').textContent = d.title;
      field('category').textContent = d.category;
      field('category').style.setProperty('--c', d.color);
      field('period').textContent = d.period;
      field('recurrence').textContent = d.recurrence;
      field('description').textContent = d.description;
      field('description').hidden = !d.description;
      // Flueben: samme formular som i listen. Efter gem åbnes modalen igen via #forekomst=id_dato
      var check = field('check');
      var box = check.elements.done;
      var locked = d.blocked && !d.done;
      check.elements.id.value = d.id;
      check.elements.date.value = d.date;
      check.elements.back.value = location.pathname + location.search + '#forekomst=' + d.id + '_' + d.date;
      box.checked = d.done;
      box.disabled = locked || !canEdit;
      box.parentNode.title = !canEdit ? '' : locked ? 'Kan først krydses af, når forudsætningerne er opfyldt' : 'Marker som opfyldt';
      field('status').hidden = !locked;
      field('overdue').hidden = !d.overdue;
      field('draft').hidden = !d.draft;
      field('completed').textContent = d.completed || '';
      field('completed').hidden = !d.completed;

      // Note, links og filer for kun denne forekomst
      var nf = field('note-form');
      nf.elements.id.value = d.id;
      nf.elements.date.value = d.date;
      nf.elements.back.value = check.elements.back.value;
      nf.elements.note.value = d.note;
      field('note-by').textContent = d.note_by || '';
      field('note-by').hidden = !d.note_by;
      nf.elements['files[]'].value = '';
      var linkList = field('link-list');
      linkList.textContent = '';
      d.links.forEach(function (l) {
        var li = document.createElement('li'), a = document.createElement('a');
        a.href = l.url; a.target = '_blank'; a.rel = 'noopener'; a.textContent = l.label || l.url;
        if (l.by) a.title = 'Tilføjet af ' + l.by;
        li.appendChild(a); linkList.appendChild(li);
      });
      linkList.hidden = !d.links.length;
      var linkBox = document.getElementById('occ-links');
      var linkRows = linkBox.querySelectorAll('.link-row');
      for (var i = 1; i < linkRows.length; i++) linkRows[i].remove();
      linkRows[0].querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
      d.links.forEach(function (l, i) {
        var row = i ? addLinkRow(linkBox) : linkRows[0];
        row.querySelector('[name="link_url[]"]').value = l.url;
        row.querySelector('[name="link_label[]"]').value = l.label;
      });
      var files = field('files');
      files.textContent = '';
      d.files.forEach(function (f) {
        var li = document.createElement('li'), a = document.createElement('a'), size = document.createElement('small');
        a.href = 'download.php?id=' + f.id + '&occ=1'; a.textContent = f.name;
        size.textContent = ' (' + f.kb.toLocaleString('da-DK') + ' KB, ' + f.by.charAt(0).toLowerCase() + f.by.slice(1) + ') ';
        var del = document.createElement('label'), box = document.createElement('input');
        del.className = 'inline'; box.type = 'checkbox'; box.name = 'delete_file[]'; box.value = f.id;
        del.appendChild(box); del.appendChild(document.createTextNode(' slet'));
        li.appendChild(a); li.appendChild(size);
        if (f.delete) li.appendChild(del); // bidragydere kan kun slette deres egne filer
        files.appendChild(li);
      });
      files.hidden = !d.files.length;
      if (!canEdit) {
        // Kun det, der er skrevet; skjul tomme felter og hele afsnittet, hvis der intet er
        field('note-label').hidden = !d.note;
        field('links-label').hidden = !d.links.length;
        field('files-label').hidden = !d.files.length;
        nf.hidden = !d.note && !d.links.length && !d.files.length;
      }

      var people = field('people');
      people.textContent = '';
      d.people.forEach(function (name) {
        var c = document.createElement('span');
        c.className = 'chip'; c.textContent = name;
        people.appendChild(c);
      });
      showRow('people', d.people.length > 0);

      var prereqs = field('prereqs');
      prereqs.textContent = '';
      d.prereqs.forEach(function (p) {
        var div = document.createElement('div');
        div.className = 'prereq ' + (p.done ? 'ok' : 'wait');
        withSymbol(div, p.done ? '✓' : '⏳', p.done ? 'Opfyldt:' : 'Venter:', p.title + ' (' + (p.date || 'ingen forekomst') + ')');
        prereqs.appendChild(div);
      });
      showRow('prereqs', d.prereqs.length > 0);

      var dependents = field('dependents');
      dependents.textContent = '';
      d.dependents.forEach(function (p) {
        var div = document.createElement('div');
        div.className = 'prereq';
        withSymbol(div, '→', '', p.title + ' (' + (p.date || 'ingen forekomst') + ')');
        dependents.appendChild(div);
      });
      showRow('dependents', d.dependents.length > 0);

      field('edit').hidden = !d.edit;
      if (d.edit) field('edit').href = d.edit;
      field('copy').hidden = !d.copy;
      if (d.copy) field('copy').href = d.copy;
      field('poll').hidden = !d.poll;
      if (d.poll) field('poll').href = d.poll;
      modal.showModal();
    };
    wheelEl.addEventListener('click', function (ev) {
      var a = ev.target.closest('a[data-occ]');
      if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button !== 0) return; // ctrl-klik o.l. åbner stadig redigering
      var d = details[a.getAttribute('data-occ')];
      if (!d) return;
      ev.preventDefault();
      openOcc(d);
    });
    field('check').elements.done.addEventListener('change', function () { this.form.submit(); });
    modal.addEventListener('close', function () {
      if (location.hash.indexOf('#forekomst=') === 0) history.replaceState(null, '', location.pathname + location.search);
    });
    var reopen = /^#forekomst=(\d+)_(\d{4}-\d{2}-\d{2})$/.exec(location.hash);
    if (reopen) {
      var hit = details.filter(function (x) { return x.id === +reopen[1] && x.date === reopen[2]; })[0];
      if (hit) openOcc(hit);
    }
    modal.addEventListener('click', function (ev) {
      // Luk ved klik på en lukkeknap eller på baggrunden uden for modalen
      if (ev.target.closest('[data-close]') || ev.target === modal) modal.close();
    });
  }

  // --- Forside: filtrene (data-autosubmit) sendes, når de ændres ---
  // Med musen sendes en liste med det samme. Med tastaturet skifter piletasterne værdien i en lukket liste (Chrome/Edge på
  // Windows), og hvert tryk ville genindlæse siden (WCAG 3.2.2). Så sendes den først ved Enter, eller når feltet forlades.
  // Et afkrydsningsfelt sendes altid med det samme, da mellemrum er et bevidst valg
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
    if (el.type === 'checkbox') { el.addEventListener('change', function () { el.form.submit(); }); return; }
    var initial = el.value, keyed = false;
    var send = function () { if (el.value !== initial) el.form.submit(); };
    el.addEventListener('mousedown', function () { keyed = false; });
    el.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') { ev.preventDefault(); send(); }
      else if (ev.key !== 'Tab' && ev.key !== 'Shift') keyed = true;
    });
    el.addEventListener('change', function () { if (!keyed) send(); });
    el.addEventListener('blur', function () { if (keyed) send(); });
  });

  // --- Forside: kalenderabonnement. data-open-dialog åbner dialogen; #kalender åbner den efter oprettelse af adressen ---
  document.querySelectorAll('[data-open-dialog]').forEach(function (btn) {
    var dlg = document.getElementById(btn.getAttribute('data-open-dialog'));
    if (!dlg || !dlg.showModal) return;
    btn.addEventListener('click', function () { dlg.showModal(); });
    dlg.addEventListener('click', function (ev) {
      if (ev.target.closest('[data-close]') || ev.target === dlg) dlg.close();
    });
    dlg.addEventListener('close', function () {
      if (location.hash === '#kalender') history.replaceState(null, '', location.pathname + location.search);
    });
    if (dlg.id === 'ical-modal' && location.hash === '#kalender') dlg.showModal();
  });

  // --- Kalenderadresse: kopiér adressen i feltet ved siden af knappen (forsiden og Min konto) ---
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-copy]');
    if (!btn) return;
    var input = btn.parentNode.querySelector('input');
    var done = function () {
      btn.textContent = 'Kopieret ✓';
      setTimeout(function () { btn.textContent = 'Kopiér'; }, 2000);
    };
    input.select();
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); });
    } else {
      document.execCommand('copy'); // uden https (fx http://192.168...) findes navigator.clipboard ikke
      done();
    }
  });

  // --- Forside: søgning. Mens man skriver, filtreres listen, og hjulet dæmper det, der ikke matcher (samme regel som Events::matches) ---
  var search = document.getElementById('search');
  if (search && occData) {
    var norm = function (s) { return s.toLocaleLowerCase('da'); };
    var hay = JSON.parse(occData.textContent).map(function (d) {
      return norm([d.title, d.description, d.category].concat(d.people, d.draft ? ['kladde'] : []).join('\n'));
    });
    var listItems = document.querySelectorAll('#event-list > .occ[data-occ]');
    var months = document.querySelectorAll('#event-list > .month');
    var arcs = document.querySelectorAll('#wheel a[data-occ]');
    var filterQ = document.getElementById('filter-q');
    var searchEmpty = document.getElementById('search-empty');
    // Adressen med søgningen sat eller fjernet
    var withQ = function (href, q) {
      var u = new URL(href, location.href);
      if (q) u.searchParams.set('q', q); else u.searchParams.delete('q');
      return u;
    };
    var applySearch = function () {
      var q = search.value.trim();
      var words = norm(q).split(/\s+/).filter(Boolean);
      var hit = function (k) {
        var h = hay[k];
        return h !== undefined && words.every(function (w) { return h.indexOf(w) !== -1; });
      };
      var shown = 0;
      listItems.forEach(function (el) {
        el.hidden = !hit(el.getAttribute('data-occ'));
        if (!el.hidden) shown++;
      });
      // En måned vises kun, hvis mindst én af dens begivenheder gør
      months.forEach(function (m) {
        var any = false;
        for (var el = m.nextElementSibling; el && !el.classList.contains('month'); el = el.nextElementSibling) {
          if (el.classList.contains('occ') && !el.hidden) { any = true; break; }
        }
        m.hidden = !any;
      });
      arcs.forEach(function (a) { a.classList.toggle('is-dim', words.length > 0 && !hit(a.getAttribute('data-occ'))); });
      searchEmpty.hidden = !words.length || shown > 0 || !listItems.length;
      // Søgningen står i adressen og følger med, når man skifter periode eller filter
      var u = withQ(location.href, q);
      history.replaceState(null, '', u.pathname + u.search + u.hash);
      document.querySelectorAll('a[href^="?"]').forEach(function (a) { a.setAttribute('href', withQ(a.getAttribute('href'), q).search || '?'); });
      filterQ.value = q;
      filterQ.disabled = !q;
      updateDescToggles(); // beskrivelser, der var skjult, kan først måles nu
    };
    search.addEventListener('input', applySearch);
    search.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Escape') return;
      if (search.value) { search.value = ''; applySearch(); } else search.blur();
    });
    document.addEventListener('click', function (ev) {
      if (!ev.target.closest('[data-search-all]')) return;
      ev.preventDefault();
      search.form.submit();
    });
    // Genvej: / eller Ctrl+K sætter fokus i søgefeltet (/ kun, når man ikke skriver i et andet felt)
    document.addEventListener('keydown', function (ev) {
      var t = ev.target;
      var typing = t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName);
      var slash = ev.key === '/' && !typing && !ev.ctrlKey && !ev.metaKey && !ev.altKey;
      var ctrlK = (ev.ctrlKey || ev.metaKey) && !ev.altKey && ev.key.toLowerCase() === 'k';
      if (!(slash || ctrlK) || (modal && modal.open)) return;
      ev.preventDefault();
      search.focus();
      search.select();
    });
    if (search.value.trim()) applySearch();
  }

  // --- Eksport ---
  var wheel = document.getElementById('wheel');
  if (!wheel) return;
  var year = wheel.getAttribute('data-year');
  var fileYear = year.replace(/[\/\s]+/g, '-');

  // En SVG tegnet som billede kan ikke hente sidens fonte, så Geist lægges ind i SVG'en som data-URL.
  // Fontfilen findes via preload-linket i layout.php og hentes kun én gang. Fejler det, bruges reservefonten
  var fontCss = null;
  function wheelFontCss() {
    if (fontCss) return fontCss;
    var link = document.querySelector('link[rel="preload"][as="font"]');
    fontCss = !link ? Promise.resolve('') : fetch(link.href).then(function (r) {
      if (!r.ok) throw new Error(r.status);
      return r.blob();
    }).then(function (blob) {
      return new Promise(function (resolve) {
        var fr = new FileReader();
        fr.onload = function () {
          resolve('@font-face{font-family:Geist;font-weight:100 900;src:url(' + fr.result.replace(/^data:[^;,]*/, 'data:font/woff2') + ') format("woff2")}');
        };
        fr.onerror = function () { resolve(''); };
        fr.readAsDataURL(blob);
      });
    }).catch(function () { return ''; });
    return fontCss;
  }

  async function wheelToCanvas(scale) {
    var svg = wheel.querySelector('svg').cloneNode(true);
    svg.querySelectorAll('a').forEach(function (a) { while (a.firstChild) a.parentNode.insertBefore(a.firstChild, a); a.remove(); });
    var css = await wheelFontCss();
    if (css) {
      var style = document.createElementNS('http://www.w3.org/2000/svg', 'style');
      style.textContent = css;
      svg.insertBefore(style, svg.firstChild);
    }
    var size = 1000 * scale;
    svg.setAttribute('width', size); svg.setAttribute('height', size);
    var xml = new XMLSerializer().serializeToString(svg);
    var url = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(xml);
    return new Promise(function (resolve, reject) {
      var img = new Image();
      img.onload = function () {
        var c = document.createElement('canvas');
        c.width = size; c.height = size;
        var ctx = c.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, size, size);
        ctx.drawImage(img, 0, 0, size, size);
        resolve(c);
      };
      img.onerror = reject;
      img.src = url;
    });
  }

  function download(href, name) {
    var a = document.createElement('a');
    a.href = href; a.download = name;
    document.body.appendChild(a); a.click(); a.remove();
  }

  function loadJsPdf() {
    if (window.jspdf) return Promise.resolve(window.jspdf.jsPDF);
    return new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = 'assets/vendor/jspdf.umd.min.js';
      s.onload = function () { resolve(window.jspdf.jsPDF); };
      s.onerror = function () { reject(new Error('Kunne ikke indlæse jsPDF. Brug i stedet Udskriv → Gem som PDF.')); };
      document.head.appendChild(s);
    });
  }

  function listForPdf() {
    var out = [];
    document.querySelectorAll('#event-list > .month, #event-list > .occ').forEach(function (el) {
      if (el.classList.contains('month')) { out.push({ month: el.textContent.trim() }); return; }
      out.push({
        title: el.querySelector('.occ-title').textContent.trim(),
        category: el.querySelector('.occ-cat').textContent.trim(),
        meta: el.querySelector('.occ-meta').textContent.replace(/\s+/g, ' ').trim(),
        people: Array.prototype.map.call(el.querySelectorAll('.chip'), function (c) { return c.textContent; }).join(', '),
        done: el.classList.contains('is-done'),
        blocked: el.classList.contains('is-blocked'),
        overdue: el.classList.contains('is-overdue'),
        draft: el.classList.contains('is-draft'),
        note: (el.querySelector('.occ-note') || { textContent: '' }).textContent.trim()
      });
    });
    return out;
  }

  async function exportPdf() {
    var JsPDF = await loadJsPdf();
    var canvas = await wheelToCanvas(2);
    var pdf = new JsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
    pdf.setFontSize(18); pdf.text('Årshjul ' + year, 105, 15, { align: 'center' });
    pdf.addImage(canvas.toDataURL('image/png'), 'PNG', 10, 22, 190, 190);

    pdf.addPage();
    var y = 15;
    pdf.setFontSize(16); pdf.text('Begivenheder ' + year, 15, y); y += 8;
    listForPdf().forEach(function (r) {
      if (y > 280) { pdf.addPage(); y = 15; }
      if (r.month) { y += 3; pdf.setFontSize(12); pdf.setFont(undefined, 'bold'); pdf.text(r.month, 15, y); pdf.setFont(undefined, 'normal'); y += 6; return; }
      pdf.setFontSize(10);
      if (r.overdue) pdf.setTextColor(214, 69, 69);
      pdf.text((r.done ? '[x] ' : '[  ] ') + r.title + ' (' + r.category + ')' + (r.draft ? '  (kladde)' : '') + (r.overdue ? '  (overskredet)' : '') + (r.blocked && !r.done ? '  (venter på forudsætning)' : ''), 18, y); y += 4.5;
      pdf.setTextColor(0);
      pdf.setFontSize(8); pdf.setTextColor(100);
      pdf.splitTextToSize(r.meta + (r.people ? ' · ' + r.people : ''), 175).forEach(function (line) { pdf.text(line, 24, y); y += 4; });
      if (r.note) pdf.splitTextToSize('Note: ' + r.note, 175).forEach(function (line) { if (y > 287) { pdf.addPage(); y = 15; } pdf.text(line, 24, y); y += 4; });
      pdf.setTextColor(0); y += 1.5;
    });
    pdf.save('aarshjul-' + fileYear + '.pdf');
  }

  document.querySelectorAll('[data-export]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var kind = btn.getAttribute('data-export');
      btn.disabled = true;
      var job = kind === 'png'
        ? wheelToCanvas(2).then(function (c) { download(c.toDataURL('image/png'), 'aarshjul-' + fileYear + '.png'); })
        : exportPdf();
      job.catch(function (e) { alert(e.message || e); }).finally(function () { btn.disabled = false; });
    });
  });
})();
