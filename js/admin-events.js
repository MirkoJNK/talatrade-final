(() => {
  const root = document.getElementById('event-view');
  const form = document.getElementById('event-filter');
  const rows = document.getElementById('event-rows');
  const status = document.getElementById('event-status');
  const prev = document.getElementById('event-prev'), next = document.getElementById('event-next');
  let offset = 0, order = '', busy = false;
  const limit = 25;
  function cell(tr, value) { const td = tr.insertCell(); td.textContent = value ?? '—'; return td; }
  async function load() {
    if (busy) return;
    busy = true; prev.disabled = next.disabled = true; form.querySelector('button').disabled = true;
    status.textContent = 'Loading transaction history…'; rows.replaceChildren();
    try {
      const query = new URLSearchParams({ limit, offset }); if (order) query.set('order_id', order);
      const result = await TalaTradeAPI.request('events?' + query, root.dataset.csrf);
      for (const e of result.data) {
        const tr = rows.insertRow(); cell(tr, e.occurred_at); cell(tr, e.event_type); cell(tr, e.order.id);
        cell(tr, `${e.actor.role} #${e.actor.user_id}`); cell(tr, `${e.order.status_before ?? 'New'} → ${e.order.status_after}`);
        cell(tr, e.order.total.amount); const td = cell(tr, '');
        const details = document.createElement('details'), summary = document.createElement('summary'), pre = document.createElement('pre');
        summary.textContent = 'View event document'; pre.textContent = JSON.stringify(e, null, 2); details.append(summary, pre); td.append(details);
      }
      status.textContent = `${result.data.length} event(s) on this page. ${result.pending_events} event(s) awaiting delivery (all orders).`;
      if (!result.data.length) status.textContent += ' No matching events. Create or update an order and ensure the background worker is running.';
      document.getElementById('event-page').textContent = `Page ${Math.floor(offset / limit) + 1}`;
      prev.disabled = offset === 0; next.disabled = result.data.length < limit;
    } catch (e) { status.textContent = e.message; prev.disabled = offset === 0; }
    finally { busy = false; form.querySelector('button').disabled = false; }
  }
  form.addEventListener('submit', e => { e.preventDefault(); if (busy) return; order = form.elements.order_id.value; offset = 0; load(); });
  prev.addEventListener('click', () => { if (!busy) { offset = Math.max(0, offset - limit); load(); } });
  next.addEventListener('click', () => { if (!busy) { offset += limit; load(); } });
  load();
})();
