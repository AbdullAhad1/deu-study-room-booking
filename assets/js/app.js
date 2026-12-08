/* DEU Study Rooms — small progressive enhancements. The app works without JS. */
(function () {
  'use strict';

  const toMin = (t) => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };
  const fmt = (min) => {
    const h = Math.floor(min / 60), m = min % 60;
    return h && m ? `${h}h ${m}m` : h ? `${h}h` : `${m}m`;
  };

  // Keep "end" after "start" in every start/end pair.
  document.querySelectorAll('form').forEach((form) => {
    const start = form.querySelector('[data-start]');
    const end = form.querySelector('[data-end]');
    if (!start || !end) return;

    const duration = form.querySelector('[data-duration]');
    const sync = (changed) => {
      const s = toMin(start.value), e = toMin(end.value);
      [...end.options].forEach((o) => { o.disabled = toMin(o.value) <= s; });
      if (e <= s) {
        const next = [...end.options].find((o) => toMin(o.value) >= s + 60) || [...end.options].find((o) => !o.disabled);
        if (next) end.value = next.value;
      }
      if (changed === 'end' && toMin(end.value) <= s) {
        start.value = [...start.options].reverse().find((o) => toMin(o.value) < toMin(end.value))?.value || start.value;
      }
      if (duration) duration.textContent = `Duration: ${fmt(toMin(end.value) - toMin(start.value))}`;
    };
    start.addEventListener('change', () => sync('start'));
    end.addEventListener('change', () => sync('end'));
    sync();
  });

  // Live headcount for the participants field.
  document.querySelectorAll('[data-booking-form]').forEach((form) => {
    const input = form.querySelector('[data-participants]');
    const out = form.querySelector('[data-headcount]');
    const cap = Number(form.dataset.capacity);
    if (!input || !out) return;
    const update = () => {
      const ids = new Set(input.value.split(/[\s,;]+/).filter(Boolean));
      const n = ids.size;
      out.textContent = `You + ${n} other${n === 1 ? '' : 's'} · ${cap} seats`;
      out.classList.toggle('field-error', n + 1 > cap);
    };
    input.addEventListener('input', update);
    update();
  });

  // Confirmation for destructive actions.
  document.addEventListener('click', (ev) => {
    const btn = ev.target.closest('[data-confirm]');
    if (btn && !window.confirm(btn.dataset.confirm)) ev.preventDefault();
  });

  // Dismissible alerts.
  document.querySelectorAll('[data-dismiss]').forEach((b) =>
    b.addEventListener('click', () => b.closest('.alert')?.remove())
  );

  // Filter chips submit immediately.
  document.querySelectorAll('[data-filter-form] input[type="radio"]').forEach((r) =>
    r.addEventListener('change', () => r.form.requestSubmit())
  );

  // Close an open "Edit time" popover when clicking elsewhere.
  document.addEventListener('click', (ev) => {
    document.querySelectorAll('details.popover[open]').forEach((d) => {
      if (!d.contains(ev.target)) d.removeAttribute('open');
    });
  });

  // Open a notice linked by #notice-ID.
  if (location.hash.startsWith('#notice-')) {
    const el = document.querySelector(location.hash);
    if (el && el.tagName === 'DETAILS') el.open = true;
  }

  // Header clock.
  const clock = document.querySelector('[data-clock]');
  if (clock) {
    const f = new Intl.DateTimeFormat('en-US', {
      timeZone: clock.dataset.tz || 'Asia/Seoul', weekday: 'short', month: 'short', day: 'numeric',
      hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    });
    const tick = () => {
      const p = Object.fromEntries(f.formatToParts(new Date()).map((x) => [x.type, x.value]));
      clock.textContent = `${p.weekday}, ${p.month} ${p.day} · ${p.hour}:${p.minute}`;
    };
    setInterval(tick, 15000);
  }
})();
