import api from "./client.js";

/**
 * GET /api/groupes/{id}/messages → { items (oldest → newest), hasMore, topic }
 * options: { avant: id } older page, { apres: id } messages missed while disconnected
 */
export async function listMessages(groupId, { avant, apres, limit = 30 } = {}) {
  const params = { limit };
  if (avant) params.avant = avant;
  if (apres) params.apres = apres;
  const { data } = await api.get(`/groupes/${groupId}/messages`, { params });
  return data;
}

/** GET /api/conversations → [{ groupe, dernierMessage | null }], most recent first. */
export async function listConversations() {
  const { data } = await api.get("/conversations");
  return data;
}

export async function sendMessage(groupId, contenu) {
  const { data } = await api.post(`/groupes/${groupId}/messages`, { contenu });
  return data;
}

/** "X est en train d'écrire…" (published to the other members, never saved). */
export async function sendTyping(groupId) {
  await api.post(`/groupes/${groupId}/ecrit`);
}

/**
 * Sets the "mercureAuthorization" cookie (topics of my groups only) and returns
 * { hubUrl, topics }. Must be called before opening the EventSource.
 */
export async function mercureAuth() {
  const { data } = await api.get("/mercure/auth");
  return data;
}
