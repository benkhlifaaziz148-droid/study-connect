/**
 * Where the JWT lives in the browser.
 * "Rester connecté" → localStorage (survives closing the browser),
 * otherwise sessionStorage (cleared when the tab is closed).
 */
export const TOKEN_KEY = "studyconnect_token";

export function getToken() {
  return localStorage.getItem(TOKEN_KEY) || sessionStorage.getItem(TOKEN_KEY);
}

export function saveToken(token, remember = true) {
  clearToken();
  (remember ? localStorage : sessionStorage).setItem(TOKEN_KEY, token);
}

/** seDeconnecter(): JWT is stateless, so logging out = forgetting the token. */
export function clearToken() {
  localStorage.removeItem(TOKEN_KEY);
  sessionStorage.removeItem(TOKEN_KEY);
}

/** True if a token exists and its "exp" date (in the JWT payload) is still in the future. */
export function isLoggedIn() {
  const token = getToken();
  if (!token) return false;
  try {
    const payload = JSON.parse(atob(token.split(".")[1].replace(/-/g, "+").replace(/_/g, "/")));
    return typeof payload.exp !== "number" || payload.exp * 1000 > Date.now();
  } catch {
    return false;
  }
}
