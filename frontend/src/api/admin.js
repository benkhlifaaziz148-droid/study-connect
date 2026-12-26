import api from "./client.js";

const clean = (params) => Object.fromEntries(Object.entries(params).filter(([, v]) => v !== "" && v !== null && v !== undefined));

/** Administration API (ROLE_ADMIN only). Lists → { items, total, page, pages }. */
export const adminApi = {
  stats: async () => (await api.get("/admin/stats")).data,

  // students
  students: async (params, opts) => (await api.get("/admin/etudiants", { params: clean(params), ...opts })).data,
  student: async (id) => (await api.get(`/admin/etudiants/${id}`)).data,
  suspend: async (id) => (await api.post(`/admin/etudiants/${id}/suspendre`)).data,
  reactivate: async (id) => (await api.post(`/admin/etudiants/${id}/reactiver`)).data,
  setAdmin: async (id, admin) => (await api.put(`/admin/etudiants/${id}/role`, { admin })).data,
  deleteStudent: async (id) => (await api.delete(`/admin/etudiants/${id}`)).data,

  // moderation
  groups: async (params, opts) => (await api.get("/admin/groupes", { params: clean(params), ...opts })).data,
  deleteGroup: (id) => api.delete(`/admin/groupes/${id}`),
  ressources: async (params, opts) => (await api.get("/admin/ressources", { params: clean(params), ...opts })).data,
  deleteRessource: (id) => api.delete(`/admin/ressources/${id}`),
  events: async (params, opts) => (await api.get("/admin/evenements", { params: clean(params), ...opts })).data,
  deleteEvent: (id) => api.delete(`/admin/evenements/${id}`),
  messages: async (params, opts) => (await api.get("/admin/messages", { params: clean(params), ...opts })).data,
  deleteMessage: (id) => api.delete(`/admin/messages/${id}`),
  comments: async (params, opts) => (await api.get("/admin/commentaires", { params: clean(params), ...opts })).data,
  deleteComment: (id) => api.delete(`/admin/commentaires/${id}`),

  announce: async (texte, lien) => (await api.post("/admin/annonces", { texte, lien })).data,
};
