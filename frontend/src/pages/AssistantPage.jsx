import { useEffect, useRef, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { CloseIcon, SparklesIcon } from "../components/Icons.jsx";
import { askAssistant, getAssistant } from "../api/assistant.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import "./AssistantPage.css";

const QUESTION_MAX = 1000;
const REFRESH_MS = 5000;

const isPending = (d) => d.statut === "en_attente" || d.statut === "en_cours";
const PROBLEMS = {
  illisible: "texte illisible (document scanné ou protégé)",
  erreur: "la lecture a échoué",
  non_supporte: "format non pris en charge (PDF, DOCX et PPTX seulement)",
};

/**
 * /assistant — questions to the AI: documents of my groups first, general knowledge otherwise.
 * ?groupe=7 or ?ressource=12 limits the search. Each question is independent (no memory).
 */
export default function AssistantPage() {
  const { myGroups } = useCurrentUser();
  const [params, setParams] = useSearchParams();
  const groupe = params.get("groupe") ?? "";
  const ressource = params.get("ressource") ?? "";

  const [state, setState] = useState(null);
  const [stateError, setStateError] = useState("");
  const [question, setQuestion] = useState("");
  const [exchanges, setExchanges] = useState([]); // { id, question, reponse?, sources?, error? }
  const [asking, setAsking] = useState(false);
  const nextId = useRef(1);
  const endRef = useRef(null);

  useEffect(() => {
    document.title = "StudyConnect – Assistant IA";
  }, []);

  // Documents and their status, asked again while some are still being read.
  useEffect(() => {
    const controller = new AbortController();
    let timer;
    const load = () =>
      getAssistant(groupe, { signal: controller.signal })
        .then((data) => {
          setState(data);
          setStateError("");
          if (data.documents.some(isPending)) timer = setTimeout(load, REFRESH_MS);
        })
        .catch((err) => {
          if (err?.code !== "ERR_CANCELED") setStateError(parseApiError(err).message);
        });
    load();
    return () => {
      controller.abort();
      clearTimeout(timer);
    };
  }, [groupe]);

  useEffect(() => {
    if (exchanges.length > 0) endRef.current?.scrollIntoView({ behavior: "smooth", block: "nearest" });
  }, [exchanges]);

  const documents = state?.documents ?? [];
  const target = ressource ? documents.find((d) => String(d.id) === ressource) : null;
  const scope = ressource ? documents.filter((d) => String(d.id) === ressource) : documents;
  const ready = scope.filter((d) => d.statut === "pret").length;
  const pending = scope.filter(isPending).length;
  const problems = scope.filter((d) => PROBLEMS[d.statut]);
  const tooLong = question.length > QUESTION_MAX;

  const send = async (e) => {
    e?.preventDefault();
    const text = question.trim();
    if (!text || tooLong || asking || !state?.disponible) return;
    const id = nextId.current++;
    const update = (changes) => setExchanges((list) => list.map((x) => (x.id === id ? { ...x, ...changes } : x)));
    setExchanges((list) => [...list, { id, question: text }]);
    setQuestion("");
    setAsking(true);
    try {
      update(await askAssistant(text, { groupe, ressource }));
    } catch (err) {
      update({ error: parseApiError(err).message });
      setQuestion((current) => current || text); // ready to try again
    } finally {
      setAsking(false);
    }
  };

  return (
    <div className="assist">
      <header className="assist__head">
        <h1>Assistant IA</h1>
        <p>L’assistant cherche d’abord dans les documents de vos groupes et cite ses sources. Sinon, il répond avec ses connaissances générales.</p>
      </header>

      <section className="assist__scope" aria-label="Où chercher">
        {ressource ? (
          <span className="assist__chip">
            {target ? target.titre : "Un document"}
            <button type="button" onClick={() => setParams({}, { replace: true })} aria-label="Chercher dans tous mes documents">
              <CloseIcon width={12} height={12} />
            </button>
          </span>
        ) : (
          <select
            className="form-select assist__select"
            value={groupe}
            onChange={(e) => setParams(e.target.value ? { groupe: e.target.value } : {}, { replace: true })}
            aria-label="Groupe"
          >
            <option value="">Tous mes groupes</option>
            {myGroups.map((g) => (
              <option key={g.id} value={g.id}>
                {g.nom}
              </option>
            ))}
          </select>
        )}
        {state?.disponible && (
          <p className="assist__status" role="status">
            {ready} document{ready > 1 ? "s" : ""} prêt{ready > 1 ? "s" : ""}
            {pending > 0 && (
              <>
                {" · "}
                <span className="spinner-border spinner-border-sm" aria-hidden="true" /> {pending} en cours de lecture
              </>
            )}
          </p>
        )}
      </section>

      {stateError && <div className="alert alert-danger">{stateError}</div>}
      {state && !state.disponible && (
        <div className="alert alert-warning">L’assistant n’est pas disponible pour le moment. Vos ressources restent accessibles normalement.</div>
      )}
      {problems.length > 0 && (
        <details className="assist__problems">
          <summary>
            {problems.length} document{problems.length > 1 ? "s" : ""} que l’assistant ne peut pas lire
          </summary>
          <ul>
            {problems.map((d) => (
              <li key={d.id}>
                <Link to={`/ressources/${d.id}`}>{d.titre}</Link> : {PROBLEMS[d.statut]}
              </li>
            ))}
          </ul>
        </details>
      )}

      <section className="assist__card">
        <div className="assist__thread" aria-live="polite">
          {exchanges.length === 0 && (
            <div className="assist__empty">
              <span aria-hidden="true">
                <SparklesIcon width={22} height={22} />
              </span>
              <strong>Que voulez-vous savoir ?</strong>
              <p>
                {state?.disponible && scope.length === 0 ? (
                  <Link to="/ressources">Partagez un cours pour que l’assistant s’appuie dessus.</Link>
                ) : (
                  "Exemple : « Quelle est la différence entre PUT et PATCH ? »"
                )}
              </p>
            </div>
          )}
          {exchanges.map((x) => (
            <article key={x.id} className="assist__exchange">
              <p className="assist__question">{x.question}</p>
              {x.error && <p className="assist__error">{x.error}</p>}
              {!x.error && x.reponse === undefined && (
                <p className="assist__waiting">
                  <span className="spinner-border spinner-border-sm" aria-hidden="true" /> L’assistant réfléchit…
                </p>
              )}
              {x.reponse !== undefined && (
                <div className="assist__answer">
                  {/* Plain text, never HTML */}
                  <p>{x.reponse}</p>
                  {x.sources.length === 0 && <small className="assist__general">Réponse sans source : elle ne vient pas de vos documents.</small>}
                  {x.sources.length > 0 && (
                    <ul className="assist__sources" aria-label="Sources">
                      {x.sources.map((s) => (
                        <li key={s.numero}>
                          <Link to={`/ressources/${s.ressource.id}`}>
                            [{s.numero}] {s.ressource.titre}
                            {s.page && `, p. ${s.page}`}
                          </Link>
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              )}
            </article>
          ))}
          <div ref={endRef} />
        </div>

        <form className="assist__form" onSubmit={send}>
          <textarea
            rows={2}
            placeholder="Votre question…"
            value={question}
            onChange={(e) => setQuestion(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter" && !e.shiftKey && !e.nativeEvent.isComposing) send(e);
            }}
            aria-label="Votre question"
          />
          <div className="assist__formbar">
            <small className={tooLong ? "is-over" : ""}>
              {tooLong ? `${question.length}/${QUESTION_MAX}` : "Chaque question est indépendante. Vérifiez les réponses importantes."}
            </small>
            <button type="submit" className="btn assist__send" disabled={asking || !question.trim() || tooLong || !state?.disponible}>
              Demander
            </button>
          </div>
        </form>
      </section>
    </div>
  );
}
