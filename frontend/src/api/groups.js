import api from "./client.js";

/** GET /api/groupes → { items, total, page, pages }. params: q, filiere, statut, mine, page, limit */
export async function listGroups(params = {}, { signal } = {}) {
  const clean = Object.fromEntries(Object.entries(params).filter(([, v]) => v !== "" && v !== null && v !== undefined && v !== false));
  const { data } = await api.get("/groupes", { params: clean, signal });
  return data;
}

/** GET /api/groupes/suggestions → open groups matching my skills/filière. */
export async function groupSuggestions(limit = 3) {
  const { data } = await api.get("/groupes/suggestions", { params: { limit } });
  return data;
}

export async function getGroup(id) {
  const { data } = await api.get(`/groupes/${id}`);
  return data;
}

/** body: { nom, description, filiere (null = toutes), quota, tags } */
export async function createGroup(body) {
  const { data } = await api.post("/groupes", body);
  return data;
}

export async function updateGroup(id, body) {
  const { data } = await api.put(`/groupes/${id}`, body);
  return data;
}

export async function deleteGroup(id) {
  await api.delete(`/groupes/${id}`);
}

export async function joinGroup(id) {
  const { data } = await api.post(`/groupes/${id}/rejoindre`);
  return data;
}

export async function leaveGroup(id) {
  const { data } = await api.post(`/groupes/${id}/quitter`);
  return data;
}

export async function removeMember(groupId, etudiantId) {
  const { data } = await api.delete(`/groupes/${groupId}/membres/${etudiantId}`);
  return data;
}

export async function transferAdmin(groupId, etudiantId) {
  const { data } = await api.post(`/groupes/${groupId}/membres/${etudiantId}/admin`);
  return data;
}
