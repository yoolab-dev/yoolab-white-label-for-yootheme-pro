// A client (Administrator group: may edit plugins) tries to switch the guard off in the White
// Label plugin's own options. The save must be refused; run.sh checks the stored params.
async page => {
  const base = 'JOOMLA_BASE/administrator/index.php';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.route(u => u.href.includes('guidedtours'), r => r.abort());
  await page.e2eSignIn(page, base, 'LOGIN_USER', 'LOGIN_PASSWORD');

  await page.e2eForm(page, `${base}?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID`, '#jform_params_brand');
  const out = await page.evaluate(async () => {
    const f = document.forms.adminForm;
    const off = f && f.querySelector('[name="jform[params][hide_technical]"][value="0"]');
    if (!off) return { error: `no hide_technical field at ${location.href}` };
    off.checked = true;
    f.elements.task.value = 'plugin.save';
    const r = await fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin' });
    const html = await r.text();
    return { status: r.status, refused: /only the agency may change these settings/.test(html) };
  });
  check('plugin options (client): switching the guard off is refused', !out.error && out.refused, JSON.stringify(out));

  return JSON.stringify(results);
}
