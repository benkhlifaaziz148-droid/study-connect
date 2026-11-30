import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { useCurrentUser } from "../context/currentUser.js";
import { groupSuggestions, joinGroup } from "../api/groups.js";
import { parseApiError } from "../api/client.js";
import { groupColor, groupFiliereLabel, longDate } from "../utils/labels.js";
import MemberDots from "../components/groups/MemberDots.jsx";
import RessourceItem from "../components/ressources/RessourceItem.jsx";
import ShareRessourceModal from "../components/ressources/ShareRessourceModal.jsx";
import { searchRessources } from "../api/ressources.js";
import { listEvenements } from "../api/evenements.js";
import EventItem from "../components/evenements/EventItem.jsx";
import { CalendarIcon, CheckIcon, PlusIcon, UploadIcon, UsersIcon } from "../components/Icons.jsx";
import "./DashboardPage.css";

/** Steps of a complete profile (Module 2). */
function profileSteps(user) {
  return [
    { done: Boolean(user.photo) && !user.photo.startsWith("/images/"), label: "Ajouter une photo de profil" },
    { done: Boolean(user.biographie), label: "Écrire une courte biographie" },
    { done: user.competences.length >= 3, label: "Indiquer au moins 3 compétences" },
  ];
}

/** Tableau de bord (design "04-tableau-de-bord"). */
export default function DashboardPage() {
  const navigate = useNavigate();
  const { user, myGroups, refreshMyGroups } = useCurrentUser();
  const [suggestions, setSuggestions] = useState(null);
  const [joining, setJoining] = useState(null);
  const [notice, setNotice] = useState(null);
  const [recent, setRecent] = useState(null);
  const [sharing, setSharing] = useState(false);
  const [shared, setShared] = useState("");
  const [events, setEvents] = useState(null);

  const steps = profileSteps(user);
  const done = steps.filter((s) => s.done).length;
  const percent = Math.round((done / steps.length) * 100);

  useEffect(() => {
    document.title = "StudyConnect – Tableau de bord";
    groupSuggestions(3)
      .then(setSuggestions)
      .catch(() => setSuggestions([]));
  }, []);

  // "Ressources récentes dans vos groupes" (3 latest), reloaded after sharing.
  useEffect(() => {
    searchRessources({ limit: 3 })
      .then((d) => setRecent(d.items))
      .catch(() => setRecent([]));
  }, [shared]);

  // "Prochains événements" (public + my groups, 3 soonest).
  useEffect(() => {
    listEvenements({ limit: 3 })
      .then((d) => setEvents(d.items))
      .catch(() => setEvents([]));
  }, []);

  const onJoin = async (group) => {
    setJoining(group.id);
    setNotice(null);
    try {
      await joinGroup(group.id);
      refreshMyGroups();
      navigate(`/groupes/${group.id}`);
    } catch (err) {
      setNotice(parseApiError(err).message);
      setSuggestions((list) => list.filter((g) => g.id !== group.id));
      setJoining(null);
    }
  };

  const skills = user.competences.slice(0, 3).join(", ");

  return (
    <div className="dash">
      <header className="dash__head">
        <div>
          <h1 className="dash__title">Bonjour {user.prenom}</h1>
          <p className="dash__date">
            {longDate()}.{" "}
            {myGroups.length > 0
              ? `Vous êtes membre de ${myGroups.length} groupe${myGroups.length > 1 ? "s" : ""}.`
              : "Rejoignez votre premier groupe de travail."}
          </p>
        </div>
        <div className="dash__cta">
          <button type="button" className="btn dash__btn-outline" onClick={() => setSharing(true)}>
            <UploadIcon width={14} height={14} />
            Partager une ressource
          </button>
          <Link to="/groupes/nouveau" className="btn dash__btn-primary">
            <PlusIcon width={14} height={14} />
            Créer un groupe
          </Link>
        </div>
      </header>

      {notice && <div className="alert alert-warning">{notice}</div>}

      <div className="dash__grid">
        <section className="dash__card">
          <div className="dash__card-head">
            <h2>Mes groupes</h2>
            <Link to="/groupes?mine=1">Voir tous les groupes</Link>
          </div>
          {myGroups.length === 0 ? (
            <div className="dash__empty">
              <span className="dash__empty-icon" aria-hidden="true">
                <UsersIcon width={20} height={20} />
              </span>
              <p>
                <strong>Aucun groupe pour le moment</strong>
                <Link to="/groupes">Parcourez les groupes</Link> ou créez le vôtre.
              </p>
            </div>
          ) : (
            <ul className="dash__groups">
              {myGroups.slice(0, 4).map((g) => (
                <li key={g.id}>
                  <Link to={`/groupes/${g.id}`}>
                    <span className="dash__gicon" style={{ background: `${groupColor(g.id)}22`, color: groupColor(g.id) }} aria-hidden="true">
                      <UsersIcon width={16} height={16} />
                    </span>
                    <span className="dash__gtext">
                      <strong>{g.nom}</strong>
                      <small>
                        {groupFiliereLabel(g.filiere)}, {g.membres}/{g.quota} membres
                      </small>
                    </span>
                    {g.estAdmin && <span className="dash__gbadge">Admin</span>}
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="dash__card">
          <div className="dash__card-head">
            <h2>Ils cherchent des membres</h2>
            <Link to="/groupes?statut=ouvert">Tous les groupes ouverts</Link>
          </div>
          <p className="dash__muted dash__muted--tight">
            {skills ? `D’après vos compétences : ${skills}` : "Ajoutez des compétences à votre profil pour des suggestions plus précises."}
          </p>
          {suggestions === null ? (
            <p className="dash__muted" role="status">
              <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
              Recherche de groupes…
            </p>
          ) : suggestions.length === 0 ? (
            <p className="dash__muted">Aucun groupe ouvert pour le moment.</p>
          ) : (
            <ul className="dash__suggest">
              {suggestions.map((g) => (
                <li key={g.id}>
                  <span className="dash__sfiliere">{groupFiliereLabel(g.filiere)}</span>
                  <Link to={`/groupes/${g.id}`} className="dash__sname">
                    {g.nom}
                  </Link>
                  {g.tagsCommuns.length > 0 && (
                    <small className="dash__scommon">En commun : {g.tagsCommuns.map((t) => `#${t}`).join(" ")}</small>
                  )}
                  <div className="dash__srow">
                    <MemberDots membres={g.membres} quota={g.quota} />
                    <button type="button" className="btn dash__btn-primary dash__btn-sm" onClick={() => onJoin(g)} disabled={joining === g.id}>
                      {joining === g.id && <span className="spinner-border spinner-border-sm me-1" aria-hidden="true" />}
                      Rejoindre
                    </button>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="dash__card">
          <div className="dash__card-head">
            <h2>Ressources récentes dans vos groupes</h2>
            <Link to="/ressources">Toutes les ressources</Link>
          </div>
          {shared && <p className="dash__shared">{shared}</p>}
          {recent === null ? (
            <p className="dash__muted" role="status">
              <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
              Chargement…
            </p>
          ) : recent.length === 0 ? (
            <div className="dash__empty">
              <span className="dash__empty-icon" aria-hidden="true">
                <UploadIcon width={20} height={20} />
              </span>
              <p>
                <strong>Aucune ressource pour le moment</strong>
                {myGroups.length > 0 ? "Partagez un cours ou un lien utile avec votre groupe." : "Rejoignez un groupe pour voir ses ressources."}
              </p>
            </div>
          ) : (
            recent.map((r) => (
              <RessourceItem
                key={r.id}
                ressource={r}
                compact
                onChange={(u) => setRecent((list) => list.map((x) => (x.id === u.id ? u : x)))}
              />
            ))
          )}
        </section>

        <section className="dash__card">
          <div className="dash__card-head">
            <h2>Prochains événements</h2>
            <Link to="/evenements">Tous les événements</Link>
          </div>
          {events === null ? (
            <p className="dash__muted" role="status">
              <span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />
              Chargement…
            </p>
          ) : events.length === 0 ? (
            <div className="dash__empty">
              <span className="dash__empty-icon" aria-hidden="true">
                <CalendarIcon width={20} height={20} />
              </span>
              <p>
                <strong>Aucun événement à venir</strong>
                <Link to="/evenements">Proposez une séance de révision</Link> à votre groupe.
              </p>
            </div>
          ) : (
            events.map((e) => <EventItem key={e.id} evenement={e} compact />)
          )}
        </section>

        {done < steps.length && (
          <section className="dash__card">
            <div className="dash__card-head">
              <h2>Mon profil</h2>
              <Link to="/profil">Voir mon profil</Link>
            </div>
            <div className="dash__progress">
              <div className="dash__progress-bar" aria-hidden="true">
                <span style={{ width: `${percent}%` }} />
              </div>
              <strong>{percent} %</strong>
            </div>
            <p className="dash__muted">Un profil complet aide les autres étudiants à vous inviter dans leurs groupes.</p>
            <ul className="dash__steps">
              {steps.map((s) => (
                <li key={s.label} className={s.done ? "is-done" : ""}>
                  <span className="dash__check" aria-hidden="true">
                    {s.done && <CheckIcon width={10} height={10} />}
                  </span>
                  {s.label}
                </li>
              ))}
            </ul>
            <Link to="/profil/modifier" className="btn dash__btn-primary dash__btn-block">
              Compléter mon profil
            </Link>
          </section>
        )}
      </div>

      {sharing && (
        <ShareRessourceModal
          onClose={() => setSharing(false)}
          onShared={(created) => {
            setSharing(false);
            setShared(`« ${created.titre} » a été partagé dans ${created.groupe.nom}.`);
          }}
        />
      )}
    </div>
  );
}
