// run.sh puts every *.e2e.js in the place of TEST below, so that each of them gets three things on its page object:
//
// page.e2eSignIn(page, address, user, password): signs in on the login page of WordPress or of Joomla's administrator. WordPress
// puts the focus into the user field a moment after its login page was read; a fill under way then types into that field and
// the form goes without a password. So: fill until both fields hold their text.
//
// page.e2eForm(page, address, field): opens one of Joomla's forms. Joomla keeps the opened id in the session; a request the
// dashboard sent in the background can write the older session back, and Joomla then returns to the list. So: open it until
// the field is there, three times at most.
//
// page.e2eWatch(context): Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a
// network address appears or disappears on this machine, and one does whenever any Docker container starts or stops. A page
// that lost a file of the lab this way proves nothing, pass or fail: the test ends in "NETWORK CHANGED" and run.sh starts the
// site again. No other failure is repeated for that. A test that opens a context of its own hands it to e2eWatch.
async page => {
  const dropped = [];
  page.e2eWatch = context => context.on('requestfailed', request => {
    if (request.failure()?.errorText === 'net::ERR_NETWORK_CHANGED' && /^http:\/\/(localhost|127\.0\.0\.\d+):/.test(request.url())) dropped.push(request.url());
  });
  page.e2eWatch(page.context());
  page.e2eSignIn = async (page, address, user, password) => {
    await page.goto(address);
    const wordpress = await page.locator('#user_login').count() > 0;
    const [name, secret, button] = wordpress ? ['#user_login', '#user_pass', '#wp-submit'] : ['#mod-login-username', '#mod-login-password', '#btn-login-submit'];
    for (let filled = false, tries = 0; !filled && tries < 5; tries++) {
      await page.fill(name, user);
      await page.fill(secret, password);
      filled = await page.evaluate(([name, secret, user, password]) => document.querySelector(name).value === user && document.querySelector(secret).value === password, [name, secret, user, password]);
    }
    await Promise.all([page.waitForNavigation(), page.click(button)]);
    await page.waitForFunction(button => !document.querySelector(button) && document.readyState !== 'loading', button);
  };
  page.e2eForm = async (page, address, field) => {
    for (let tries = 0; tries < 3; tries++) {
      await page.goto(address, { waitUntil: 'networkidle' });
      if (await page.locator(field).count() > 0) break;
    }
  };
  const test =
TEST
  ;
  let result, error;
  try { result = await test(page); } catch (thrown) { error = thrown; }
  if (dropped.length) throw new Error(`NETWORK CHANGED: Chrome dropped ${dropped.length} requests, the first ${dropped[0]}`);
  if (error) throw error;
  return result;
}
