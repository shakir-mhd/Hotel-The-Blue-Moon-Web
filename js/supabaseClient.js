/**
 * Hotel The Blue Moon - Supabase Client & Security Utilities
 * Pure Vanilla JavaScript (ES6) — Zero build tools or frameworks required.
 */

const SUPABASE_URL = 'https://uwdvkmromrgxftjtfqqs.supabase.co';
const SUPABASE_ANON_KEY = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6InV3ZHZrbXJvbXJneGZ0anRmcXFzIiwicm9sZSI6ImFub24iLCJpYXQiOjE3OTQ0NTA0NDgsImV4cCI6MjExMDAyNjQ0OH0.2uK2MWFt9Iukw6D_qcdnMa599FHTmILf9Z2YkR7rCCk';

let supabaseClient = null;

if (window.supabase && typeof window.supabase.createClient === 'function') {
  supabaseClient = window.supabase.createClient(SUPABASE_URL, SUPABASE_ANON_KEY);
} else {
  console.warn('Supabase SDK not found on window. Ensure the Supabase CDN script is loaded.');
}

/**
 * Escapes untrusted text before inserting into HTML templates (XSS defense).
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

export { supabaseClient };
