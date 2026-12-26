import api from "./client.js";

/** GET /api/assistant → { disponible, documents: [{ id, titre, statut }] } */
export async function getAssistant(groupe, { signal } = {}) {
  const { data } = await api.get("/assistant", { params: groupe ? { groupe } : {}, signal });
  return data;
}

/** POST /api/assistant/questions → { reponse, sources: [{ numero, ressource: { id, titre }, page }] } */
export async function askAssistant(question, { groupe, ressource } = {}) {
  const { data } = await api.post("/assistant/questions", {
    question,
    ...(groupe ? { groupe: Number(groupe) } : {}),
    ...(ressource ? { ressource: Number(ressource) } : {}),
  });
  return data;
}
