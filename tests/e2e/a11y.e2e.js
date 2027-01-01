// What the agency and its clients see of the plugin, for the keyboard and for assistive technology. The plugin has one
// screen of its own (the settings: a page on WordPress, the plugin's options on Joomla) and changes others: the brand and
// the icon in the administrator, the sidebar of YOOtheme's customizer, which panels a client finds in it.
// run.sh runs this twice on the same site: with the plugin on, then with it off. The second run holds the two against each
// other: with the plugin on, axe must find nothing more, Tab must stop at nothing that YOOtheme does not have too, and the
// focus must show wherever it shows without the plugin. What is wrong with the plugin off as well is the CMS's or
// YOOtheme's, and is only told. In the settings everything counts: no finding of axe, a name of its own for every control,
// a focus that shows, and what the form is for done with the keyboard alone.
// run.sh fills the words in capitals; the line SEEN is what the first run found. axe-core comes with `npm ci`.
async main => {
  const joomla = 'PLATFORM' === 'joomla', on = 'RUN_MODE' === 'on', base = joomla ? 'JOOMLA_BASE' : 'WP_BASE', brand = 'BRAND_VALUE';
  const before =
SEEN
  ;
  const login = base + (joomla ? '/administrator/index.php' : '/wp-login.php');
  const users = { agency: ['admin', 'yootheme-local-123'], client: ['CLIENT_USER', 'CLIENT_PASSWORD'] };
  const customizer = base + (joomla ? '/administrator/index.php?option=com_ajax&templateStyle=THEME_ID&p=customizer&format=html' : '/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer');
  const settings = base + (joomla ? '/administrator/index.php?option=com_plugins&task=plugin.edit&extension_id=EXTENSION_ID' : '/wp-admin/options-general.php?page=whitelabel');
  const OURS = joomla ? '.control-group:has([id^="jform_params_"])' : '.wrap'; // the plugin's part of the settings screen
  // Known defects: [rule of axe, selector of the elements]. Told in every run and not counted. None today.
  const known = [];
  // What changes by itself between the two runs, on Joomla's first page: who signed in, what was edited or installed lately, and
  // the question about statistics, which comes when it likes.
  const PASSING = joomla ? '.card:not(:has(.quick-icons)), #system-message-container' : ':not(*)';
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const results = [], notes = new Set(), seen = {};
  const check = (name, pass, detail = '') => results.push({ name: `a11y ${name}`, pass: !!pass, detail: pass ? '' : JSON.stringify(detail).slice(0, 900) });
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await main.evaluate(() => navigator.userAgent);
  check('runs in WANTED_BROWSER', (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === 'WANTED_BROWSER', agent);
  const plain = text => text.split(brand).join('YOOtheme'); // the brand stands where YOOtheme's name stood

  // Nothing has changed on the page for 300 ms, and nothing is on its way: a panel that slides in has other colours meanwhile.
  const settled = page => page.evaluate(async () => {
    await new Promise(done => {
      const finish = () => { observer.disconnect(); done(); };
      const observer = new MutationObserver(() => { clearTimeout(quiet); quiet = setTimeout(finish, 300); });
      let quiet = setTimeout(finish, 300);
      observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
      setTimeout(finish, 4000);
    });
    const moving = document.getAnimations().filter(a => a.effect?.getComputedTiming().endTime !== Infinity);
    await Promise.race([Promise.all(moving.map(a => a.finished.catch(() => {}))), new Promise(done => setTimeout(done, 3000))]);
  });

  async function open(user) {
    const context = await main.context().browser().newContext({ viewport: sizes.desktop });
    main.e2eWatch(context);
    await context.addInitScript({ path: 'node_modules/axe-core/axe.min.js' });
    await context.addInitScript(() => {
      // How an element looks where a focus can show: on itself and around it. Only lines that are drawn: a :focus rule also
      // moves the offset of an outline that is not there.
      window.e2eLook = el => [el, el.parentElement].filter(Boolean).map(e => {
        const s = getComputedStyle(e);
        const line = (style, width, ...more) => (style === 'none' || parseFloat(width) === 0 ? 'none' : [style, width, ...more].join(' '));
        return [line(s.outlineStyle, s.outlineWidth, s.outlineColor, s.outlineOffset), line(s.borderTopStyle, s.borderTopWidth, s.borderTopColor),
          line(s.borderBottomStyle, s.borderBottomWidth, s.borderBottomColor), s.boxShadow, s.backgroundColor, s.color, s.textDecorationLine].join(' ');
      }).join(' | ');
      // The name assistive technology reads, as far as this page needs it.
      window.e2eName = el => {
        const by = (el.getAttribute('aria-labelledby') || '').split(/\s+/).filter(Boolean).map(id => document.getElementById(id)?.textContent ?? '').join(' ');
        return (by || el.getAttribute('aria-label') || [...(el.labels ?? [])].map(l => l.textContent).join(' ') || el.textContent || (el.type === 'submit' && el.value) || el.getAttribute('title') || '')
          .trim().replace(/\s+/g, ' ').slice(0, 60);
      };
    });
    const page = await context.newPage();
    page.setDefaultTimeout(20000);
    page.on('dialog', d => d.accept().catch(() => {}));
    if (joomla) await page.route(u => u.href.includes('guidedtours'), r => r.abort());
    if (user) await main.e2eSignIn(page, login, ...users[user]);
    return { context, page };
  }

  // Once per page: after it Firefox and WebKit go on from where the focus was, not from the top.
  // Tab from the top until the focus leaves the page, enters a frame (the preview: a page of the site) or meets a stop again.
  async function walk(page) {
    const stops = [];
    await page.evaluate(() => { document.activeElement?.blur?.(); window.e2eStops = []; });
    while (stops.length < 200) {
      await page.keyboard.press('Tab');
      // Firefox moves the focus a moment after the key.
      await page.waitForFunction(n => { const el = document.activeElement; return el && el !== document.body && el !== window.e2eStops[n]; }, stops.length - 1, { timeout: 600, polling: 20 }).catch(() => {});
      const stop = await page.evaluate(async ([OURS, PASSING]) => {
        const el = document.activeElement;
        if (!el || el === document.body || el === document.documentElement || el.localName === 'iframe' || window.e2eStops.includes(el)) return null;
        window.e2eStops.push(el);
        await Promise.all(document.getAnimations().filter(a => a instanceof CSSTransition && a.effect?.target?.contains(el)).map(a => a.finished.catch(() => {})));
        const box = el.getBoundingClientRect();
        return { tag: el.localName, id: el.id, name: window.e2eName(el), ours: !!el.closest(OURS), passing: !!el.closest(PASSING), look: window.e2eLook(el), there: box.width > 0 && box.height > 0 && el.checkVisibility({ visibilityProperty: true }) };
      }, [OURS, PASSING]);
      if (!stop) break;
      stops.push(stop);
    }
    const calm = await page.evaluate(async () => {
      document.activeElement?.blur?.();
      await Promise.all(document.getAnimations().filter(a => a instanceof CSSTransition).map(a => a.finished.catch(() => {})));
      return window.e2eStops.map(el => window.e2eLook(el));
    });
    return stops.map(({ look, ...stop }, n) => ({ ...stop, name: plain(stop.name), shown: stop.there && look !== calm[n] }));
  }

  // axe-core, every rule, on the page itself. The preview in the customizer is a page of the site, and is looked at as one.
  const audit = page => page.evaluate(async ([OURS, PASSING, known]) => {
    const found = await window.axe.run(document, { resultTypes: ['violations'], elementRef: true, iframes: false });
    return found.violations.flatMap(v => v.nodes.map(node => ({
      rule: v.id, html: node.html.replace(/\s+/g, ' ').slice(0, 160), ours: !!node.element?.closest(OURS), passing: !!node.element?.closest(PASSING),
      known: known.some(([rule, selector]) => rule === v.id && node.element?.matches(selector)),
    })));
  }, [OURS, PASSING, known]);

  async function look(page, name, load) {
    for (const [size, viewport] of Object.entries(sizes)) {
      await page.setViewportSize(viewport);
      await load();
      await settled(page);
      const found = await audit(page), stops = await walk(page);
      seen[`${name}, ${size}`] = { found: found.filter(v => !v.passing).map(v => ({ ...v, html: plain(v.html) })), stops: stops.filter(s => !s.passing) };
    }
    await page.setViewportSize(sizes.desktop);
  }

  const section = async page => {
    await page.waitForFunction(() => window.yootheme && yootheme.customizer && document.querySelector('.yo-sidebar-logo'), null, { timeout: 45000 });
    await settled(page);
  };

  // The visitor's page has nothing of the plugin.
  const visitor = await open(null);
  await look(visitor.page, 'a visitor on the home page', () => visitor.page.goto(`${base}/`));
  await visitor.context.close();

  for (const user of Object.keys(users)) {
    const { context, page } = await open(user);
    await look(page, `the ${user} in the administrator`, async () => {
      await page.goto(base + (joomla ? '/administrator/index.php' : '/wp-admin/index.php'));
      // Joomla's icons say "Checking …" until their answers are in, one after the other: each then has one of these classes.
      if (joomla) await page.waitForFunction(() => [...document.querySelectorAll('.quick-icons a[id^="plg_quickicon_"]')].every(a => a.matches('.success, .warning, .danger')), null, { timeout: 45000 }).catch(() => {});
    });
    const entry = seen[`the ${user} in the administrator, desktop`].stops.filter(s => /YOOtheme/.test(s.name) && s.tag === 'a');
    check(`the ${user} in the administrator: Tab reaches YOOtheme's customizer, and it shows`, entry.length > 0 && entry.every(s => s.shown), entry);
    if (!joomla) await look(page, `the ${user} on the home page`, () => page.goto(`${base}/`));
    const enter = async () => { await page.goto(customizer); await section(page); };
    await look(page, `the ${user} in the customizer`, enter);
    await look(page, `the ${user} in the customizer's settings`, async () => {
      await enter();
      await page.getByRole('link', { name: /^(Settings|Einstellungen)$/ }).first().click(); // the client on WordPress has the site in German
    });
    await context.close();
  }

  if (!on) {
    for (const [name, off] of Object.entries(seen)) {
      const now = before?.[name];
      if (!now) { check(`${name}: seen with the plugin on`, false); continue; }
      const count = (list, rule) => list.filter(v => v.rule === rule).length;
      const more = [...new Set(now.found.map(v => v.rule))].filter(rule => count(now.found, rule) > count(off.found, rule));
      check(`${name}: axe finds nothing more with the plugin`, more.length === 0,
        more.map(rule => [rule, now.found.filter(v => v.rule === rule && !off.found.some(o => o.rule === rule && o.html === v.html)).map(v => v.html)]));
      for (const { rule } of off.found) notes.add(`without the plugin axe finds ${rule}: ${name.replace(/^the \w+ |, \w+$/g, '')}`);
      const what = s => `${s.tag} "${s.name}"`;
      // The way to the plugin's own page, for the agency alone.
      const mine = s => !joomla && what(s) === 'a "White Label"' && name.startsWith('the agency in the administrator') && s.shown;
      const added = now.stops.filter(s => !mine(s) && !off.stops.some(o => what(o) === what(s))).map(what);
      check(`${name}: Tab stops at nothing new (${now.stops.length} of ${off.stops.length})`, now.stops.length > 0 && added.length === 0, added);
      const hidden = now.stops.filter(s => !s.shown && off.stops.some(o => what(o) === what(s) && o.shown)).map(what);
      check(`${name}: the focus shows where it shows without the plugin`, hidden.length === 0, hidden);
      if (!name.includes('client')) check(`${name}: Tab stops wherever it does without the plugin`, off.stops.every(o => now.stops.some(s => what(s) === what(o))), off.stops.filter(o => !now.stops.some(s => what(s) === what(o))).map(what));
    }
    return JSON.stringify([...results, ...[...notes].map(note => ({ note }))]);
  }

  // The settings.
  const { context, page } = await open('agency');
  const reach = async (selector, key = 'Tab') => {
    // Without it no key can reach it, and each look at it would wait: end here.
    if (await page.locator(selector).count() === 0) throw new Error(`a11y: there is no ${selector}`);
    const there = () => page.evaluate(selector => !!document.activeElement?.matches(selector), selector);
    for (let n = 0; n < 200 && !await there(); n++) { await page.keyboard.press(key); await page.waitForTimeout(30); }
    return there();
  };
  const openSettings = () => main.e2eForm(page, settings, joomla ? '#jform_params_brand' : '#whitelabel-brand');
  const enter = async what => { // Enter on something that sends the form
    const [sent] = await Promise.all([page.waitForNavigation().then(() => true, () => false), page.keyboard.press('Enter')]);
    check(`settings: Enter on ${what} sends the form`, sent, await page.evaluate(() => document.activeElement?.outerHTML.slice(0, 200)));
  };
  for (const [size, viewport] of Object.entries(sizes)) {
    await page.setViewportSize(viewport);
    await openSettings();
    await settled(page);
    const found = await audit(page), stops = (await walk(page)).filter(s => s.ours);
    const mine = found.filter(v => v.ours);
    check(`settings, ${size}: axe finds nothing`, mine.every(v => v.known), mine.filter(v => !v.known).map(v => `${v.rule}: ${v.html}`));
    for (const v of mine.filter(v => v.known)) notes.add(`known: axe finds ${v.rule}`);
    for (const v of found.filter(v => !v.ours)) notes.add(`around the settings axe finds ${v.rule}`);
    const controls = await page.evaluate(OURS => [...document.querySelectorAll(`:is(${OURS}) :is(input:not([type=hidden]), button, select, textarea, a[href])`)]
      .filter(el => !el.disabled && el.tabIndex >= 0 && el.checkVisibility({ visibilityProperty: true })).map(el => ({ type: el.type, group: el.name, id: el.id, name: window.e2eName(el) })), OURS);
    const single = controls.filter((c, n) => c.type !== 'radio' || controls.findIndex(o => o.group === c.group) === n); // Tab stops once at a group of radio buttons
    check(`settings, ${size}: Tab stops once at each of the ${single.length} controls`, single.length > 5 && stops.length === single.length, [stops.map(s => s.name), single.map(c => c.name)]);
    check(`settings, ${size}: every stop shows its focus`, stops.every(s => s.shown), stops.filter(s => !s.shown));
    const names = single.filter(c => c.type !== 'radio').map(c => c.name);
    const twice = names.filter((name, n) => !name || names.indexOf(name) !== n);
    if (joomla) { if (twice.length) notes.add(`the CMS's own field: same name twice: ${[...new Set(twice)].join(', ')}`); } else check(`settings, ${size}: every control has a name of its own`, twice.length === 0, twice);
    const loose = await page.evaluate(OURS => [...document.querySelectorAll(`:is(${OURS}) label[for]`)].filter(l => !document.getElementById(l.htmlFor) || document.getElementById(l.htmlFor).type === 'hidden').map(l => l.textContent.trim()), OURS);
    check(`settings, ${size}: every label belongs to a control that can be used`, loose.length === 0, loose);
  }
  await page.setViewportSize(sizes.desktop);
  await openSettings();
  await settled(page);

  if (!joomla) {
    const help = await page.evaluate(() => [...document.querySelectorAll('.wrap td .description')].filter(p => !document.querySelector(`[aria-describedby~="${p.id || '-'}"]`)).map(p => p.textContent.trim().slice(0, 40)));
    check('settings: every explanation is read with its field', help.length === 0, help);

    // A picture is chosen and taken away again with the keyboard.
    const focus = () => page.evaluate(() => `${document.activeElement.localName}#${document.activeElement.id}`);
    check('settings: Tab reaches "Choose image" of the logo', await reach('#whitelabel-logo-choose'), await focus());
    await page.keyboard.press('Enter');
    await page.waitForSelector('.media-modal', { state: 'visible' });
    check('settings: the media library opens with the focus in it', await page.waitForFunction(() => document.querySelector('.media-modal')?.contains(document.activeElement), null, { timeout: 5000 }).then(() => true, () => false), await focus());
    await page.keyboard.press('Escape');
    await page.waitForSelector('.media-modal', { state: 'hidden' });
    check('settings: Escape closes it, and the focus is back on the button', await page.waitForFunction(() => document.activeElement?.id === 'whitelabel-logo-choose', null, { timeout: 5000 }).then(() => true, () => false), await focus());
    check('settings: the picture that is chosen has a name', (await page.locator('.whitelabel-media:has(#whitelabel-logo) img').getAttribute('alt')).trim() !== '');
    check('settings: Tab reaches "Remove" of the logo', await reach('#whitelabel-logo-remove'), await focus());
    await page.keyboard.press('Enter');
    check('settings: after "Remove" the focus is on "Choose image", not lost', await focus() === 'button#whitelabel-logo-choose' && await page.inputValue('#whitelabel-logo') === '', await focus());

    // A value that is refused: the message names the field as the form does, and the field says so itself.
    check('settings: Tab reaches the help address', await reach('#whitelabel-help_url', 'Shift+Tab'), await focus());
    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.type('http://insecure.example/');
    await enter('the help address');
    const refused = await page.evaluate(() => ({ notice: document.querySelector('.wrap .notice-error')?.textContent.trim() ?? '', invalid: [...document.querySelectorAll('.wrap [aria-invalid="true"]')].map(el => el.id) }));
    check('settings: a refused value is named as in the form, and marked there', refused.notice.includes('Help URL') && !refused.notice.includes('help_url') && refused.invalid.join() === 'whitelabel-help_url', refused);
    check('settings: Tab reaches "Save Changes"', await reach('#submit'), await focus());
    await enter('"Save Changes"');
    check('settings: saved with the keyboard', (await page.locator('.wrap').innerText()).includes('Settings saved'));
  } else {
    check('settings: Tab reaches the brand', await reach('#jform_params_brand'));
    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.type(brand);
    check('settings: Tab reaches the switch of the technical panels', await reach('[name="jform[params][hide_technical]"]'));
    const value = () => page.evaluate(() => document.querySelector('[name="jform[params][hide_technical]"]:checked')?.value);
    const was = await value();
    await page.keyboard.press(was === '1' ? 'ArrowLeft' : 'ArrowRight');
    const other = await value();
    await page.keyboard.press(was === '1' ? 'ArrowRight' : 'ArrowLeft');
    check('settings: the arrow keys turn it off and on', was === '1' && other === '0' && await value() === '1', [was, other]);
    check('settings: Shift+Tab reaches "Save"', await reach('.button-apply', 'Shift+Tab'));
    await enter('"Save"');
    check('settings: saved with the keyboard', /saved/i.test(await page.locator('#system-message-container').innerText()));
    await Promise.all([page.waitForNavigation(), page.locator('.button-cancel').click()]); // or the plugin stays checked out, and nobody else can open it
  }
  await context.close();
  return JSON.stringify([...results, ...[...notes].map(note => ({ note })), { seen }]);
}
