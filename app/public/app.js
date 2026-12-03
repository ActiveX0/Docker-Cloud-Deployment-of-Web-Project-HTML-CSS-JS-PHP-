let csrf = null;
let inventory = [];
const $ = (query) => document.querySelector(query);
const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));

async function api(action, data) {
  const options = data === undefined ? {} : {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf || ''}, body:JSON.stringify(data)};
  const reply = await fetch(`/api.php?action=${action}`, {...options, credentials:'same-origin'});
  const body = await reply.json();
  if (!reply.ok) throw new Error(body.error || 'Request failed');
  return body;
}
function showLogin() { $('#login').hidden = false; $('#dashboard').hidden = true; }
function showDashboard() { $('#login').hidden = true; $('#dashboard').hidden = false; }
function flash(message, error = false) {
  const el = $('#flash'); el.textContent = message; el.hidden = false; el.classList.toggle('bad', error);
  setTimeout(() => { el.hidden = true; }, 4800);
}
async function refresh() {
  try {
    const data = await api('dashboard'); inventory = data.products;
    $('#stat-products').textContent = inventory.length;
    $('#stat-low').textContent = inventory.filter(p => p.suggested_order).length;
    $('#stat-units').textContent = inventory.reduce((sum,p) => sum + p.quantity, 0);
    $('#updated').textContent = `Updated ${new Date(data.updated_at).toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'})}`;
    const low = inventory.filter(p => p.suggested_order);
    $('#recommendations').innerHTML = low.length ? low.map(p => `<div class="rec"><div class="rec-icon">↗</div><div class="rec-main"><strong>${escapeHtml(p.name)}</strong><span>${escapeHtml(p.reason)}</span></div><div class="rec-order"><small>SUGGESTED ORDER</small><strong>${p.suggested_order} <span>units</span></strong></div></div>`).join('') : '<div class="empty">All products have enough stock for their forecast demand.</div>';
    $('#products').innerHTML = inventory.length ? inventory.map(p => `<tr><td><div class="product-cell"><span class="product-icon">${escapeHtml(p.name[0].toUpperCase())}</span><strong>${escapeHtml(p.name)}</strong></div></td><td class="mono">${escapeHtml(p.sku)}</td><td><strong>${p.quantity}</strong> units</td><td>${p.reorder_point} units</td><td>${p.days_left === null ? '—' : p.days_left + ' days'}</td><td><span class="status ${p.status === 'Restock' ? 'warn' : 'good'}">${escapeHtml(p.status)}</span></td><td><button class="text-button" data-product="${p.id}">Update →</button></td></tr>`).join('') : '<tr><td colspan="7">No products yet.</td></tr>';
    $('#activity').innerHTML = data.movements.length ? data.movements.map(m => `<div class="activity-row"><span class="activity-icon ${m.delta < 0 ? 'sale' : 'receive'}">${m.delta < 0 ? '↗' : '↙'}</span><div><strong>${escapeHtml(m.name)}</strong><small>${escapeHtml(m.note)} · ${new Date(m.created_at).toLocaleString()}</small></div><b>${m.delta > 0 ? '+' : ''}${m.delta}</b></div>`).join('') : '<div class="empty">No recent movements. Record a sale or stock receipt to begin.</div>';
  } catch (err) { if (/Sign in first/.test(err.message)) showLogin(); else flash(err.message, true); }
}

$('#login-form').addEventListener('submit', async (event) => {
  event.preventDefault(); $('#login-error').textContent = '';
  try { const result = await api('login', {password:$('#password').value}); csrf = result.csrf; $('#password').value = ''; showDashboard(); await refresh(); }
  catch (err) { $('#login-error').textContent = err.message; }
});
$('#logout').addEventListener('click', async () => { try { await api('logout', {}); } finally { csrf=null; showLogin(); } });
$('#refresh').addEventListener('click', refresh);
$('#add-open').addEventListener('click', () => $('#product-dialog').showModal());
document.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => document.getElementById(button.dataset.close).close()));
$('#products').addEventListener('click', (event) => {
  const button = event.target.closest('[data-product]'); if (!button) return;
  const p = inventory.find(item => item.id === Number(button.dataset.product)); if (!p) return;
  $('#stock-title').textContent = p.name;
  $('#stock-form').elements.product_id.value = p.id;
  $('#stock-dialog').showModal();
});
$('#product-form').addEventListener('submit', async (event) => {
  event.preventDefault(); const form = event.currentTarget;
  try { await api('product', Object.fromEntries(new FormData(form))); form.reset(); $('#product-dialog').close(); flash('Product added successfully.'); await refresh(); }
  catch (err) { flash(err.message, true); }
});
$('#stock-form').addEventListener('submit', async (event) => {
  event.preventDefault(); const form = event.currentTarget;
  try { await api('stock', Object.fromEntries(new FormData(form))); $('#stock-dialog').close(); flash('Stock updated successfully.'); await refresh(); }
  catch (err) { flash(err.message, true); }
});
api('status').then(result => { if (result.authenticated) {csrf=result.csrf; showDashboard(); refresh();} else showLogin(); }).catch(() => showLogin());
