/**
 * Temporary Cloudflare addresses (deploy/lien-temporaire.ps1) accept the real-time connection but
 * never deliver anything on it: there, new messages and notifications are asked for regularly.
 */
export const POLL_MS = window.location.hostname.endsWith(".trycloudflare.com") ? 6000 : 0;
