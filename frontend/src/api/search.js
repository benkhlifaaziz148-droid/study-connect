import api from "./client.js";

export const SEARCH_MIN_LENGTH = 2;

/** GET /api/recherche?q=&limit= → { q, groupes, ressources, etudiants, evenements, totaux } */
export async function globalSearch(q, { limit = 5, signal } = {}) {
  const { data } = await api.get("/recherche", { params: { q, limit }, signal });
  return data;
}

/** Flat list of results (for keyboard navigation), each with the page it opens. */
export function flattenResults(data) {
  if (!data) return [];
  return [
    ...data.groupes.map((g) => ({ section: "groupes", key: `g${g.id}`, to: `/groupes/${g.id}`, item: g })),
    ...data.ressources.map((r) => ({ section: "ressources", key: `r${r.id}`, to: `/ressources/${r.id}`, item: r })),
    ...data.etudiants.map((e) => ({ section: "etudiants", key: `e${e.id}`, to: `/etudiants/${e.id}`, item: e })),
    ...data.evenements.map((e) => ({ section: "evenements", key: `v${e.id}`, to: `/evenements/${e.id}`, item: e })),
  ];
}
