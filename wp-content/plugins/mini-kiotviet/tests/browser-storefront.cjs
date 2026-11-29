// Guest-browser checkout and responsive QA. Creates and removes only its own fixture.
const {spawn, execFileSync} = require('node:child_process');
const fs = require('node:fs'); const os = require('node:os'); const path = require('node:path'); const assert = require('node:assert/strict');
const site = process.env.MKV_TEST_SITE || 'http://localhost/mini-kiotviet-project';
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'mkv-browser-test-'));
const fixtureScript = path.join(__dirname, 'storefront-fixture.php');
const php = 'C:/xampp/php/php.exe';
const fixture = JSON.parse(execFileSync(php, [fixtureScript, '--seed'], {encoding:'utf8', windowsHide:true}));
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
let browser, socket, session, next = 0;
const pending = new Map();
function send(method, params = {}, target = session) {
  const id = ++next;
  return new Promise((resolve,reject) => {
    const timer = setTimeout(() => {pending.delete(id);reject(new Error('CDP timeout: '+method));},30000);
    pending.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params,...(target?{sessionId:target}:{})}));
  });
}
async function evaluate(expression) {const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error(r.exceptionDetails.exception?.description||r.exceptionDetails.text);return r.result.value;}
async function until(expression,label) {const end=Date.now()+45000;while(Date.now()<end){if(await evaluate(expression).catch(()=>false))return;await delay(150);}throw new Error('Timeout '+label+' '+await evaluate('document.body.innerText.slice(-700)'));}
async function navigate(url, selector) {await send('Page.navigate',{url});await until(`!!document.querySelector(${JSON.stringify(selector)})`,selector);}
async function fill(selector,value) {
  await evaluate(`document.querySelector(${JSON.stringify(selector)}).focus()`);
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'a',code:'KeyA',modifiers:2,windowsVirtualKeyCode:65});
  await send('Input.dispatchKeyEvent',{type:'keyUp',key:'a',code:'KeyA',modifiers:2,windowsVirtualKeyCode:65});
  await send('Input.insertText',{text:String(value)});
  await evaluate('document.activeElement.blur()');
}
async function screenshot(file) {const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.mkdirSync(path.dirname(file),{recursive:true});fs.writeFileSync(file,Buffer.from(shot.data,'base64'));}
async function noOverflow(label) {assert(await evaluate('document.documentElement.scrollWidth <= document.documentElement.clientWidth'),label+' horizontal overflow');console.log('PASS '+label+' fits viewport');}
(async()=>{
try{
  const address=await new Promise((resolve,reject)=>{
    browser=spawn(process.env.MKV_TEST_CHROME||'C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--disable-gpu','--no-first-run','--disable-background-networking','--disable-sync','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true});
    let output='';const timer=setTimeout(()=>reject(new Error('Chrome startup timeout')),20000);
    browser.stderr.on('data',chunk=>{output+=chunk;const match=output.match(/DevTools listening on (ws:\/\/[^\s]+)/);if(match){clearTimeout(timer);resolve(match[1]);}});browser.on('error',reject);
  });
  socket=new WebSocket(address);await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true});});
  socket.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.method==='Page.javascriptDialogOpening'){send('Page.handleJavaScriptDialog',{accept:true},m.sessionId).catch(()=>{});return;}const task=pending.get(m.id);if(!task)return;clearTimeout(task.timer);pending.delete(m.id);m.error?task.reject(new Error(m.error.message)):task.resolve(m.result);});
  const target=await send('Target.createTarget',{url:'about:blank'},null);session=(await send('Target.attachToTarget',{targetId:target.targetId,flatten:true},null)).sessionId;
  await send('Page.enable');await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});
  await navigate(site+'/', '.hero-copy');await noOverflow('Desktop homepage');
  await navigate(fixture.url,'.detail-buy');
  await fill('.detail-buy input[name="quantity"]','2');
  await evaluate('document.querySelector(".detail-buy button[type=submit]").click()');
  await until('location.pathname.includes("gio-hang") && !!document.querySelector(".cart-item")','Cart after add');
  assert.equal(await evaluate('document.querySelector(".header-cart b").textContent'),'2');console.log('PASS Guest can add a product');
  await fill('.cart-item input[type=number]','3');
  await evaluate('document.querySelector(".cart-actions button").click()');
  await until('document.querySelector(".header-cart b")?.textContent === "3"','Cart update');
  await noOverflow('Desktop cart');console.log('PASS Quantity update persists');
  await evaluate('document.querySelector(".order-summary a.button").click()');
  await until('!!document.getElementById("checkout-form")','Checkout');
  for(const [name,value] of Object.entries({name:fixture.token,phone:'0900000000',email:'fixture@example.invalid',address:'Địa chỉ thử nghiệm, không giao hàng',note:'Đơn kiểm thử trình duyệt'}))await fill('#checkout-form [name="'+name+'"]',value);
  const checkoutBody = await evaluate('Array.from(new FormData(document.getElementById("checkout-form")).entries())');
  await evaluate('const fake=document.createElement("input"); fake.type="hidden";fake.name="price";fake.value="1";document.getElementById("checkout-form").append(fake);');
  await noOverflow('Desktop checkout');
  await evaluate('document.querySelector("button[form=checkout-form]").click()');
  await until('!!document.querySelector(".receipt-card")','Receipt');
  const order=JSON.parse(execFileSync(php,[fixtureScript,'--inspect',fixture.token],{encoding:'utf8',windowsHide:true}));
  assert.equal(order.status,'pending');assert(Number(order.total)>=390000);assert.equal(await evaluate('document.querySelector(".header-cart b").textContent'),'0');
  console.log('PASS Guest checkout creates pending order at server price and clears cart');
  const receiptUrl=await evaluate('location.href');
  const retriedUrl = await evaluate('fetch('+JSON.stringify(site+'/wp-admin/admin-post.php')+',{method:"POST",body:new URLSearchParams('+JSON.stringify(checkoutBody)+'),credentials:"same-origin"}).then(r=>r.url)');
  assert.equal(new URL(retriedUrl).searchParams.get('order'),String(order.id));console.log('PASS Repeated checkout returns the same order');
  await navigate(receiptUrl.replace(/receipt=[^&]+/,'receipt=invalid'),'.success-page');
  assert.equal(await evaluate('!!document.querySelector(".receipt-card")'),false);console.log('PASS Invalid receipt token reveals no order information');
  await send('Emulation.setDeviceMetricsOverride',{width:375,height:812,deviceScaleFactor:1,mobile:true});
  await navigate(fixture.url,'.detail-buy');
  await evaluate('document.querySelector(".detail-buy button[type=submit]").click()');
  await until('location.pathname.includes("gio-hang") && !!document.querySelector(".cart-item")','Mobile cart');
  await noOverflow('Mobile populated cart');
  await evaluate('document.querySelector(".order-summary a.button").click()');
  await until('!!document.getElementById("checkout-form")','Mobile checkout');await noOverflow('Mobile checkout');
  execFileSync(php,[fixtureScript,'--cleanup',fixture.token],{windowsHide:true});
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});
  await navigate(site+'/', '.hero-copy');await delay(350);
  await screenshot(path.join(__dirname,'artifacts/storefront-desktop.png'));
  await send('Emulation.setDeviceMetricsOverride',{width:375,height:812,deviceScaleFactor:1,mobile:true});
  await navigate(site+'/', '.hero-copy');await noOverflow('Mobile homepage');
  await evaluate('document.querySelector(".menu-toggle").click()');assert.equal(await evaluate('document.querySelector(".menu-toggle").getAttribute("aria-expanded")'),'true');console.log('PASS Mobile navigation opens');
  await screenshot(path.join(__dirname,'artifacts/storefront-mobile.png'));
  await navigate(site+'/san-pham/', '.catalog-filters');await noOverflow('Mobile catalog');
  const productUrl=await evaluate('document.querySelector(".product-image")?.href');if(productUrl){await navigate(productUrl,'.product-detail');await noOverflow('Mobile product detail');}
  await navigate(site+'/gio-hang/', '.cart-empty');await noOverflow('Mobile empty cart');
  console.log('ALL BROWSER STOREFRONT CHECKS PASSED');
}finally{
  execFileSync(php,[fixtureScript,'--cleanup',fixture.token],{windowsHide:true});
  if(socket?.readyState===WebSocket.OPEN){await send('Browser.close',{},null).catch(()=>{});socket.close();}
  if(browser&&browser.exitCode===null)await new Promise(resolve=>{browser.once('exit',resolve);setTimeout(()=>{browser.kill();resolve();},5000).unref();});
  if(path.dirname(path.resolve(profile))!==path.resolve(os.tmpdir())||!path.basename(profile).startsWith('mkv-browser-test-'))throw new Error('Unsafe profile cleanup path');
  fs.rmSync(profile,{recursive:true,force:true,maxRetries:10,retryDelay:300});
}
})().catch(error=>{console.error(error.message);process.exitCode=1;});
