import api from "./client.js";
import { saveToken } from "./session.js";

/**
 * seConnecter(): POST /api/login {email, password} → LexikJWT returns {token}.
 * The token is stored, then sent automatically by the Axios interceptor.
 */
export async function login(email, password, remember = true) {
  const { data } = await api.post("/login", { email, password });
  saveToken(data.token, remember);
  return data.token;
}

/** POST /api/forgot-password: Symfony Mailer sends a reset link (valid 1 hour) if the email exists. */
export async function forgotPassword(email) {
  const { data } = await api.post("/forgot-password", { email });
  return data;
}

/** POST /api/reset-password: set a new password with the token from the email link. */
export async function resetPassword(token, password) {
  const { data } = await api.post("/reset-password", { token, password });
  return data;
}

/** modifierProfil(): PUT /api/me → the updated full profile. */
export async function updateProfile(profile) {
  const { data } = await api.put("/me", profile);
  return data;
}

/** GET /api/etudiants/{id}: public profile of a member (no email). */
export async function fetchEtudiant(id) {
  const { data } = await api.get(`/etudiants/${id}`);
  return data;
}

/** GET /api/competences?q=: skill suggestions [{ nom, count }]. */
export async function fetchCompetenceSuggestions(q, { signal } = {}) {
  const { data } = await api.get("/competences", { params: { q, limit: 8 }, signal });
  return data;
}

/** GET /api/me: the logged-in student (read from the JWT). */
export async function fetchMe() {
  const { data } = await api.get("/me");
  return data;
}

/**
 * POST /api/register as multipart/form-data (fields + the required "photo" file).
 * Returns { token, etudiant }.
 */
export async function register(fields, photo) {
  const form = new FormData();
  for (const [key, value] of Object.entries(fields)) form.append(key, value);
  form.append("photo", photo, photo.name || "photo.jpg");
  const { data } = await api.post("/register", form);
  return data;
}

/** POST /api/me/photo (multipart, needs the JWT): replace the current photo. */
export async function uploadPhoto(file) {
  const form = new FormData();
  form.append("photo", file, file.name || "photo.jpg");
  const { data } = await api.post("/me/photo", form);
  return data;
}
