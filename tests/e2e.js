const { chromium } = require('playwright'), http = require('http');
// End-to-end test against a TEST install only: it wipes the database named below.
// Needs: the app served by Apache/PHP at BASE, a `mariadb` CLI with access, and Playwright.
const path = require('path'), sh = c => require('child_process').execSync(c);
const BASE = process.env.EPOS_URL || 'http://localhost:8088/', DB = process.env.EPOS_TEST_DB || 'epos';
const KEY = process.env.EPOS_SETUP_KEY || 'test-setup-key-123456', TMP = require('os').tmpdir();
const sql = q => sh(`mariadb ${DB} -e "${q}"`);
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) process.exitCode = 1; };
(async () => {
  const browser = await chromium.launch();
  sql('drop table if exists docs, counter, accounts, tokens, fails');
  const mk = async () => { // pretend TLS was terminated in front of Apache, so .htaccess does not redirect
    const ctx = await browser.newContext({ extraHTTPHeaders: { 'X-Forwarded-Proto': 'https' } });
    const p = await ctx.newPage(); p.errors = []; p.on('pageerror', e => p.errors.push(e.message)); p.on('dialog', d => d.accept()); return p; };
  const setup = await mk();
  for (const [email, role] of [['owner@toko.test', 'admin'], ['kasir@toko.test', 'cashier']]) {
    await setup.goto(BASE + 'setup.php');
    await setup.fill('[name=key]', KEY); await setup.fill('[name=email]', email); await setup.fill('[name=password]', 'rahasia123'); await setup.selectOption('[name=role]', role);
    await setup.click('button'); ok((await setup.textContent('body')).includes('tersimpan'), 'setup account ' + role);
  }
  const connect = async (p, email) => { await p.goto(BASE); await p.fill('#shEmail', email); await p.fill('#shPw', 'rahasia123'); await p.click('[data-act=shopIn]'); };
  const A = await mk(); await connect(A, 'owner@toko.test');
  await A.fill('#sStore', 'Toko Uji'); await A.fill('#sName', 'Bos'); await A.fill('#sPw', 'adminpass1'); await A.fill('#sPw2', 'adminpass1'); await A.check('#sSample'); await A.click('[data-act=createVault]');
  await A.waitForFunction(() => me && syncSt.dirty.length === 0 && live, null, { timeout: 20000 }); ok(true, 'device A created shop and uploaded');
  const login = async p => { await p.waitForSelector('[data-act=pick], #lpw'); if (!(await p.$('#lpw'))) await p.click('[data-act=pick]'); await p.fill('#lpw', 'adminpass1'); await p.click('[data-act=unlockPw]'); await p.waitForFunction(() => me && db); };
  const B = await mk(); await connect(B, 'owner@toko.test'); await login(B);
  ok(await B.evaluate(() => db.products.length === 12 && meta.store === 'Toko Uji'), 'device B received products and users');
  const sell = p => p.evaluate(() => { view = 'sell'; render(); addToCart(db.products.find(x => x.name === 'Latte').id); openCheckout(); finishSale(false); });
  const state = p => p.evaluate(() => ({ stock: db.products.find(x => x.name === 'Latte').stock, sales: db.sales.length }));
  await sell(A);
  await B.waitForFunction(() => db.sales.length === 1, null, { timeout: 20000 }); ok((await state(B)).stock === 99, 'sale on A appears on B by polling');
  await A.context().setOffline(true); await B.context().setOffline(true);
  await sell(A); await sell(B);
  await A.context().setOffline(false); await B.context().setOffline(false);
  for (const p of [A, B]) await p.waitForFunction(() => db.sales.length === 3 && syncSt.dirty.length === 0, null, { timeout: 30000 });
  ok((await state(A)).stock === 97 && (await state(B)).stock === 97, 'two offline sales add up: ' + JSON.stringify([await state(A), await state(B)]));
  // fresh shop: a cashier account must not be able to create it
  sql('create table docs_keep as select * from docs; delete from docs');
  const F = await mk(); await connect(F, 'kasir@toko.test'); await F.waitForTimeout(1500);
  ok(!(await F.$('[data-act=createVault]')) && (await F.textContent('#main')).includes('akun admin'), 'cashier account cannot set up an empty shop');
  sql('insert into docs select * from docs_keep; drop table docs_keep');
  // cashier tablet sells through the app
  await A.evaluate(async () => { const u = await makeUser('Kasir', 'cashier', '123456', dekRaw); meta.users.push(u); await saveMeta(); });
  await A.waitForFunction(() => syncSt.dirty.length === 0);
  const K = await mk(); await connect(K, 'kasir@toko.test'); await K.waitForSelector('[data-act=pick]'); await K.click('[data-act=pick]:has-text("Kasir")');
  for (const d of '123456') await K.click(`[data-act=key][data-k="${d}"]`);
  await K.waitForFunction(() => me && db); await sell(K);
  await A.waitForFunction(() => db.sales.length === 4, null, { timeout: 20000 });
  ok((await state(A)).stock === 96, 'cashier sale reaches the owner, stock reduced');
  // cashier account: server rules
  const C = await mk(); await C.goto(BASE);
  const r = await C.evaluate(async () => {
    setShopAuth(await api('login', { email: 'kasir@toko.test', password: 'rahasia123' }));
    const all = async () => { let since = 0, rows = [], x; do { x = await api('pull', { since }); rows.push(...x.rows); since = x.rev; } while (x.more); return rows; };
    let rows = await all(); const get = (s, i) => rows.find(x => x.store === s && (!i || x.id === i));
    const prod = get('products'), sale = get('sales'), vault = get('vault'), creds = rows.filter(x => x.store === 'creds').map(x => JSON.parse(x.data).role);
    const now = Date.now() + 1000, v = JSON.parse(vault.data);
    await api('push', { rows: [
      { ...prod, data: '{"hacked":1}', upd: now }, { ...sale, del: true, data: null, upd: now },
      { store: 'moves', id: 'plus', data: '{"d":50}', upd: now }, { store: 'moves', id: 'minus', data: '{"d":-1}', upd: now },
      { ...vault, data: JSON.stringify({ settings: { store: 'hacked' }, seq: v.seq + 7 }), upd: now }] });
    rows = await all();
    return { creds, prod: get('products', prod.id).data === prod.data, sale: get('sales', sale.id).data === sale.data, plus: !get('moves', 'plus'), minus: !!get('moves', 'minus'),
      seq: JSON.parse(get('vault').data).seq === v.seq + 7, settings: JSON.stringify(JSON.parse(get('vault').data).settings) === JSON.stringify(v.settings) };
  });
  ok(r.creds.every(x => x === 'cashier'), 'cashier cannot read admin verifiers');
  for (const k of ['prod', 'sale', 'plus', 'minus', 'seq', 'settings']) ok(r[k], 'cashier rule: ' + k);
  // server robustness
  const rob = await C.evaluate(async () => {
    setShopAuth(await api('login', { email: 'owner@toko.test', password: 'rahasia123' }));
    let broken = 'accepted'; try { await api('push', { rows: [{ store: 'log', id: 'broken', data: '{oops', upd: 1 }] }); } catch (e) { broken = e.message; }
    let since = 0, x; do { x = await api('pull', { since }); since = x.rev; } while (x.more);
    // 8 writers at once while a reader follows the cursor: nothing may be skipped
    const seen = new Set(); let done = false;
    const reader = (async () => { for (;;) { const finished = done; const y = await api('pull', { since }); since = y.rev; y.rows.forEach(r => r.id.startsWith('p-') && seen.add(r.id)); if (finished && !y.more) break; } })();
    await Promise.all([...Array(8)].map(async (_, w) => { for (let i = 0; i < 25; i++) await api('push', { rows: [{ store: 'log', id: `p-${w}-${i}`, data: '{}', upd: Date.now() }] }); }));
    done = true; await reader;
    // large rows (photos) are split over several answers
    const big = JSON.stringify({ img: 'x'.repeat(1500000) });
    for (let i = 0; i < 6; i++) await api('push', { rows: [{ store: 'log', id: 'big' + i, data: big, upd: Date.now() }] });
    let n = 0, pages = 0; do { x = await api('pull', { since }); since = x.rev; n += x.rows.length; pages++; } while (x.more);
    return { broken, seen: seen.size, n, pages };
  });
  ok(rob.broken !== 'accepted', 'invalid JSON is refused'); ok(rob.seen === 200, 'concurrent writers, no row missed: ' + rob.seen + '/200');
  ok(rob.n === 6 && rob.pages > 1, 'large rows arrive in pages');
  sql("delete from docs where id like 'p-%' or id like 'big%' or id = 'broken'");
  for (const f of ['config.php', 'config.php.bak', 'db.php', 'epos-backup.json', 'upload.zip', 'tests/e2e.js', '.git/HEAD']) {
    const r = await setup.request.get(BASE + f); ok(r.status() === 403, 'not downloadable: ' + f + ' (' + r.status() + ')');
  }
  const bad = await C.evaluate(async () => { const out = []; setShopAuth({ token: 'x' }); try { await api('pull', { since: 0 }); out.push('allowed'); } catch (e) { out.push(e.message); }
    for (let i = 0; i < 6; i++) try { await api('login', { email: 'owner@toko.test', password: 'salah' }); } catch (e) { out.push(e.message); } return out; });
  ok(bad[0].includes('berakhir'), 'bad token refused'); ok(bad.at(-1).includes('Terlalu banyak'), 'login throttled');
  // moving an existing shop: backup file -> empty database
  const [dl] = await Promise.all([A.waitForEvent('download'), A.evaluate(() => exportBackup())]); await dl.saveAs(path.join(TMP, 'epos-test-backup.json'));
  sql('delete from docs; delete from fails');
  const N = await mk(); await connect(N, 'owner@toko.test'); await N.waitForSelector('[data-act=restore]');
  const [fc] = await Promise.all([N.waitForEvent('filechooser'), N.click('[data-act=restore]')]); await fc.setFiles(path.join(TMP, 'epos-test-backup.json'));
  await N.waitForSelector('[data-act=pick], #lpw'); await login(N);
  await N.waitForFunction(() => syncSt.dirty.length === 0 && live, null, { timeout: 30000 });
  const M = await mk(); await connect(M, 'owner@toko.test'); await login(M);
  ok(await M.evaluate(() => db.products.length === 12 && db.sales.length === 4 && db.products.find(x => x.name === 'Latte').stock === 96), 'backup restored into an empty database reaches another device');
  await A.evaluate(() => shopOut()); await A.waitForSelector('#shEmail'); ok(true, 'disconnect returns to shop login');
  ok(![A, B, C].some(p => p.errors.length), 'no page errors ' + JSON.stringify([A.errors, B.errors, C.errors]));
  await browser.close();
})();
