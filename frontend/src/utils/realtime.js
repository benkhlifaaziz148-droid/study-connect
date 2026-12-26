/**
 * Temporary Cloudflare addresses (deploy/lien-temporaire.ps1) accept the real-time connection but
 * never deliver anything on it.
 */
const LIVE_BLOCKED = window.location.hostname.endsWith(".trycloudflare.com");

/**
 * Safety net of the real-time connection: calls load() regularly while the connection does not
 * work (isLive() false), and as soon as the page is visible again. Returns the function that stops it.
 */
export function pollWhenNotLive(load, isLive, everyMs) {
  const timer = setInterval(() => {
    if (!document.hidden && (LIVE_BLOCKED || !isLive())) load();
  }, everyMs);
  const onVisible = () => {
    if (!document.hidden) load();
  };
  document.addEventListener("visibilitychange", onVisible);
  window.addEventListener("focus", onVisible);
  return () => {
    clearInterval(timer);
    document.removeEventListener("visibilitychange", onVisible);
    window.removeEventListener("focus", onVisible);
  };
}
