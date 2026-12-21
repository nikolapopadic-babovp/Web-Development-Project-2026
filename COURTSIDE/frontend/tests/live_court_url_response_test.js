/* No HTTP, PHP config or credentials accessed: frontend regression tests. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const script = fs.readFileSync(__dirname + '/../js/maplark.js', 'utf8');

// Run the production handler with a simulated DOM and transport, including a signed-in tab.
async function scenario(response, expectedUrl, messageContains, session = null) {
  let handler;
  let capturedUrl, authorization;
  const elements = {
    liveCourtResults: { replaceChildren() {} },
    liveCourtStatus: { textContent: '' },
    liveCourtSubmit: { disabled: false },
    liveCourtCity: { value: 'sarajevo' },
    liveCourtRadius: { value: '5000' },
    liveCourtName: { value: '' },
    liveCourtArea: { value: 'Grbavica' }
  };
  const form = { id: 'liveCourtForm', isConnected: true };
  const document = {
    // Deliberately wrong baseURI: script-path resolution must still work.
    baseURI: 'http://localhost/Courtside/COURTSIDE/frontend',
    currentScript: { src: 'http://localhost/Courtside/COURTSIDE/frontend/js/maplark.js?v=m3' },
    addEventListener(eventName, cb) { if (eventName === 'submit') handler = cb; },
    getElementById(id) { return elements[id] || null; }
  };
  const sandbox = {
    document, window: {}, URL, URLSearchParams,
    fetch: async (url, options) => { authorization = options.headers.Authorization; capturedUrl = url.href; return response; }
  };
  sandbox.sessionStorage = { getItem: () => session };
  document.currentScript ||= {src: new URL('js/api.js',document.baseURI).href};
  vm.runInNewContext(fs.readFileSync(__dirname + '/../js/api.js','utf8'),sandbox);
  vm.runInNewContext(script, sandbox, { filename: 'maplark.js' });
  await handler({target: form, preventDefault() {} });
  assert.equal(authorization, session ? "Bearer " + session : undefined, "Discovery must use the current session");
  assert.equal(new URL(capturedUrl).pathname, expectedUrl);
  assert.equal(new URL(capturedUrl).searchParams.get('area'), 'Grbavica');
  assert.equal(elements.liveCourtSubmit.disabled, false);
  assert(elements.liveCourtStatus.textContent.includes(messageContains), elements.liveCourtStatus.textContent);
}

(async () => {
  const expectedUrl = '/Courtside/COURTSIDE/backend/api/external/sports-halls';
  await scenario({ ok: true, status: 200, headers: {get:()=> 'application/json'}, json: async () => ({data:{halls:[],provider:'Photon',search_area:'Grbavica'}}) }, expectedUrl, 'No mapped', 'offline-fixture');
  await scenario({ ok: false, status: 404, headers: {get:()=> 'text/html'}, json: async () => {throw new SyntaxError('Unexpected token <')} }, expectedUrl, 'instead of JSON');
  await scenario({ ok: true, status: 200, headers: {get:()=> 'application/json'}, json: async () => {throw new SyntaxError('bad JSON')} }, expectedUrl, 'invalid JSON');
  console.log('PASS: session header, API path from script, 200 JSON, HTML error and invalid JSON handling');
})().catch(err=> { console.error(err); process.exitCode=1; });
