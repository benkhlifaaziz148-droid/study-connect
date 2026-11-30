import api from "./client.js";

const clean = (params) =>
  Object.fromEntries(Object.entries(params).filter(([, v]) => v !== "" && v !== null && v !== undefined));

/** GET /api/ressources → { items, total, page, pages } across my groups. params: q, tag, type, groupe, page, limit */
export async function searchRessources(params = {}, { signal } = {}) {
  const { data } = await api.get("/ressources", { params: clean(params), signal });
  return data;
}

export async function getRessource(id) {
  const { data } = await api.get(`/ressources/${id}`);
  return data;
}

/**
 * POST /api/groupes/{id}/ressources (multipart). fields: { titre, description, type, url, tags[] }, file for DOCUMENT.
 * onProgress(percent) is called while the file uploads.
 */
export async function shareRessource(groupId, fields, file, onProgress) {
  const form = new FormData();
  form.append("titre", fields.titre);
  form.append("type", fields.type);
  if (fields.description) form.append("description", fields.description);
  if (fields.type === "LIEN") form.append("url", fields.url);
  for (const tag of fields.tags ?? []) form.append("tags[]", tag);
  if (fields.type === "DOCUMENT" && file) form.append("fichier", file, file.name);

  const { data } = await api.post(`/groupes/${groupId}/ressources`, form, {
    onUploadProgress: (e) => e.total && onProgress?.(Math.round((e.loaded / e.total) * 100)),
  });
  return data;
}

export async function deleteRessource(id) {
  await api.delete(`/ressources/${id}`);
}

/** like / unlike → { likes, aimeParMoi } */
export async function setLike(id, liked) {
  const { data } = liked ? await api.post(`/ressources/${id}/like`) : await api.delete(`/ressources/${id}/like`);
  return data;
}

export async function addComment(id, contenu) {
  const { data } = await api.post(`/ressources/${id}/commentaires`, { contenu });
  return data;
}

export async function deleteComment(id) {
  await api.delete(`/commentaires/${id}`);
}

/**
 * Downloads a document through the API (the JWT is required, so a plain <a href> cannot be used)
 * and saves it under its original name.
 */
export async function downloadRessource(ressource) {
  const { data } = await api.get(`/ressources/${ressource.id}/telecharger`, { responseType: "blob" });
  const url = URL.createObjectURL(data);
  const link = document.createElement("a");
  link.href = url;
  link.download = ressource.fichier?.nom ?? "document";
  document.body.appendChild(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
