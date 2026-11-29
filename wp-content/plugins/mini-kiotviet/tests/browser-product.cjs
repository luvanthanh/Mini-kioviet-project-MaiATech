// Real Gutenberg regression: input fields -> editor metadata -> Publish -> reload.
// Supply MKV_TEST_USERNAME and MKV_TEST_PASSWORD in the environment.
const { spawn } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const assert = require('node:assert/strict');
const site = process.env.MKV_TEST_SITE || 'http://localhost/mini-kiotviet-project';
const chrome = process.env.MKV_TEST_CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'mkv-browser-test-'));
const marker = 'MKV-UI-TEST-' + Date.now();
let browser, socket, session, productId;
let nextId = 0;
const pending = new Map();
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
function send(method, params = {}, target = session) {
  const id = ++nextId;
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => { pending.delete(id); reject(new Error('CDP timeout: ' + method)); }, 30000);
    pending.set(id, { resolve, reject, timer });
    socket.send(JSON.stringify({ id, method, params, ...(target ? { sessionId: target } : {}) }));
  });
}
async function evaluate(expression) {
  const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
  return result.result.value;
}
async function until(expression, label) {
  const deadline = Date.now() + 60000;
  while (Date.now() < deadline) {
    if (await evaluate(expression).catch(() => false)) return;
    await delay(200);
  }
  const details = await evaluate('JSON.stringify({text:document.body.innerText.slice(-1800),plugins:window.wp?.plugins?.getPlugins().map(p=>p.name),fields:document.querySelectorAll("[id^=mkv-editor]").length})').catch(() => 'unavailable');
  throw new Error('Timed out: ' + label + ' ' + details);
}
async function input(id, value) {
  await evaluate(`document.getElementById(${JSON.stringify(id)}).focus()`);
  await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'a', code: 'KeyA', modifiers: 2, windowsVirtualKeyCode: 65 });
  await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'a', code: 'KeyA', modifiers: 2, windowsVirtualKeyCode: 65 });
  await send('Input.insertText', { text: value });
  await evaluate('document.activeElement.blur()');
}
(async () => {
  try {
    assert(process.env.MKV_TEST_USERNAME && process.env.MKV_TEST_PASSWORD, 'Test login is required');
    const listening = new Promise((resolve, reject) => {
      browser = spawn(chrome, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--disable-background-networking', '--disable-sync', '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true });
      let output = '';
      browser.stderr.on('data', chunk => { output += chunk; const match = output.match(/DevTools listening on (ws:\/\/[^\s]+)/); if (match) resolve(match[1]); });
      browser.on('error', reject);
      browser.on('exit', code => reject(new Error('Chrome exited: ' + code)));
    });
    const address = await Promise.race([listening, delay(20000).then(() => { throw new Error('Chrome startup timed out'); })]);
    socket = new WebSocket(address);
    await new Promise((resolve, reject) => { socket.addEventListener('open', resolve, { once: true }); socket.addEventListener('error', reject, { once: true }); });
    socket.addEventListener('message', event => {
      const message = JSON.parse(event.data);
      if (message.method === 'Page.javascriptDialogOpening') {
        send('Page.handleJavaScriptDialog', { accept: true }, message.sessionId).catch(() => {});
        return;
      }
      const task = pending.get(message.id);
      if (!task) return;
      clearTimeout(task.timer); pending.delete(message.id);
      if (message.error) task.reject(new Error(message.error.message)); else task.resolve(message.result);
    });
    const target = await send('Target.createTarget', { url: 'about:blank' }, null);
    session = (await send('Target.attachToTarget', { targetId: target.targetId, flatten: true }, null)).sessionId;
    await send('Page.enable');
    await send('Page.navigate', { url: site + '/wp-login.php' });
    await until('!!document.getElementById("user_login")', 'Login form');
    await evaluate(`document.getElementById('user_login').value=${JSON.stringify(process.env.MKV_TEST_USERNAME)}; document.getElementById('user_pass').value=${JSON.stringify(process.env.MKV_TEST_PASSWORD)}; document.getElementById('loginform').submit();`);
    await until('location.href.includes("wp-admin") && !document.getElementById("loginform")', 'Authenticated dashboard');
    console.log('PASS Real browser login');
    await send('Page.navigate', { url: site + '/wp-admin/post-new.php?post_type=mkv_product' });
    await until('!!window.wp?.data?.select("core/editor")?.getCurrentPostId()', 'Gutenberg ready');
    productId = await evaluate('wp.data.select("core/editor").getCurrentPostId()');
    await evaluate(`wp.data.dispatch('core/editor').editPost({title:${JSON.stringify(marker)}})`);
    await evaluate('document.querySelector(\'.components-modal__header button[aria-label="Close"]\')?.click(); wp.data.dispatch("core/edit-post").openGeneralSidebar("edit-post/document"); if (!wp.data.select("core/editor").isEditorPanelOpened("mkv-product-details/mkv-product-details")) wp.data.dispatch("core/editor").toggleEditorPanelOpened("mkv-product-details/mkv-product-details");');
    await until('!!document.getElementById("mkv-editor-sku")', 'Native product fields');
    assert.equal(await evaluate('!!document.getElementById("mkv_product_details")'), false, 'Legacy metabox must not submit separately');
    await input('mkv-editor-sku', marker);
    await input('mkv-editor-cost_price', '320000');
    await input('mkv-editor-sale_price', '330000');
    assert.equal(await evaluate('wp.data.select("core/editor").getEditedPostAttribute("meta")._mkv_sku'), marker);
    console.log('PASS Product inputs update Gutenberg metadata before saving');
    await evaluate('wp.data.dispatch("core/editor").editPost({status:"publish"}); wp.data.dispatch("core/editor").savePost();');
    await until('!wp.data.select("core/editor").isSavingPost()', 'Publish finished');
    const saved = await evaluate(`wp.apiFetch({path:'/wp/v2/mkv_product/${productId}?context=edit'})`);
    assert.equal(saved.status, 'publish');
    assert.equal(saved.meta._mkv_sku, marker);
    assert.equal(saved.meta._mkv_cost_price, '320000');
    assert.equal(saved.meta._mkv_sale_price, '330000');
    assert.equal(saved.meta._mkv_min_stock, '0');
    assert.match(saved.meta._mkv_barcode, /^893\d+$/);
    console.log('PASS Gutenberg publishes SKU/prices/zero threshold and generated barcode');
    await send('Page.navigate', { url: site + '/wp-admin/post.php?post=' + productId + '&action=edit' });
    await until('!!window.wp?.data?.select("core/editor")?.getCurrentPostId()', 'Reloaded editor ready');
    await evaluate('wp.data.dispatch("core/edit-post").openGeneralSidebar("edit-post/document"); if (!wp.data.select("core/editor").isEditorPanelOpened("mkv-product-details/mkv-product-details")) wp.data.dispatch("core/editor").toggleEditorPanelOpened("mkv-product-details/mkv-product-details");');
    await until('!!document.getElementById("mkv-editor-sku")', 'Reloaded product panel');
    assert.equal(await evaluate('document.getElementById("mkv-editor-sku").value'), marker);
    await input('mkv-editor-sale_price', '350000');
    await evaluate('wp.data.dispatch("core/editor").savePost();');
    await until('!wp.data.select("core/editor").isSavingPost()', 'Update finished');
    assert.equal((await evaluate(`wp.apiFetch({path:'/wp/v2/mkv_product/${productId}?context=edit'})`)).meta._mkv_sale_price, '350000');
    console.log('PASS Reload preserves fields and subsequent edit saves successfully');
    await input('mkv-editor-sale_price', '-1');
    await evaluate('wp.data.dispatch("core/editor").savePost();');
    await until('!wp.data.select("core/editor").isSavingPost()', 'Invalid save finished');
    assert.equal((await evaluate(`wp.apiFetch({path:'/wp/v2/mkv_product/${productId}?context=edit'})`)).meta._mkv_sale_price, '350000');
    console.log('PASS Invalid price is still rejected without overwriting saved product');
  } finally {
    if (productId && socket?.readyState === WebSocket.OPEN) {
      await evaluate(`wp.apiFetch({path:'/wp/v2/mkv_product/${productId}?force=true',method:'DELETE'})`);
      console.log('Browser test product removed');
    }
    if (socket?.readyState === WebSocket.OPEN) { await send('Browser.close', {}, null).catch(() => {}); socket.close(); }
    if (browser && browser.exitCode === null) await new Promise(resolve => { browser.once('exit', resolve); setTimeout(() => { browser.kill(); resolve(); }, 5000).unref(); });
    // Only remove the unique temporary profile created by this test.
    if (path.dirname(path.resolve(profile)) !== path.resolve(os.tmpdir()) || !path.basename(profile).startsWith('mkv-browser-test-')) throw new Error('Unsafe cleanup path');
    fs.rmSync(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 300 });
  }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
