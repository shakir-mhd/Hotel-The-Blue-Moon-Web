/**
 * Hotel The Blue Moon - Shared REST API & Security Helpers (Pure Vanilla ES6)
 * Connects Bootstrap + HTML/CSS/JS frontend to PHP + MySQL backend.
 */

let csrfToken = '';

export function setCsrfToken(token) {
  if (typeof token === 'string' && token.length > 0) {
    csrfToken = token;
  }
}

export function getCsrfToken() {
  return csrfToken;
}

/**
 * Escapes untrusted text for safe HTML interpolation (XSS defense).
 */
export function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/**
 * Standard JSON fetch wrapper using same-origin PHP sessions & CSRF header.
 */
export async function apiRequest(url, options = {}) {
  const method = (options.method || 'GET').toUpperCase();
  const headers = {
    'Accept': 'application/json',
    ...(options.headers || {}),
  };

  if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
  }
  if (method !== 'GET' && csrfToken) {
    headers['X-CSRF-Token'] = csrfToken;
  }

  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers,
    body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
  });

  let data = null;
  try {
    data = await response.json();
  } catch {
    data = { success: false, error: `Invalid server response (HTTP ${response.status})` };
  }

  if (data && typeof data.csrf_token === 'string') {
    csrfToken = data.csrf_token;
  }

  return { ok: response.ok, status: response.status, data };
}

/**
 * Returns today's date string (YYYY-MM-DD) in Sri Lanka Standard Time (UTC+5:30).
 */
export function getColomboTodayISO(offsetDays = 0) {
  const now = new Date();
  const utcMs = now.getTime() + now.getTimezoneOffset() * 60000;
  const colomboMs = utcMs + (5.5 * 3600000) + (offsetDays * 86400000);
  const d = new Date(colomboMs);
  const yyyy = d.getUTCFullYear();
  const mm = String(d.getUTCMonth() + 1).padStart(2, '0');
  const dd = String(d.getUTCDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}
