import { useEffect, useMemo, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import EventItem from "../components/evenements/EventItem.jsx";
import EventFormModal from "../components/evenements/EventFormModal.jsx";
import GoogleCalendarCard from "../components/evenements/GoogleCalendarCard.jsx";
import { CalendarIcon, PlusIcon } from "../components/Icons.jsx";
import { listEvenements } from "../api/evenements.js";
import { parseApiError } from "../api/client.js";
import { useCurrentUser } from "../context/currentUser.js";
import { dayLabel, eventType, happensOn, monthGrid, sameDay, syncMessage, ymd } from "../utils/evenements.js";
import "./EvenementsPage.css";

const GOOGLE_RESULTS = {
  connecte: ["success", "Google Agenda est connecté : vos événements à venir y ont été ajoutés (calendrier « StudyConnect »)."],
  refuse: ["warning", "Connexion à Google Agenda annulée."],
  erreur: ["danger", "La connexion à Google Agenda a échoué (lien expiré, ou accès à l’agenda non autorisé). Réessayez."],
};
const WEEKDAYS = ["Lun", "Mar", "Mer", "Jeu", "Ven", "Sam", "Dim"];

/**
 * /evenements — upcoming events (list) or month calendar, filters in the URL:
 *   ?vue=calendrier&mois=2026-12  ?mes=1  ?groupe=7|public  ?google=connecte (back from Google)
 */
export default function EvenementsPage() {
  const { myGroups } = useCurrentUser();
  const [params, setParams] = useSearchParams();
  const vue = params.get("vue") === "calendrier" ? "calendrier" : "liste";
  const mes = params.get("mes") === "1";
  const groupe = params.get("groupe") ?? "";
  const mois = /^\d{4}-\d{2}$/.test(params.get("mois") ?? "") ? params.get("mois") : ymd(new Date()).slice(0, 7);
  const [year, month] = mois.split("-").map(Number);

  const [items, setItems] = useState(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState(null);
  const [creating, setCreating] = useState(null); // null | { day }
  const [selectedDay, setSelectedDay] = useState(null);
  const [reload, setReload] = useState(0);

  const grid = useMemo(() => monthGrid(year, month - 1), [year, month]);
  const currentGroup = myGroups.find((g) => String(g.id) === groupe);

  useEffect(() => {
    document.title = "StudyConnect – Événements";
  }, []);

  // Back from Google: show the result once, then clean the address.
  useEffect(() => {
    const result = GOOGLE_RESULTS[params.get("google")];
    if (result) {
      setNotice({ type: result[0], text: result[1] });
      update({ google: "" });
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  // Built from the browser's current address (React Router updates it in a transition).
  const update = (changes) => {
    const next = new URLSearchParams(window.location.search);
    for (const [k, v] of Object.entries(changes)) {
      if (v === "" || v === null || v === undefined || v === false) next.delete(k);
      else next.set(k, String(v));
    }
    setParams(next, { replace: true });
  };

  useEffect(() => {
    const controller = new AbortController();
    const query = { mes, groupe, ...(vue === "calendrier" ? { du: grid.du, au: grid.au, limit: 200 } : { limit: 100 }) };
    listEvenements(query, { signal: controller.signal })
      .then((d) => {
        setItems(d.items);
        setError("");
      })
      .catch((err) => {
        if (err?.code !== "ERR_CANCELED") setError(parseApiError(err).message);
      });
    return () => controller.abort();
  }, [vue, mes, groupe, grid, reload]);

  const replaceItem = (updated) => setItems((list) => list.map((i) => (i.id === updated.id ? { ...i, ...updated } : i)));
  const showNotice = (text) => setNotice({ type: "info", text });

  const moveMonth = (delta) => {
    const d = new Date(year, month - 1 + delta, 1);
    setSelectedDay(null);
    update({ mois: ymd(d).slice(0, 7) });
  };

  // List view: grouped by day.
  const byDay = useMemo(() => {
    const groups = [];
    for (const e of items ?? []) {
      const d = new Date(e.debut);
      const last = groups[groups.length - 1];
      if (last && sameDay(last.day, d)) last.items.push(e);
      else groups.push({ day: d, items: [e] });
    }
    return groups;
  }, [items]);

  const dayItems = selectedDay ? (items ?? []).filter((e) => happensOn(e, selectedDay)) : [];
  const today = new Date();

  return (
    <div className="evp">
      <header className="evp__head">
        <div>
          {currentGroup && (
            <Link to={`/groupes/${currentGroup.id}`} className="evp__back">
              ← {currentGroup.nom}
            </Link>
          )}
          <h1>Événements</h1>
          <p>Révisions, ateliers, soutenances : organisez-vous avec vos groupes.</p>
        </div>
        <button type="button" className="btn evp__create" onClick={() => setCreating({ day: null })}>
          <PlusIcon width={14} height={14} />
          Créer un événement
        </button>
      </header>

      {notice && (
        <div className={`alert alert-${notice.type} alert-dismissible`} role="status">
          {notice.text}
          <button type="button" className="btn-close" aria-label="Fermer" onClick={() => setNotice(null)} />
        </div>
      )}

      <GoogleCalendarCard onChange={() => setReload((n) => n + 1)} />

      <section className="evp__filters" aria-label="Filtres">
        <div className="btn-group evp__segment" role="group" aria-label="Affichage">
          {[
            ["liste", "Liste"],
            ["calendrier", "Calendrier"],
          ].map(([value, label]) => (
            <button key={value} type="button" className={`btn ${vue === value ? "is-active" : ""}`} aria-pressed={vue === value} onClick={() => update({ vue: value === "liste" ? "" : value })}>
              {label}
            </button>
          ))}
        </div>
        <div className="btn-group evp__segment" role="group" aria-label="Événements">
          <button type="button" className={`btn ${!mes ? "is-active" : ""}`} aria-pressed={!mes} onClick={() => update({ mes: "" })}>
            Tous
          </button>
          <button type="button" className={`btn ${mes ? "is-active" : ""}`} aria-pressed={mes} onClick={() => update({ mes: 1 })}>
            Mes inscriptions
          </button>
        </div>
        <select className="form-select evp__select" value={groupe} onChange={(e) => update({ groupe: e.target.value })} aria-label="Groupe">
          <option value="">Publics et mes groupes</option>
          <option value="public">Événements publics</option>
          {myGroups.map((g) => (
            <option key={g.id} value={g.id}>
              {g.nom}
            </option>
          ))}
        </select>
      </section>

      {error && <div className="alert alert-danger">{error}</div>}
      {items === null && !error && (
        <p className="text-secondary small" role="status">
          <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
          Chargement…
        </p>
      )}

      {items !== null && vue === "liste" && (
        <section className="evp__card">
          {byDay.length === 0 ? (
            <div className="evp__empty">
              <span aria-hidden="true">
                <CalendarIcon width={22} height={22} />
              </span>
              <strong>{mes ? "Vous n’êtes inscrit à aucun événement à venir" : "Aucun événement à venir"}</strong>
              <p>Proposez une séance de révision ou un atelier à votre groupe.</p>
              <button type="button" className="btn evp__create" onClick={() => setCreating({ day: null })}>
                Créer un événement
              </button>
            </div>
          ) : (
            byDay.map(({ day, items: list }) => (
              <div key={ymd(day)} className="evp__day">
                <h2>{sameDay(day, today) ? "Aujourd’hui" : dayLabel(day)}</h2>
                {list.map((e) => (
                  <EventItem key={e.id} evenement={e} onChange={replaceItem} onNotice={showNotice} />
                ))}
              </div>
            ))
          )}
        </section>
      )}

      {items !== null && vue === "calendrier" && (
        <section className="evp__card evcal">
          <div className="evcal__nav">
            <button type="button" className="btn evcal__arrow" onClick={() => moveMonth(-1)} aria-label="Mois précédent">
              ‹
            </button>
            <h2>{new Date(year, month - 1, 1).toLocaleDateString("fr-FR", { month: "long", year: "numeric" })}</h2>
            <button type="button" className="btn evcal__arrow" onClick={() => moveMonth(1)} aria-label="Mois suivant">
              ›
            </button>
            <button type="button" className="btn evcal__today" onClick={() => update({ mois: "" })}>
              Aujourd’hui
            </button>
          </div>

          <div className="evcal__grid" role="grid" aria-label="Calendrier du mois">
            {WEEKDAYS.map((d) => (
              <div key={d} className="evcal__wd" role="columnheader">
                {d}
              </div>
            ))}
            {grid.weeks.flat().map((day) => {
              const events = items.filter((e) => happensOn(e, day));
              const other = day.getMonth() !== month - 1;
              const selected = selectedDay && sameDay(day, selectedDay);
              return (
                <button
                  key={ymd(day)}
                  type="button"
                  role="gridcell"
                  className={`evcal__cell ${other ? "is-other" : ""} ${sameDay(day, today) ? "is-today" : ""} ${selected ? "is-selected" : ""}`}
                  onClick={() => setSelectedDay(day)}
                  aria-label={`${dayLabel(day)}, ${events.length} événement${events.length > 1 ? "s" : ""}`}
                >
                  <span className="evcal__num">{day.getDate()}</span>
                  {events.slice(0, 3).map((e) => {
                    const t = eventType(e.type);
                    return (
                      <span key={e.id} className={`evcal__ev ${e.participe ? "is-mine" : ""}`} style={{ "--c": t.color, "--bg": t.bg }}>
                        {e.titre}
                      </span>
                    );
                  })}
                  {events.length > 3 && <span className="evcal__more">+{events.length - 3}</span>}
                  {events.length > 0 && <span className="evcal__dot" style={{ background: eventType(events[0].type).color }} aria-hidden="true" />}
                </button>
              );
            })}
          </div>

          {selectedDay && (
            <div className="evcal__daylist">
              <div className="evcal__dayhead">
                <h3>{dayLabel(selectedDay)}</h3>
                {selectedDay >= new Date(today.getFullYear(), today.getMonth(), today.getDate()) && (
                  <button type="button" className="btn evcal__add" onClick={() => setCreating({ day: ymd(selectedDay) })}>
                    <PlusIcon width={12} height={12} /> Ajouter
                  </button>
                )}
              </div>
              {dayItems.length === 0 ? (
                <p className="evp__muted">Aucun événement ce jour-là.</p>
              ) : (
                dayItems.map((e) => <EventItem key={e.id} evenement={e} onChange={replaceItem} onNotice={showNotice} />)
              )}
            </div>
          )}
        </section>
      )}

      {creating && (
        <EventFormModal
          defaultGroupId={currentGroup ? currentGroup.id : ""}
          defaultDay={creating.day}
          onClose={() => setCreating(null)}
          onSaved={(created) => {
            setCreating(null);
            const sync = syncMessage(created.synchronisation);
            setNotice({ type: "success", text: `« ${created.titre} » a été créé.${sync ? ` ${sync}` : ""}` });
            setReload((n) => n + 1);
          }}
        />
      )}
    </div>
  );
}
