// Plugin deactivated: YOOtheme's own name is back.
async page => {
  const base = 'WP_BASE';
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : String(detail) });

  await page.context().clearCookies();
  await page.e2eSignIn(page, `${base}/wp-login.php`, 'admin', 'yootheme-local-123');
  const item = (await page.locator('#adminmenu a[href*="yootheme=customizer"]').first().innerText()).trim();
  check('plugin off: admin menu item reads YOOtheme again', item === 'YOOtheme', item);

  return JSON.stringify(results);
}
