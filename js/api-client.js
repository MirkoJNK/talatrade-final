// Browser access tokens stay in memory. They are also bound to the PHP session.
window.TalaTradeAPI = (() => {
  let token = null;
  async function read(response) {
    let body;
    try { body = await response.json(); }
    catch { throw new Error('The API did not return JSON. Check Apache configuration.'); }
    if (!response.ok) {
      const error = new Error(body.error?.message || 'API request failed.');
      error.status = response.status;
      throw error;
    }
    return body;
  }
  async function exchange(csrf) {
    const response = await fetch('api/v1/auth/session', {
      method: 'POST', credentials: 'same-origin', cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ form_token: csrf })
    });
    token = (await read(response)).access_token;
  }
  async function request(path, csrf, options = {}, retry = true) {
    if (!token) await exchange(csrf);
    const response = await fetch('api/v1/' + path, {
      ...options, credentials: 'same-origin', cache: 'no-store',
      headers: { ...(options.headers || {}), Authorization: 'Bearer ' + token }
    });
    // Retry only an authentication rejection, before any business operation ran.
    if (response.status === 401 && retry) {
      token = null;
      return request(path, csrf, options, false);
    }
    return read(response);
  }
  return { request };
})();
