/* Screen 10 — Notifications (read/unread) and support center (FAQ, contact form with reference number) */
(function () {
  const { qs, qsa, get, send, html, esc, icon, url, ago, fmtDateTime, badge, toast, validate, formData, showErrors, withLoading, emptyState } = App;
  const user = App.cfg.user;
  let filter = '';

  const TYPE = {
    order_placed: ['clipboard', 'blue'], order_confirmed: ['check-circle', 'teal'], order_status: ['box', 'blue'], order_rejected: ['x', 'coral'],
    order_cancelled: ['x', 'coral'], order_completed: ['check-circle', 'green'], pickup_reminder: ['store', 'teal'], out_for_delivery: ['truck', 'blue'],
    delivery_assigned: ['truck', 'teal'], new_order: ['cart', 'sun'], announcement: ['megaphone', 'sun'], payment: ['card', 'green'],
    support: ['help', 'blue'], welcome: ['wave', 'teal'], listing_approved: ['check', 'green'], seller_verified: ['shield', 'green'],
  };

  async function loadNotifications() {
    const q = filter === 'unread' ? { filter: 'unread' } : filter ? { type: filter } : {};
    try {
      const { items, unread } = await get('/notifications', q);
      qs('#unread-n').textContent = unread ? `(${unread})` : '';
      const badgeEl = qs('[data-notif-count]'); if (badgeEl) { badgeEl.textContent = unread; badgeEl.classList.toggle('hidden', !unread); }
      html('#notifications', items.length ? items.map((n) => {
        const [ic, col] = TYPE[n.notification_type] || ['bell', 'blue'];
        return `<div class="notif ${n.is_read ? '' : 'unread'}" data-id="${n.id}">
          <div class="ic ${col}">${icon(ic)}</div>
          <div class="content">
            <strong>${esc(n.title)}</strong>
            <p>${esc(n.message)}</p>
            <time datetime="${esc(n.created_at)}" title="${esc(fmtDateTime(n.created_at))}">${ago(n.created_at)}</time>
            ${n.order_id ? ` · <a class="small" href="${url('/orders/' + n.order_id)}">View ${esc(n.order_number || 'order')}</a>` : ''}
          </div>
          <div class="n-actions">
            <button class="icon-btn" title="${n.is_read ? 'Mark as unread' : 'Mark as read'}" data-toggle="${n.is_read ? 0 : 1}">${icon(n.is_read ? 'mail' : 'check')}</button>
            <button class="icon-btn" title="Delete" data-del>${icon('trash')}</button>
          </div></div>`;
      }).join('') : emptyState(filter === 'unread' ? 'You are all caught up' : 'No notifications yet', 'Order updates and announcements will appear here.'));
    } catch (e) { html('#notifications', emptyState('Could not load notifications', e.message)); }
  }

  async function loadRequests() {
    const rows = await get('/support-requests');
    html('#my-requests', rows.length ? rows.map((s) => `<div class="order-list-item" style="cursor:default"><div><strong>${esc(s.reference_number)}</strong> ${badge(s.status)}<div class="small">${esc(s.subject)}</div><div class="small muted">${fmtDateTime(s.created_at)}${s.order_number ? ' · ' + esc(s.order_number) : ''}</div></div></div>`).join('') : '<div class="card-body muted small">No support requests yet.</div>');
  }

  if (user) {
    qs('#notif-tabs').addEventListener('click', (e) => { const b = e.target.closest('[data-f]'); if (!b) return; filter = b.dataset.f; qsa('#notif-tabs button').forEach((x) => x.classList.toggle('active', x === b)); loadNotifications(); });
    qs('#mark-all').addEventListener('click', async (e) => withLoading(e.currentTarget, async () => { await send('PATCH', '/notifications/read-all'); toast('All notifications marked as read', 'success'); loadNotifications(); }));
    qs('#notifications').addEventListener('click', async (e) => {
      const row = e.target.closest('.notif'); if (!row) return;
      const t = e.target.closest('[data-toggle]'); const d = e.target.closest('[data-del]');
      try {
        if (t) { await send('PATCH', `/notifications/${row.dataset.id}/read`, { is_read: t.dataset.toggle === '1' }); loadNotifications(); }
        if (d) { await send('DELETE', '/notifications/' + row.dataset.id); row.remove(); toast('Notification deleted'); loadNotifications(); }
      } catch (err) { toast(err.message, 'error'); }
    });

    // Support form
    const preselect = new URLSearchParams(location.search).get('order');
    get('/orders', { limit: 50 }).then((orders) => {
      qs('#s-order').insertAdjacentHTML('beforeend', orders.map((o) => `<option value="${esc(o.order_number)}" ${o.order_number === preselect ? 'selected' : ''}>${esc(o.order_number)} · ${esc(App.statusLabel(o.status))}</option>`).join(''));
      if (preselect) { qs('#s-subject').value = 'Help with order ' + preselect; qs('#support-form').scrollIntoView({ behavior: 'smooth' }); }
    }).catch(() => {});
    qs('#support').addEventListener('submit', (e) => {
      e.preventDefault(); const form = e.currentTarget; if (!validate(form)) return;
      const data = formData(form); if (!data.order_number) delete data.order_number;
      withLoading(form.querySelector('[type=submit]'), async () => {
        try {
          const r = await send('POST', '/support-requests', data);
          form.reset();
          const box = qs('#ref-result'); box.classList.remove('hidden');
          box.innerHTML = `<div class="ref-box" style="margin-top:16px">${icon('check-circle')} Concern submitted. Your reference number:<strong>${esc(r.data.reference_number)}</strong><span class="small">Keep it for follow-ups. We reply within 24 hours.</span></div>`;
          toast(r.message, 'success'); loadRequests(); loadNotifications();
        } catch (err) { showErrors(form, err); }
      });
    });
    loadNotifications();
    loadRequests();
  }

  get('/config').then((c) => html('#contact-list', `<div>${icon('phone')} <a href="tel:${esc(c.support.phone)}">${esc(c.support.phone)}</a></div><div>${icon('mail')} <a href="mailto:${esc(c.support.email)}">${esc(c.support.email)}</a></div><div>${icon('clock')} ${esc(c.support.hours)}</div><div>${icon('pin')} ${esc(c.service_area.name)}</div>`)).catch(() => {});
  if (App.cfg.page.tab === 'support' && location.hash !== '#support-form') qs('#support-form')?.scrollIntoView({ block: 'start' });
})();
