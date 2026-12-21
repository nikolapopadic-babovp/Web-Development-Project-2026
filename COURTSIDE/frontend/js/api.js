'use strict';
// Expose one client while keeping URL and session helpers private inside the closure.
window.CourtApi = (() => {
  // Resolve relative to this script so the nested XAMPP directory is preserved.
  const root = new URL('../../backend/api/', document.currentScript.src);
  // Read the current tab's session at request time, including after login.
  const token = () => sessionStorage.getItem('courtside.jwt');
  // Clearing browser storage ends this tab's session. A previously copied token lasts until expiry.
  const logout = () => sessionStorage.removeItem('courtside.jwt');

  // Centralize JSON, authorization and error handling for all backend requests.
  async function request(path, method = 'GET', body) {
    const url = new URL(path, root);
    // Reject destinations outside the API root before adding credentials.
    if (!url.href.startsWith(root.href)) throw new Error('Invalid API destination.');
    const jwt = token();
    const headers = { Accept: 'application/json' };
    // Send the token on public API calls too so request logs can identify the signed-in actor.
    if (jwt) headers.Authorization = 'Bearer ' + jwt;
    if (body) headers['Content-Type'] = 'application/json';
    // HTTP failures still resolve fetch. Inspect status separately from network exceptions.
    const response = await fetch(url, {
      method, headers, body: JSON.stringify(body), cache: 'no-store', redirect: 'error'
    });
    // A late failure from an old token must not log out a more recent session.
    if (response.status === 401 && jwt && token() === jwt) {
      logout();
      location.hash = '/login';
      window.dispatchEvent(new Event('sessionExpired'));
    }
    // An HTML error page often means Apache did not route the URL to Flight.
    const kind = response.headers?.get?.('content-type') || '';
    if (kind && !kind.toLowerCase().includes('application/json')) {
      throw new Error('Received ' + kind + ' instead of JSON (HTTP ' + response.status + ') from ' + url.pathname);
    }
    const result = await response.json().catch(() => null);
    // Show a permission error while preserving the valid login.
    if (response.status === 403) throw new Error(result?.message || 'Permission denied.');
    if (!result) throw new Error('Received invalid JSON from ' + url.pathname + ' (HTTP ' + response.status + '). Check Apache rewriting.');
    if (!response.ok) throw new Error(result.message || 'Request failed.');
    return result.data;
  }

  // Read pages of 100 until a short page signals the end of the collection.
  async function all(entity) {
    const rows = [];
    for (;;) {
      const page = await request(entity + '?limit=100&offset=' + rows.length);
      rows.push(...page);
      if (page.length < 100) return rows;
    }
  }

  // Store the token only after successful verification by the server.
  async function login(credentials) {
    const result = await request('auth/login', 'POST', credentials);
    sessionStorage.setItem('courtside.jwt', result.token);
    return result.user;
  }
  return { request, all, login, logout, token };
})();
