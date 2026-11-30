import api from "./client.js";

const clean = (params) =>
  Object.fromEntries(Object.entries(params).filter(([, v]) => v !== "" && v !== null && v !== undefined && v !== false));

/**
 * GET /api/evenements → { items }.
 * params: du, au (YYYY-MM-DD, calendar period), groupe (id | "public"), mes (true = only mine), limit
 */
export async function listEvenements(params = {}, { signal } = {}) {
  const { data } = await api.get("/evenements", { params: clean({ ...params, mes: params.mes ? 1 : "" }), signal });
  return data;
}

export async function getEvenement(id) {
  const { data } = await api.get(`/evenements/${id}`);
  return data;
}

/** fields: { titre, description, type, debut, fin (ISO with time zone), lieu, lienVisio, capacite, groupeId } */
export async function createEvenement(fields) {
  const { data } = await api.post("/evenements", fields);
  return data;
}

export async function updateEvenement(id, fields) {
  const { data } = await api.put(`/evenements/${id}`, fields);
  return data;
}

export async function deleteEvenement(id) {
  await api.delete(`/evenements/${id}`);
}

/** "Je participe" / "Je ne participe plus" → event detail (+ synchronisation: ajoute | non_connecte | erreur) */
export async function setParticipation(id, participe) {
  const { data } = participe ? await api.post(`/evenements/${id}/participation`) : await api.delete(`/evenements/${id}/participation`);
  return data;
}

/** Retry adding one event to my Google Agenda. */
export async function syncEvenementToGoogle(id) {
  const { data } = await api.post(`/evenements/${id}/google`);
  return data;
}

// --- Google Agenda connection -------------------------------------------

/** → { configure, connecte, email, connecteLe } */
export async function getGoogleStatus() {
  const { data } = await api.get("/google");
  return data;
}

/** Asks the API for the Google consent URL, then leaves the app for Google (it comes back to /evenements?google=…). */
export async function connectGoogle() {
  const { data } = await api.post("/google/connexion", null, { withCredentials: true });
  window.location.assign(data.url);
}

export async function disconnectGoogle() {
  await api.delete("/google");
}
