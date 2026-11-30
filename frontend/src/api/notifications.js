import api from "./client.js";

/** GET /api/notifications → { items, nonLues, total, page, pages }. params: page, limit, nonLues */
export async function listNotifications({ page = 1, limit = 20, nonLues = false } = {}) {
  const params = { page, limit };
  if (nonLues) params.nonLues = 1;
  const { data } = await api.get("/notifications", { params });
  return data;
}

/** → notification + { nonLues } */
export async function markNotificationRead(id) {
  const { data } = await api.post(`/notifications/${id}/lue`);
  return data;
}

export async function markAllNotificationsRead() {
  await api.post("/notifications/tout-lire");
}

export async function deleteNotification(id) {
  await api.delete(`/notifications/${id}`);
}

/** → { messages, groupes, evenements, ressources } (true = on) */
export async function getNotificationPreferences() {
  const { data } = await api.get("/notifications/preferences");
  return data;
}

export async function updateNotificationPreferences(changes) {
  const { data } = await api.put("/notifications/preferences", changes);
  return data;
}
