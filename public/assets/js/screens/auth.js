/* Screen 2 — Registration and login */
(function () {
  const { qs, qsa, validate, formData, showErrors, withLoading, send, url, toast } = App;
  const next = new URLSearchParams(location.search).get('next');
  const safeNext = next && next.startsWith('/') && !next.startsWith('//') ? next : null;

  function setTab(tab) {
    qsa('[role=tab]').forEach((b) => b.classList.toggle('active', b.dataset.tab === tab));
    qs('#login-form').classList.toggle('hidden', tab !== 'login');
    qs('#register-form').classList.toggle('hidden', tab !== 'register');
    history.replaceState(null, '', url('/' + tab) + location.search);
    document.title = (tab === 'login' ? 'Log in' : 'Create an account') + ' · IsdaDiretso';
  }
  qsa('[data-tab]').forEach((b) => b.addEventListener('click', (e) => { e.preventDefault(); setTab(b.dataset.tab); }));

  qsa('input[name=role]').forEach((r) => r.addEventListener('change', () => {
    const seller = qs('input[name=role]:checked').value === 'seller';
    qs('.seller-only').classList.toggle('hidden', !seller);
    qs('#r-biz').required = seller;
    qs('[data-reg-title]').textContent = seller ? 'Become a seller' : 'Create your account';
    qs('[data-addr-label]').textContent = seller ? 'Pickup / landing site address' : 'Delivery address';
  }));
  qs('#r-biz').required = qs('input[name=role]:checked').value === 'seller';

  qsa('[data-demo]').forEach((b) => b.addEventListener('click', () => {
    qs('#l-id').value = b.dataset.demo; qs('#l-pw').value = 'Password123!'; qs('#login-form button[type=submit]').click();
  }));

  const go = (res) => {
    const target = safeNext && !safeNext.startsWith(App.cfg.base + '/login') ? safeNext : url(res.data.redirect);
    location.href = target;
  };

  qs('#login-form').addEventListener('submit', (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    if (!validate(form)) return;
    withLoading(form.querySelector('[type=submit]'), async () => {
      try { const res = await send('POST', '/auth/login', formData(form)); toast('Welcome back, ' + res.data.user.full_name.split(' ')[0] + '!', 'success'); go(res); }
      catch (err) { showErrors(form, err); }
    });
  });

  qs('#register-form').addEventListener('submit', (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    if (!validate(form)) return;
    const data = formData(form);
    if (data.password !== data.password_confirmation) { showErrors(form, { message: 'Passwords do not match', errors: { password_confirmation: 'Passwords do not match' } }); return; }
    withLoading(form.querySelector('[type=submit]'), async () => {
      try { const res = await send('POST', '/auth/register', data); toast(res.message, 'success'); go(res); }
      catch (err) { showErrors(form, err); }
    });
  });
})();
